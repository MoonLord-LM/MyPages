<?php

require_once __DIR__ . '/common.php';

function check_quark_batch($db, $rows) {
    $valid_records = [];
    $invalid_urls = [];
    foreach ($rows as $row) {
        $result = validate_quark_url($row['share_url']);
        if ($result['state'] === 'valid') {
            $valid_records[] = $result['record'];
        }
        elseif ($result['state'] === 'invalid') {
            $invalid_urls[] = $row['share_url'];
        }
    }
    save_quark_records($db, $valid_records, $invalid_urls);
}

function run_quark_check_tasks($db) {
    $statement = $db->query('SELECT share_url FROM quark_share WHERE check_valid IN (1, 2) ORDER BY check_time ASC LIMIT 100');
    check_quark_batch($db, $statement->fetchAll());

    $last_id = 0;
    while (true) {
        $statement = $db->prepare('SELECT id, share_url FROM quark_share WHERE check_valid = 0 AND id > :last_id ORDER BY id ASC LIMIT 100');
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

try {
    $db = open_quark_db();
    $created = prepare_quark_share_table($db);
} catch (Throwable $exception) {
    output_error(500, 'table creation failed');
}

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($created ? 'table created' : 'table exists', JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    ignore_user_abort(true);
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}

set_time_limit(0);
run_quark_check_tasks($db);
