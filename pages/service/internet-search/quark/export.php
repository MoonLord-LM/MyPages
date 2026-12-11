<?php

require_once __DIR__ . '/common.php';

const QUARK_EXPORT_COLUMNS = [
    'id',
    'share_url',
    'check_valid',
    'check_status',
    'check_code',
    'check_message',
    'check_time',
    'share_title',
    'share_desc',
    'share_time',
    'author',
    'file_entry_count',
    'file_count',
    'file_size',
    'share_url_type',
    'share_expired_type',
    'share_status',
    'share_expired_time',
    'share_created_time',
    'share_updated_time',
    'share_first_file_updated_time',
    'created_time',
    'updated_time',
];

function output_quark_gzip($filename, $writer) {
    $path = tempnam('/var/tmp', 'quark_export_');
    if ($path === false || strpos($path, '/var/tmp/') !== 0) {
        output_error(500, 'temp file unavailable');
    }
    $handle = gzopen($path, 'wb6');
    if ($handle === false) {
        unlink($path);
        output_error(500, 'gzip unavailable');
    }
    try {
        $writer($handle);
    } catch (Throwable $exception) {
        gzclose($handle);
        unlink($path);
        throw $exception;
    }
    gzclose($handle);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($path));
    $reader = fopen($path, 'rb');
    while (!feof($reader)) {
        echo fread($reader, 1048576);
    }
    fclose($reader);
    unlink($path);
}

function output_quark_csv($db) {
    output_quark_gzip('quark_share.csv.gz', function ($handle) use ($db) {
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, QUARK_EXPORT_COLUMNS);
        $statement = $db->query('SELECT * FROM quark_share ORDER BY id ASC');
        while ($row = $statement->fetch()) {
            $item = output_quark_row($row);
            $values = [];
            foreach (QUARK_EXPORT_COLUMNS as $column) {
                $values[] = $item[$column] === null ? '' : (string)$item[$column];
            }
            fputcsv($handle, $values);
        }
    });
}

function build_quark_html($items, $total, $checkValidCounts) {
    $lines = [
        '<!DOCTYPE html>',
        '<html lang="zh-CN">',
        '<head>',
        '<meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">',
        '<title>夸克分享链接</title>',
        '<style>',
        'body { font-family: sans-serif; margin: 24px; }',
        'nav a { margin-right: 16px; }',
        'table { border-collapse: collapse; margin-top: 16px; }',
        'th, td { border: 1px solid #ccc; padding: 2px 4px; text-align: left; font-size: 10px; line-height: 1.2; }',
        '</style>',
        '</head>',
        '<body>',
        '<p><a href="export.php">全部数据：' . (int)$total . '</a>，<a href="?check_valid=0">未验证 ' . $checkValidCounts[0] . '</a>，<a href="?check_valid=1">验证有效 ' . $checkValidCounts[1] . '</a>，<a href="?check_valid=2">验证失效 ' . $checkValidCounts[2] . '</a></p>',
        '<nav>页面显示最近更新的 20 条，下载完整数据：<a href="?format=json">下载 JSON 格式</a><a href="?format=csv">下载 CSV 格式</a><a href="?format=sql">下载 SQL 格式</a></nav>',
        '<table>',
        '<thead><tr>',
    ];
    foreach (QUARK_EXPORT_COLUMNS as $column) {
        $lines[] = '<th>' . htmlspecialchars($column, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    $lines[] = '</tr></thead>';
    $lines[] = '<tbody>';
    foreach ($items as $item) {
        $lines[] = '<tr>';
        foreach (QUARK_EXPORT_COLUMNS as $column) {
            $value = $item[$column] === null ? '' : (string)$item[$column];
            if ($column === 'share_url' && $value !== '') {
                $lines[] = '<td><a href="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</a></td>';
            } elseif ($column === 'share_desc') {
                $lines[] = '<td>' . str_replace(["\r\n", "\r", "\n"], '</br>', htmlspecialchars($value, ENT_QUOTES, 'UTF-8')) . '</td>';
            } else {
                $lines[] = '<td>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>';
            }
        }
        $lines[] = '</tr>';
    }
    $lines[] = '</tbody>';
    $lines[] = '</table>';
    $lines[] = '</body>';
    $lines[] = '</html>';
    return implode("\n", $lines) . "\n";
}

function output_quark_json($db) {
    output_quark_gzip('quark_share.json.gz', function ($handle) use ($db) {
        $statement = $db->query('SELECT * FROM quark_share ORDER BY id ASC');
        $count = 0;
        while ($row = $statement->fetch()) {
            $item = output_quark_row($row);
            $json = json_encode($item, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $prefix = $count === 0 ? "[\n" : ",\n";
            fwrite($handle, $prefix . '    ' . str_replace("\n", "\n    ", $json));
            $count++;
        }
        fwrite($handle, $count === 0 ? "[]\n" : "\n]\n");
    });
}

function sql_literal($db, $value) {
    if ($value === null) {
        return 'NULL';
    }
    if (is_int($value)) {
        return (string)$value;
    }
    $quoted = $db->quote((string)$value);
    if ($quoted === false) {
        output_error(500, 'sql quote failed');
    }
    return $quoted;
}

function build_quark_sql_head($db) {
    $statement = $db->query('SHOW CREATE TABLE quark_share');
    $definition = $statement->fetch(PDO::FETCH_NUM);
    $statement->closeCursor();
    if (!is_array($definition) || !isset($definition[1]) || !is_string($definition[1])) {
        output_error(500, 'table schema invalid');
    }
    $create_table = preg_replace('/^CREATE TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $definition[1], 1);
    $lines = [
        'SET NAMES utf8mb4;',
        '',
        'CREATE DATABASE IF NOT EXISTS `' . QUARK_DB_NAME . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;',
        'USE `' . QUARK_DB_NAME . '`;',
        '',
        rtrim($create_table, "; \t\n\r\0\x0B") . ';',
        '',
    ];
    return implode("\n", $lines) . "\n";
}

function output_quark_sql($db) {
    $head = build_quark_sql_head($db);
    $columns = [];
    $updates = [];
    foreach (QUARK_EXPORT_COLUMNS as $column) {
        $columns[] = '`' . $column . '`';
        if ($column !== 'id' && $column !== 'share_url') {
            $updates[] = $column . ' = VALUES(' . $column . ')';
        }
    }
    $column_list = implode(', ', $columns);
    $update_list = implode(', ', $updates);
    output_quark_gzip('quark_share.sql.gz', function ($handle) use ($db, $head, $column_list, $update_list) {
        fwrite($handle, $head);
        $statement = $db->query('SELECT * FROM quark_share ORDER BY id ASC');
        while ($row = $statement->fetch()) {
            $item = output_quark_row($row, true);
            $values = [];
            foreach (QUARK_EXPORT_COLUMNS as $column) {
                $values[] = sql_literal($db, $item[$column]);
            }
            fwrite($handle, 'INSERT INTO `quark_share` (' . $column_list . ') VALUES (' . implode(', ', $values) . ') ON DUPLICATE KEY UPDATE ' . $update_list . ';' . "\n");
        }
    });
}

allow_request_method(['GET']);

$format = 'html';
if (isset($_GET['format'])) {
    $format = is_string($_GET['format']) ? strtolower($_GET['format']) : '';
    if (!in_array($format, ['json', 'csv', 'sql'], true)) {
        output_error(400, 'invalid parameter');
    }
}

$checkValid = null;
if (isset($_GET['check_valid'])) {
    $checkValid = is_string($_GET['check_valid']) ? $_GET['check_valid'] : '';
    if (!in_array($checkValid, ['0', '1', '2'], true)) {
        output_error(400, 'invalid parameter');
    }
    $checkValid = (int)$checkValid;
}

try {
    $db = open_quark_db();
    if ($format !== 'html') {
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        set_time_limit(0);
    }
    if ($format === 'html') {
        $checkValidCounts = [0 => 0, 1 => 0, 2 => 0];
        $statement = $db->query('SELECT check_valid, COUNT(*) AS row_count FROM quark_share GROUP BY check_valid');
        foreach ($statement->fetchAll() as $row) {
            $checkValidCounts[(int)$row['check_valid']] = (int)$row['row_count'];
        }
        $total = array_sum($checkValidCounts);
        if ($checkValid === null) {
            $statement = $db->query('SELECT * FROM quark_share ORDER BY updated_time DESC, id DESC LIMIT 20');
        } else {
            $statement = $db->prepare('SELECT * FROM quark_share WHERE check_valid = :check_valid ORDER BY updated_time DESC, id DESC LIMIT 20');
            $statement->execute(['check_valid' => $checkValid]);
        }
        $items = [];
        foreach ($statement->fetchAll() as $row) {
            $items[] = output_quark_row($row);
        }
        header('Content-Type: text/html; charset=utf-8');
        echo build_quark_html($items, $total, $checkValidCounts);
    } elseif ($format === 'csv') {
        output_quark_csv($db);
    } elseif ($format === 'sql') {
        output_quark_sql($db);
    } else {
        output_quark_json($db);
    }
} catch (Throwable $exception) {
    error_log('quark export failed: ' . $exception->getMessage());
    if (!headers_sent()) {
        output_error(500, 'export failed');
    }
}
