<?php

header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store, no-cache, must-revalidate');

const ALLOWED_HOST = 'moonlord.cc';
const GREEN_LIMIT = 5;
const PROBE_TIMEOUT = 15;

function output_json($status_code, $data) {
    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
}

function is_allowed_url($url) {
    $parts = parse_url($url);
    if ($parts === false || !isset($parts['scheme']) || !isset($parts['host'])) {
        return false;
    }
    if (strtolower($parts['scheme']) !== 'https') {
        return false;
    }
    $host = strtolower($parts['host']);
    // 仅允许主域 ALLOWED_HOST 与其子域名
    return $host === ALLOWED_HOST || substr($host, -strlen(ALLOWED_HOST) - 1) === '.' . ALLOWED_HOST;
}

function test_url($url) {
    $unavailable = ['level' => null, 'status' => null, 'cost_ms' => null];
    if (!function_exists('curl_init')) {
        return $unavailable;
    }
    $curl = curl_init($url);
    if ($curl === false) {
        return $unavailable;
    }
    $started = microtime(true);
    curl_setopt_array($curl, [
        CURLOPT_NOBODY => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => PROBE_TIMEOUT,
        CURLOPT_TIMEOUT => PROBE_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
    ]);
    curl_exec($curl);
    $errno = curl_errno($curl);
    $status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $cost_ms = (int)round((microtime(true) - $started) * 1000);
    curl_close($curl);
    if ($errno !== 0) {
        $level = 'red';
    } elseif ($status_code < 100 || $status_code >= 500) {
        $level = 'red';
    } else {
        $level = $cost_ms < GREEN_LIMIT * 1000 ? 'green' : 'yellow';
    }
    return ['level' => $level, 'status' => $status_code, 'cost_ms' => $cost_ms];
}

$request_method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
if ($request_method !== 'GET') {
    header('Allow: GET');
    output_json(405, ['error' => 'method not allowed']);
    return;
}

$url = isset($_GET['url']) && is_string($_GET['url']) ? $_GET['url'] : '';
if (!is_allowed_url($url)) {
    output_json(400, ['error' => 'url not allowed']);
    return;
}

$result = test_url($url);
output_json(200, [
    'url' => $url,
    'level' => $result['level'],
    'status' => $result['status'],
    'cost_ms' => $result['cost_ms'],
]);
