<?php

require_once __DIR__ . '/common.php';

function build_quark_html($items, $total, $checkValidCounts) {
    $downloadLinks = [];
    foreach (['json' => 'JSON', 'min-json' => 'MIN-JSON', 'csv' => 'CSV', 'sql' => 'SQL'] as $format => $label) {
        $downloadLinks[] = '<a href="?download_format=' . $format . '">下载 ' . $label . ' 格式</a>';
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
        '<p><a href="export.php">全部数据: ' . (int)$total . '</a>, <a href="?check_valid=0">未验证: ' . $checkValidCounts[0] . '</a>, <a href="?check_valid=1">验证有效: ' . $checkValidCounts[1] . '</a>, <a href="?check_valid=2">验证失效: ' . $checkValidCounts[2] . '</a>, <a href="?check_valid=3">需要密码: ' . $checkValidCounts[3] . '</a></p>',
        '<nav>页面显示最近更新的 20 条, 下载完整数据: ' . implode(', ', $downloadLinks) . '</nav>',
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

try {
    allow_request_method(['GET']);

    $format = 'html';
    if (isset($_GET['download_format'])) {
        $format = is_string($_GET['download_format']) ? strtolower($_GET['download_format']) : '';
        if (!in_array($format, ['json', 'min-json', 'csv', 'sql'], true)) {
            output_error(400, 'invalid download_format parameter');
        }
    }

    if ($format !== 'html') {
        $path = find_latest_quark_export($format);
        if ($path === null) {
            output_error(429, 'export not ready');
        }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    } else {
        $checkValid = null;
        if (isset($_GET['check_valid'])) {
            $checkValid = is_string($_GET['check_valid']) ? $_GET['check_valid'] : '';
            if (!in_array($checkValid, ['0', '1', '2', '3'], true)) {
                output_error(400, 'invalid check_valid parameter');
            }
            $checkValid = (int)$checkValid;
        }

        $db = open_quark_db();
        $checkValidCounts = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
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
    }
} catch (Throwable $exception) {
    error_log('export failed: ' . $exception->getMessage());
    if (!headers_sent()) {
        output_error(500, 'export failed');
    }
}
