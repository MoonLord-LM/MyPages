<?php

require_once __DIR__ . '/common.php';

const INSERT_QUARK_PENDING_LINK = <<<'SQL'
INSERT IGNORE INTO quark_share (share_url) VALUES (:share_url)
SQL;

const BATCH_SIZE = 1000;

function import_quark_urls($db, $urls) {
    sort($urls, SORT_STRING);
    $statement = $db->prepare(INSERT_QUARK_PENDING_LINK);
    $inserted = 0;
    $batch_count = 0;
    $db->beginTransaction();
    try {
        foreach ($urls as $url) {
            $statement->execute(['share_url' => $url]);
            $inserted += $statement->rowCount();
            $batch_count++;
            if ($batch_count >= BATCH_SIZE) {
                $db->commit();
                $db->beginTransaction();
                $batch_count = 0;
            }
        }
        $db->commit();
    } catch (Throwable $exception) {
        $db->rollBack();
        output_error(500, 'import failed');
    }
    return [
        'received' => count($urls),
        'inserted' => $inserted,
        'skipped' => count($urls) - $inserted,
    ];
}

allow_request_method(['POST']);

output_json(200, import_quark_urls(open_quark_db(), read_quark_urls()));
