<?php

# 需要授权：
# chown -R 'www-data:www-data' '/var/www/'

require_once __DIR__ . '/common.php';

ini_set('memory_limit', '512M');

const BATCH_SIZE = 1000;
const RUN_LOCK   = QUARK_DATA_DIR . '/data.lock';

function query_quark_author_valid_rate($db, $author) {
    $statement = $db->prepare(
        'SELECT SUM(check_valid = 1) AS valid_count, SUM(check_valid IN (2, 3)) AS invalid_count ' .
        'FROM quark_share WHERE author = :author'
    );
    $statement->execute(['author' => $author]);
    $row = $statement->fetch();
    $validCount = (int)($row['valid_count'] ?? 0);
    $invalidCount = (int)($row['invalid_count'] ?? 0);
    $totalCount = $validCount + $invalidCount;
    return $totalCount > 0 ? $validCount * 100.0 / $totalCount : 100.0;
}

// 发布用户的有效率每降低 1%，就多等待 1 小时，最多等待 100 小时
function filter_quark_invalid_by_author($db, &$invalidChecks, &$failedChecks) {
    $now = (int)(microtime(true) * 1000);
    foreach ($invalidChecks as $id => $result) {
        $author = $result['record']['author'] ?? null;
        if ($author === null || $author === '') {
            continue;
        }
        $shareTime = $result['record']['share_time'] ?? null;
        if ($shareTime === null || (int)$shareTime <= 0) {
            continue;
        }
        $rate = query_quark_author_valid_rate($db, $author);
        $requiredAge = (100.0 - $rate) * 3600000;
        if ($now - (int)$shareTime < $requiredAge) {
            $failedChecks[$id] = $result['check'];
            unset($invalidChecks[$id]);
        }
    }
}

function check_quark_batch($db, $rows, $checkAuthor = false) {
    $urls = [];
    foreach ($rows as $index => $row) {
        $urls[$index] = $row['share_url'];
    }
    $results = validate_quark_urls($urls);
    $validRecords = [];
    $invalidChecks = [];
    $failedChecks = [];
    $passwordChecks = [];
    foreach ($rows as $index => $row) {
        $result = $results[$index];
        if ($result['state'] === 'valid') {
            $result['record']['id'] = $row['id'];
            $result['record']['check'] = $result['check'];
            $validRecords[] = $result['record'];
        } elseif ($result['state'] === 'invalid') {
            $invalidChecks[$row['id']] = $result;
        } elseif ($result['state'] !== 'password') {
            $failedChecks[$row['id']] = $result['check'];
        } else {
            $passwordChecks[$row['id']] = $result['check'];
        }
    }
    if ($checkAuthor) {
        filter_quark_invalid_by_author($db, $invalidChecks, $failedChecks);
    }
    save_quark_records($db, $validRecords, $invalidChecks, $failedChecks, $passwordChecks);
}

function run_quark_check_tasks($db) {
    $statement = $db->prepare(
        'SELECT id, share_url FROM quark_share WHERE check_valid = 1 ' .
        'ORDER BY check_time ASC LIMIT ' . BATCH_SIZE
    );
    $statement->execute();
    check_quark_batch($db, $statement->fetchAll());

    $last_id = 0;
    while (true) {
        $statement = $db->prepare(
            'SELECT id, share_url FROM quark_share WHERE check_valid = 0 AND id > :last_id ' .
            'ORDER BY id ASC LIMIT ' . BATCH_SIZE
        );
        $statement->execute(['last_id' => $last_id]);
        $rows = $statement->fetchAll();
        if (count($rows) === 0) {
            break;
        }
        $last_id = (int)$rows[count($rows) - 1]['id'];
        check_quark_batch($db, $rows, true);
    }
}

try {
    allow_request_method(['GET']);

    $lockDir = dirname(RUN_LOCK);
    if (!is_dir($lockDir) && !mkdir($lockDir, 0755, true)) {
        error_log('cannot create lock dir');
        output_error(500, 'cannot create lock dir');
    }

    $lock = fopen(RUN_LOCK, 'c');
    if ($lock === false) {
        error_log('cannot open run lock');
        output_error(500, 'cannot open run lock');
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        output_json(200, ['message' => 'locked, skip']);
    }

    $db = open_quark_db();

    output_json(200, ['message' => 'start checking'], false);

    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        ignore_user_abort(true);
    }
    set_time_limit(0);

    run_quark_check_tasks($db);
    publish_quark_exports($db);
} catch (Throwable $exception) {
    error_log('quark check task failed: ' . $exception->getMessage());
}
