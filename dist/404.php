<?php

date_default_timezone_set('Asia/Shanghai');
mb_internal_encoding('UTF-8');
ini_set('default_charset', 'UTF-8');



# 重定向设置
$redirects = [
    '/service/network-proxy.html' => '/service/network-proxy/index.html',
];

# 代理设置
$proxy_pages = [
    '/share/page/20261118-papertrails-an-endless-papercraft-world/index.html' => 'https://cloudflare.moonlord.cc/static/page/20261118-papertrails-an-endless-papercraft-world/index.html',
    '/share/page/20261111-petalwake-broom-riding-game/index.html' => 'https://cloudflare.moonlord.cc/static/page/20261111-petalwake-broom-riding-game/index.html',
];

$path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);

if ($path === '/404.php') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode((object) $redirects, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
    exit;
}

if (isset($redirects[$path])) {
    header('Location: ' . $redirects[$path], true, 301);
    exit;
}



# HTML 页面入口代理
if (isset($proxy_pages[$path])) {
    $remote_url = $proxy_pages[$path];
    $remote_html = @file_get_contents($remote_url);
    if ($remote_html !== false) {
        $base_href = substr($remote_url, 0, strrpos($remote_url, '/') + 1);
        $base_tag = '<base href="' . $base_href . '">';
        $remote_html = preg_replace('/<head\b[^>]*>/i', '$0' . $base_tag, $remote_html, 1);
        header('Content-Type: text/html; charset=utf-8');
        echo $remote_html;
        exit;
    }
}



# 兼容 Clean URL / Pretty URL
if (substr($path, -1) !== '/' && substr($path, -5) !== '.html') {
    $base_dir = realpath(__DIR__);
    if ($base_dir !== false) {
        $base_dir = $base_dir . DIRECTORY_SEPARATOR;
        $try_html_file = realpath($base_dir . $path . '.html');
        if ($try_html_file !== false && strpos($try_html_file, $base_dir) === 0 && is_file($try_html_file)) {
            header('Content-Type: text/html; charset=utf-8');
            readfile($try_html_file);
            exit;
        }
    }
}



# 优先展示 404.html
http_response_code(404);

$base_dir = realpath(__DIR__);
if ($base_dir !== false) {
    $base_dir = $base_dir . DIRECTORY_SEPARATOR;
    $try_404_file = realpath($base_dir . '404.html');
    if ($try_404_file !== false && strpos($try_404_file, $base_dir) === 0 && is_file($try_404_file)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($try_404_file);
        exit;
    }
}

header('Content-Type: text/plain; charset=utf-8');
echo '404 Not Found: ' . $path;
