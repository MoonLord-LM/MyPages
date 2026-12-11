<?php

require_once __DIR__ . '/common.php';

const INSERT_QUARK_PENDING_LINK = 'INSERT IGNORE INTO quark_share (share_url) VALUES ';

const BATCH_SIZE = 1000;

function import_quark_urls($db, $urls) {
    sort($urls, SORT_STRING);
    $inserted = 0;
    try {
        foreach (array_chunk($urls, BATCH_SIZE) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '(?)'));
            $statement = $db->prepare(INSERT_QUARK_PENDING_LINK . $placeholders);
            $statement->execute($chunk);
            $inserted += $statement->rowCount();
        }
    } catch (Throwable $exception) {
        error_log('import failed: ' . $exception->getMessage());
        output_error(500, 'import failed');
    }
    return [
        'received' => count($urls),
        'inserted' => $inserted,
        'skipped' => count($urls) - $inserted,
    ];
}

try {
    allow_request_method(['POST']);
    output_json(200, import_quark_urls(open_quark_db(), read_quark_urls()));
} catch (Throwable $exception) {
    error_log('import failed: ' . $exception->getMessage());
    output_error(500, 'import failed');
}
