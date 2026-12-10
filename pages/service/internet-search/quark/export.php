<?php

require_once __DIR__ . '/common.php';

const QUARK_EXPORT_COLUMNS = [
    'id',
    'share_url',
    'check_valid',
    'check_time',
    'share_title',
    'share_desc',
    'share_time',
    'author',
    'file_entry_count',
    'file_count',
    'file_size',
    'share_status',
    'share_expired_time',
    'share_created_time',
    'share_updated_time',
    'share_first_file_updated_time',
    'created_time',
    'updated_time',
];

function output_download($filename, $content_type, $content) {
    http_response_code(200);
    header('Content-Type: ' . $content_type);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $content;
}

function build_quark_html($items, $total) {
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
        'th, td { border: 1px solid #ccc; padding: 6px 10px; text-align: left; }',
        '</style>',
        '</head>',
        '<body>',
        '<p>总行数：' . (int)$total . '，显示最近 ' . count($items) . ' 条</p>',
        '<nav><a href="?format=json">下载 JSON</a><a href="?format=csv">下载 CSV</a><a href="?format=sql">下载 SQL</a></nav>',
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

function build_quark_csv($items) {
    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, QUARK_EXPORT_COLUMNS);
    foreach ($items as $item) {
        $row = [];
        foreach (QUARK_EXPORT_COLUMNS as $column) {
            $row[] = $item[$column] === null ? '' : (string)$item[$column];
        }
        fputcsv($handle, $row);
    }
    rewind($handle);
    $content = stream_get_contents($handle);
    fclose($handle);
    return "\xEF\xBB\xBF" . $content;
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
        output_error(500, 'export failed');
    }
    return $quoted;
}

function build_quark_sql($db, $items) {
    $statement = $db->query('SHOW CREATE TABLE quark_share');
    $definition = $statement->fetch(PDO::FETCH_NUM);
    if (!is_array($definition) || !isset($definition[1]) || !is_string($definition[1])) {
        output_error(500, 'export failed');
    }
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
    foreach ($items as $item) {
        $values = [];
        foreach (QUARK_EXPORT_COLUMNS as $column) {
            $values[] = sql_literal($db, $item[$column]);
        }
        $lines[] = 'INSERT INTO `quark_share` (' . $column_list . ') VALUES (' . implode(', ', $values) . ') ON DUPLICATE KEY UPDATE ' . $update_list . ';';
    }
    return implode("\n", $lines) . "\n";
}

allow_request_method(['GET']);

$format = 'html';
if (isset($_GET['format'])) {
    $format = is_string($_GET['format']) ? strtolower($_GET['format']) : '';
    if (!in_array($format, ['json', 'csv', 'sql'], true)) {
        output_error(400, 'invalid parameter');
    }
}

try {
    $db = open_quark_db();
    if ($format === 'html') {
        $total = (int)$db->query('SELECT COUNT(*) FROM quark_share')->fetchColumn();
        $statement = $db->query('SELECT * FROM quark_share ORDER BY updated_time DESC, id DESC LIMIT 100');
        $items = [];
        foreach ($statement->fetchAll() as $row) {
            $items[] = output_quark_row($row);
        }
        header('Content-Type: text/html; charset=utf-8');
        echo build_quark_html($items, $total);
    } else {
        $statement = $db->query('SELECT * FROM quark_share ORDER BY share_time DESC, share_url ASC');
        $items = [];
        foreach ($statement->fetchAll() as $row) {
            $items[] = output_quark_row($row, $format === 'sql');
        }
        if ($format === 'csv') {
            output_download('quark_share.csv', 'text/csv; charset=utf-8', build_quark_csv($items));
        }
        elseif ($format === 'sql') {
            output_download('quark_share.sql', 'application/sql; charset=utf-8', build_quark_sql($db, $items));
        }
        else {
            output_json(200, $items);
        }
    }
} catch (Throwable $exception) {
    output_error(500, 'export failed');
}
