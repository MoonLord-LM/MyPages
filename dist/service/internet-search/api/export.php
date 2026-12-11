<?php

require_once __DIR__ . '/common.php';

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
    $reader = fopen($path, 'rb');
    if ($reader === false) {
        unlink($path);
        output_error(500, 'temp file unreadable');
    }
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($path));
    while (!feof($reader)) {
        echo fread($reader, 1048576);
    }
    fclose($reader);
    unlink($path);
}

function query_quark_share_rows($db, $checkValid) {
    if ($checkValid === null) {
        return $db->query('SELECT * FROM quark_share ORDER BY id ASC');
    }
    $statement = $db->prepare('SELECT * FROM quark_share WHERE check_valid = :check_valid ORDER BY id ASC');
    $statement->execute(['check_valid' => $checkValid]);
    return $statement;
}

function output_quark_csv($db, $checkValid) {
    output_quark_gzip('quark_share.csv.gz', function ($handle) use ($db, $checkValid) {
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, QUARK_EXPORT_COLUMNS);
        $statement = query_quark_share_rows($db, $checkValid);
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

function build_quark_html($items, $total, $checkValidCounts, $checkValid) {
    $downloadLinks = [];
    foreach (['json' => 'JSON', 'csv' => 'CSV', 'sql' => 'SQL'] as $format => $label) {
        $params = ['download_format' => $format];
        if ($checkValid !== null) {
            $params['check_valid'] = $checkValid;
        }
        $downloadLinks[] = '<a href="' . htmlspecialchars('?' . http_build_query($params), ENT_QUOTES, 'UTF-8') . '">下载 ' . $label . ' 格式</a>';
    }
    $lines = [
        '<!DOCTYPE html>',
        '<html lang="zh-CN">',
        '<head>',
        '<meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">',
        '<title>夸克分享链接</title>',
        '<style>',
        'body { font-family: "Microsoft YaHei UI", sans-serif; margin: 24px; }',
        'table { border-collapse: collapse; margin-top: 16px; }',
        'th, td { border: 1px solid #ccc; padding: 2px 4px; text-align: left; font-size: 10px; line-height: 1.2; }',
        '</style>',
        '</head>',
        '<body>',
        '<p><a href="export.php">全部数据：' . (int)$total . '</a>，<a href="?check_valid=0">未验证：' . $checkValidCounts[0] . '</a>，<a href="?check_valid=1">验证有效：' . $checkValidCounts[1] . '</a>，<a href="?check_valid=2">验证失效：' . $checkValidCounts[2] . '</a></p>',
        '<nav>页面显示最近更新的 20 条，下载完整数据：' . implode('，', $downloadLinks) . '</nav>',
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
                $lines[] = '<td><a href="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</a></td>';
            } elseif ($column === 'share_desc') {
                $lines[] = '<td>' . str_replace(["\r\n", "\r", "\n"], '<br>', htmlspecialchars($value, ENT_QUOTES, 'UTF-8')) . '</td>';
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

function output_quark_json($db, $checkValid) {
    output_quark_gzip('quark_share.json.gz', function ($handle) use ($db, $checkValid) {
        $statement = query_quark_share_rows($db, $checkValid);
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

function output_quark_sql($db, $checkValid) {
    $head = build_quark_sql_head($db);
    $columns = [];
    foreach (QUARK_EXPORT_COLUMNS as $column) {
        $columns[] = '`' . $column . '`';
    }
    $column_list = implode(', ', $columns);
    output_quark_gzip('quark_share.sql.gz', function ($handle) use ($db, $head, $column_list, $checkValid) {
        fwrite($handle, $head);
        $statement = query_quark_share_rows($db, $checkValid);
        while ($row = $statement->fetch()) {
            $item = output_quark_row($row, true);
            $values = [];
            foreach (QUARK_EXPORT_COLUMNS as $column) {
                $values[] = sql_literal($db, $item[$column]);
            }
            fwrite($handle, 'INSERT IGNORE INTO `quark_share` (' . $column_list . ') VALUES (' . implode(', ', $values) . ');' . "\n");
        }
    });
}

allow_request_method(['GET']);

$format = 'html';
if (isset($_GET['download_format'])) {
    $format = is_string($_GET['download_format']) ? strtolower($_GET['download_format']) : '';
    if (!in_array($format, ['json', 'csv', 'sql'], true)) {
        output_error(400, 'invalid download_format parameter');
    }
}

$checkValid = null;
if (isset($_GET['check_valid'])) {
    $checkValid = is_string($_GET['check_valid']) ? $_GET['check_valid'] : '';
    if (!in_array($checkValid, ['0', '1', '2'], true)) {
        output_error(400, 'invalid check_valid parameter');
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
        echo build_quark_html($items, $total, $checkValidCounts, $checkValid);
    } elseif ($format === 'csv') {
        output_quark_csv($db, $checkValid);
    } elseif ($format === 'sql') {
        output_quark_sql($db, $checkValid);
    } else {
        output_quark_json($db, $checkValid);
    }
} catch (Throwable $exception) {
    error_log('quark export failed: ' . $exception->getMessage());
    if (!headers_sent()) {
        output_error(500, 'export failed');
    }
}
