<?php

require_once __DIR__ . '/common.php';

const BATCH_SIZE = 100;

function check_quark_batch($db, $rows) {
    $valid_records = [];
    $invalid_ids = [];
    foreach ($rows as $row) {
        $result = validate_quark_url($row['share_url']);
        if ($result['state'] === 'valid') {
            $result['record']['id'] = $row['id'];
            $valid_records[] = $result['record'];
        }
        elseif ($result['state'] === 'invalid') {
            $invalid_ids[] = $row['id'];
        }
    }
    save_quark_records($db, $valid_records, $invalid_ids);
}

function run_quark_check_tasks($db) {
    $statement = $db->query('SELECT id, share_url FROM quark_share WHERE check_valid IN (1, 2) ORDER BY check_time ASC LIMIT ' . BATCH_SIZE);
    check_quark_batch($db, $statement->fetchAll());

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

try {
    $db = open_quark_db();
    $created = prepare_quark_share_table($db);
} catch (Throwable $exception) {
    output_error(500, 'table creation failed');
}

set_time_limit(0);
run_quark_check_tasks($db);

output_json(200, ['message' => $created ? 'table created' : 'table exists']);
