<?php

# 需要授权：
# chown -R 'www-data:www-data' '/var/www/'

require_once __DIR__ . '/common.php';

ini_set('memory_limit', '512M');

const BATCH_SIZE = 1000;
const RUN_LOCK   = '/var/www/deploy/MoonLord-LM/quark.data.lock';

function check_quark_batch($db, $rows) {
    $urls = [];
    foreach ($rows as $index => $row) {
        $urls[$index] = $row['share_url'];
    }
    $results = validate_quark_urls($urls);
    $validRecords = [];
    $invalidIds = [];
    $failedIds = [];
    foreach ($rows as $index => $row) {
        $result = $results[$index];
        if ($result['state'] === 'valid') {
            $result['record']['id'] = $row['id'];
            $validRecords[] = $result['record'];
        }
        elseif ($result['state'] === 'invalid') {
            $invalidIds[] = $row['id'];
        }
        else {
            $failedIds[] = $row['id'];
        }
    }
    save_quark_records($db, $validRecords, $invalidIds, $failedIds);
}

function run_quark_check_tasks($db) {
    $statement = $db->prepare('SELECT id, share_url FROM quark_share WHERE check_valid = :check_valid ORDER BY check_time ASC LIMIT ' . BATCH_SIZE);
    foreach ([1, 2, 3] as $check_valid) {
        $statement->bindValue(':check_valid', $check_valid, PDO::PARAM_INT);
        $statement->execute();
        check_quark_batch($db, $statement->fetchAll());
    }

    $last_id = 0;
    while (true) {
        $statement = $db->prepare('SELECT id, share_url FROM quark_share WHERE check_valid = 0 AND id > :last_id ORDER BY id ASC LIMIT ' . BATCH_SIZE);
        $statement->execute(['last_id' => $last_id]);
        $rows = $statement->fetchAll();
        if (count($rows) === 0) {
            break;
        }
        $last_id = (int)$rows[count($rows) - 1]['id'];
        check_quark_batch($db, $rows);
    }
}

allow_request_method(['GET', 'POST']);

$lockDir = dirname(RUN_LOCK);
if (!is_dir($lockDir) && !mkdir($lockDir, 0755, true)) {
    output_error(500, 'cannot create lock dir');
}

$lock = fopen(RUN_LOCK, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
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

try {
    run_quark_check_tasks($db);
} catch (Throwable $exception) {
    error_log('quark data check failed: ' . $exception->getMessage());
}
