<?php

# 需要授权：
# chown -R 'www-data:www-data' '/var/www/'
# mkdir -p '/var/www/agent' && chown -R 'www-data:www-data' '/var/www/agent'

# 需要配置文件：
# /var/www/config/models.json
# 配置文件格式：
# { "models": [ { "id", "name", "vendor", "url", "apiKey", "desc", "supportsToolCall" } ] }

require_once __DIR__ . '/file_cache_utils.php';

const MODELS_FILE = '/var/www/config/models.json';
const AGENT_LOG = '/var/www/config/agent.log';
const AGENT_LOG_MAX_BYTES = 5 * 1024 * 1024;
const AGENT_SESSIONS_FILE = '/var/www/config/agent.sessions.json';
const AGENT_SESSION_TTL = 24 * 60 * 60;
const AGENT_SESSION_COOKIE = 'llm_agent_session';
const AGENT_ASK_USER_FILE = '/var/www/config/agent.ask-user.json';
const AGENT_ASK_USER_WAIT_SECONDS = 300;
const AGENT_ASK_USER_CLEANUP_SECONDS = 300;
const AGENT_ASK_USER_POLL_SECONDS = 5;
const AGENT_LOCAL_CLI_TOOLS_COMMANDS = ['wget', 'curl', 'netstat', 'nmap', 'gpg', 'openssl', 'htpasswd', 'jq', 'git', 'mvn', 'rsync', '7z', 'zip', 'unzip', 'python3', 'pip3', 'java', 'node', 'npm', 'make', 'cmake', 'gcc', 'g++', 'ffmpeg'];
const AGENT_LOCAL_CLI_TOOLS_SPECIAL_CASES_GET_VERSION = [
    '7z' => '$("$c" -version 2>/dev/null | grep -m1 -v \'^[[:space:]]*$\')',
    'zip' => '$("$c" --version 2>/dev/null | sed -n \'2p\')',
    'unzip' => '$("$c" -v 2>/dev/null | head -n 1)',
    'ffmpeg' => '$("$c" -version 2>/dev/null | head -n 1)',
    'htpasswd' => '$(dpkg-query -W -f=\'${Version}\' "$(dpkg -S "$p" 2>/dev/null | cut -d: -f1 | head -n1)" 2>/dev/null)',
];
const AGENT_PASSWORD_SALT = '4e6fd9e2475197875d130ff936c7238d';
const AGENT_PASSWORD_HASH = '8e95609ae42199de00a552a577fe140fc12e970a6386887786f4f753d427693f';
const AGENT_PASSWORD_ITERATIONS = 10000000;
const AGENT_WORKSPACE = '/var/www/agent';
const AGENT_BACKUP_DIR = '/var/tmp/my-llm-agent-backups';
const AGENT_DOWNLOAD_DIR = '/var/tmp/my-llm-agent-downloads';
const AGENT_DOWNLOAD_URL = 'https://www.moonlord.cc/service/llm-agent/api/index.php/v1/files';
const RUN_TIMEOUT_SECONDS = 60;
const READ_FILE_MAX_BYTES = 512 * 1024;
const RUN_OUTPUT_MAX_BYTES = 512 * 1024;

date_default_timezone_set('Asia/Shanghai');
mb_internal_encoding('UTF-8');
ini_set('default_charset', 'UTF-8');

function output_json($status_code, $data, $exit = true) {
    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    if ($exit) {
        exit;
    }
}

function output_error($status_code, $message, $exit = true) {
    output_json($status_code, ['error' => ['message' => $message, 'type' => $message, 'code' => $message, 'param' => $message]], $exit);
}

function read_model_config() {
    $content = @file_get_contents(MODELS_FILE);
    if ($content === false) {
        output_error(500, 'config unavailable');
    }
    $config = json_decode($content, true);
    if (!is_array($config) || !isset($config['models']) || !is_array($config['models'])) {
        output_error(500, 'config invalid');
    }
    $models = [];
    foreach ($config['models'] as $model) {
        if (!is_array($model)) {
            continue;
        }
        // supportsToolCall 为 false 的模型，不支持工具调用
        if (isset($model['supportsToolCall']) && $model['supportsToolCall'] === false) {
            continue;
        }
        if (isset($model['id'], $model['url'])) {
            if (is_string($model['id']) && is_string($model['url'])) {
                $models[] = $model;
            }
        }
    }
    $config['models'] = $models;
    return $config;
}

function list_models($config) {
    $ids = [];
    $data = [];
    foreach ($config['models'] as $model) {
        $id = $model['id'];
        $name = isset($model['name']) ? $model['name'] : '';
        if ($id !== '' && !in_array($id, $ids, true)) {
            $ids[] = $id;
            $data[] = ['id' => $id, 'object' => 'model', 'created' => 0, 'owned_by' => $name];
        }
    }
    output_json(200, ['object' => 'list', 'data' => $data]);
}

function find_model_by_id($config, $id) {
    $pool = [];
    foreach ($config['models'] as $model) {
        if ($model['id'] === $id) {
            $pool[] = $model;
        }
    }
    if (count($pool) === 0) {
        return null;
    }
    return $pool[array_rand($pool)];
}

function get_model_info($config, $id) {
    $model = find_model_by_id($config, $id);
    if ($model === null) {
        output_error(404, 'model not found');
    }
    output_json(200, [
        'id' => $id,
        'object' => 'model',
        'created' => 0,
        'owned_by' => isset($model['name']) ? $model['name'] : '',
        'name' => isset($model['name']) ? $model['name'] : '',
        'vendor' => isset($model['vendor']) ? $model['vendor'] : '',
        'desc' => isset($model['desc']) ? $model['desc'] : '',
    ]);
}

function append_agent_log($request, $status_code, $response, $agent = null) {
    if (@filesize(AGENT_LOG) > AGENT_LOG_MAX_BYTES) {
        @file_put_contents(AGENT_LOG, '', LOCK_EX);
    }
    $decoded = is_array($response) ? $response : json_decode($response, true);
    if (!is_array($decoded)) {
        $decoded = $response;
    }
    $record = [
        'timestamp' => date('Y-m-d H:i:s'),
        'request' => $request,
        'agent' => $agent,
        'code' => $status_code,
        'response' => $decoded,
    ];
    $line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    @file_put_contents(AGENT_LOG, $line . "\n", FILE_APPEND | LOCK_EX);
}

function show_agent_log() {
    $content = @file_get_contents(AGENT_LOG);
    $records = [];
    if ($content !== false) {
        foreach (explode("\n", $content) as $line) {
            $record = json_decode(trim($line), true);
            if (is_array($record)) {
                $records[] = $record;
            }
        }
    }
    output_json(200, $records);
}

function clear_agent_log() {
    @file_put_contents(AGENT_LOG, '', LOCK_EX);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'clear ok';
}

function start_sse_stream() {
    if (headers_sent()) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Accel-Buffering: no');
}

// 客户端已断开时立即结束，避免继续请求模型或执行工具
function exit_if_client_aborted($request = null) {
    if (!connection_aborted()) {
        return;
    }
    if ($request !== null) {
        append_agent_log($request, 499, 'client aborted');
    }
    exit;
}

function default_session_settings() {
    return [
        'system_prompt' => default_system_prompt_text(),
        'tools' => ['run_command', 'ask_user', 'read_file', 'write_file', 'search_text', 'replace_text'],
        'local_cli_tools' => AGENT_LOCAL_CLI_TOOLS_COMMANDS,
        'switch_mode' => 'switch',
        'models' => [],
    ];
}

function merge_session_settings($settings) {
    $defaults = default_session_settings();
    if (!is_array($settings)) {
        return $defaults;
    }
    $merged = $defaults;
    if (isset($settings['system_prompt']) && is_string($settings['system_prompt'])) {
        $merged['system_prompt'] = $settings['system_prompt'];
    }
    if (isset($settings['tools']) && is_array($settings['tools'])) {
        $valid_tools = [];
        foreach ($settings['tools'] as $tool) {
            if (is_string($tool) && in_array($tool, ['run_command', 'ask_user', 'read_file', 'write_file', 'search_text', 'replace_text'], true)) {
                $valid_tools[] = $tool;
            }
        }
        $merged['tools'] = array_values(array_unique($valid_tools));
    }
    if (isset($settings['local_cli_tools']) && is_array($settings['local_cli_tools'])) {
        $valid_commands = array_values(array_intersect(AGENT_LOCAL_CLI_TOOLS_COMMANDS, array_filter($settings['local_cli_tools'], 'is_string')));
        if (count($valid_commands) > 0) {
            $merged['local_cli_tools'] = $valid_commands;
        }
    }
    if (isset($settings['switch_mode']) && is_string($settings['switch_mode']) && in_array($settings['switch_mode'], ['switch', 'fast_fail', 'retry_then_switch', 'retry_then_end'], true)) {
        $merged['switch_mode'] = $settings['switch_mode'];
    }
    if (isset($settings['models']) && is_array($settings['models'])) {
        $merged['models'] = array_values(array_filter($settings['models'], function ($model) {
            return is_string($model) && $model !== '';
        }));
    }
    return $merged;
}

function current_session_id() {
    return isset($_COOKIE[AGENT_SESSION_COOKIE]) ? trim((string)$_COOKIE[AGENT_SESSION_COOKIE]) : '';
}

function get_session_settings() {
    $session_id = current_session_id();
    if ($session_id === '') {
        return default_session_settings();
    }
    $data = file_cache_get(AGENT_SESSIONS_FILE, $session_id);
    if (!is_array($data)) {
        return default_session_settings();
    }
    $settings = isset($data['settings']) && is_array($data['settings']) ? $data['settings'] : [];
    return merge_session_settings($settings);
}

function save_session_settings($settings) {
    $session_id = current_session_id();
    if ($session_id === '') {
        return false;
    }
    $data = file_cache_get(AGENT_SESSIONS_FILE, $session_id);
    if (!is_array($data)) {
        return false;
    }
    $expires_at = isset($data['expires_at']) && is_numeric($data['expires_at']) ? (int)$data['expires_at'] : (time() + AGENT_SESSION_TTL);
    $ttl = $expires_at - time();
    if ($ttl <= 0) {
        return false;
    }
    $data['settings'] = merge_session_settings($settings);
    return file_cache_set(AGENT_SESSIONS_FILE, $session_id, $data, $ttl);
}

function create_session() {
    $session_id = bin2hex(random_bytes(32));
    $expires_at = time() + AGENT_SESSION_TTL;
    $data = [
        'expires_at' => $expires_at,
        'settings' => default_session_settings(),
    ];
    if (!file_cache_set(AGENT_SESSIONS_FILE, $session_id, $data, AGENT_SESSION_TTL)) {
        return null;
    }
    return ['session_id' => $session_id, 'expires_at' => $expires_at];
}

function check_session() {
    $session_id = isset($_COOKIE[AGENT_SESSION_COOKIE]) ? trim((string)$_COOKIE[AGENT_SESSION_COOKIE]) : '';
    if ($session_id === '') {
        return false;
    }
    return file_cache_get(AGENT_SESSIONS_FILE, $session_id) !== null;
}

function save_ask_user($ask) {
    $ttl = (int)$ask['expires_at'] + AGENT_ASK_USER_CLEANUP_SECONDS - time();
    return file_cache_set(AGENT_ASK_USER_FILE, $ask['id'], $ask, $ttl);
}

function create_ask_user($question, $options) {
    $ask_id = bin2hex(random_bytes(32));
    $now = time();
    $ask = [
        'id' => $ask_id,
        'question' => $question,
        'options' => $options,
        'created_at' => $now,
        'expires_at' => $now + AGENT_ASK_USER_WAIT_SECONDS,
        'answer' => null,
        'answered_at' => null,
    ];
    if (!save_ask_user($ask)) {
        return null;
    }
    return $ask;
}

function submit_ask_user() {
    $input = file_get_contents('php://input');
    $request = json_decode($input, true);
    $ask_id = is_array($request) && isset($request['id']) && is_string($request['id']) ? $request['id'] : '';
    $action = is_array($request) && isset($request['action']) && $request['action'] === 'cancel' ? 'cancel' : 'answer';
    $answer = is_array($request) && isset($request['answer']) && is_string($request['answer']) ? trim($request['answer']) : '';
    if (!preg_match('/^[a-f0-9]{64}$/', $ask_id)) {
        output_error(400, 'id invalid');
    }
    $ask = file_cache_get(AGENT_ASK_USER_FILE, $ask_id);
    if (!is_array($ask)) {
        output_error(404, 'ask not found');
    }
    if (isset($ask['answer']) && is_string($ask['answer'])) {
        output_error(409, 'ask already answered');
    }
    if (!empty($ask['cancelled'])) {
        output_error(409, 'ask already cancelled');
    }
    if ($action === 'cancel') {
        $ask['cancelled'] = true;
        $ask['cancelled_at'] = time();
        if (!save_ask_user($ask)) {
            output_error(500, 'ask save failed');
        }
        output_json(200, ['ok' => true, 'id' => $ask_id, 'cancelled' => true]);
    }
    $created_at = isset($ask['created_at']) && is_numeric($ask['created_at']) ? (int)$ask['created_at'] : 0;
    if ($created_at > 0 && time() - $created_at > AGENT_ASK_USER_WAIT_SECONDS) {
        output_error(410, '已超时');
    }
    $ask['answer'] = $answer;
    $ask['answered_at'] = time();
    if (!save_ask_user($ask)) {
        output_error(500, 'ask save failed');
    }
    output_json(200, ['ok' => true, 'id' => $ask_id]);
}

function verify_password($password) {
    if (!function_exists('openssl_pbkdf2')) {
        return null;
    }
    $key = openssl_pbkdf2($password, hex2bin(AGENT_PASSWORD_SALT), 32, AGENT_PASSWORD_ITERATIONS, 'sha512');
    if ($key === false) {
        return null;
    }
    return hash_equals(AGENT_PASSWORD_HASH, bin2hex($key));
}

function verify_auth() {
    ignore_user_abort(true);
    set_time_limit(0);
    $input = file_get_contents('php://input');
    $request = json_decode($input, true);
    $password = is_array($request) && isset($request['password']) && is_string($request['password']) ? $request['password'] : '';
    if ($password === '') {
        output_error(400, 'password required');
    }
    $verified = verify_password($password);
    if ($verified === null) {
        output_error(500, 'verify unavailable');
    }
    if (!$verified) {
        output_error(401, 'password incorrect');
    }
    $session = create_session();
    if ($session === null) {
        output_error(500, 'session unavailable');
    }
    setcookie(AGENT_SESSION_COOKIE, $session['session_id'], [
        'expires' => $session['expires_at'],
        'path' => '/service/llm-agent/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    output_json(200, ['ok' => true, 'expires_at' => $session['expires_at']]);
}

function workspace_dir() {
    if (!is_dir(AGENT_WORKSPACE)) {
        @mkdir(AGENT_WORKSPACE, 0755, true);
    }
    $workspace = realpath(AGENT_WORKSPACE);
    return $workspace === false ? null : $workspace;
}

function utf8_text($text) {
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }
    return $text;
}

function resolve_workspace_path($path, $workspace) {
    if (!is_string($path)) {
        return null;
    }
    $path = trim($path);
    if ($path === '') {
        return null;
    }
    return substr($path, 0, 1) === '/' ? $path : $workspace . '/' . $path;
}

function download_dir() {
    if (!is_dir(AGENT_DOWNLOAD_DIR)) {
        @mkdir(AGENT_DOWNLOAD_DIR, 0700, true);
    }
    $dir = realpath(AGENT_DOWNLOAD_DIR);
    return $dir === false ? null : $dir;
}

function create_download_token() {
    return bin2hex(random_bytes(64));
}

function download_url($token, $name) {
    return AGENT_DOWNLOAD_URL . '/' . $token . '/' . rawurlencode($name);
}

function sanitize_download_name($name, $fallback) {
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
    $name = trim(str_replace(['/', '\\'], '_', $name));
    if ($name === '' || $name === '.' || $name === '..') {
        return $fallback;
    }
    return mb_strcut($name, 0, 200, 'UTF-8');
}

function serve_agent_download($token, $name) {
    $dir = download_dir();
    if ($dir === null) {
        output_error(404, 'file not found');
    }
    $subdir = $dir . '/' . $token;
    $path = $subdir . '/' . $name;
    if (is_link($subdir) || !is_dir($subdir) || is_link($path) || !is_file($path)) {
        output_error(404, 'file not found');
    }
    $real_subdir = realpath($subdir);
    $real = realpath($path);
    if ($real === false || $real_subdir === false || strpos($real, $real_subdir . '/') !== 0 || !is_readable($real)) {
        output_error(404, 'file not found');
    }
    $handle = @fopen($real, 'rb');
    if ($handle === false) {
        output_error(404, 'file not found');
    }
    $stat = fstat($handle);
    $size = is_array($stat) && isset($stat['size']) ? (int)$stat['size'] : 0;
    $name = sanitize_download_name($name, $token);
    $fallback = preg_replace('/[^\x20-\x7E]/', '_', $name);
    $fallback = str_replace(['"', '\\', ';'], ['', '_', '_'], $fallback);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . $size);
    header('Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Security-Policy: sandbox');
    while (!feof($handle)) {
        $chunk = fread($handle, 65536);
        if ($chunk === false) {
            break;
        }
        echo $chunk;
        flush();
    }
    fclose($handle);
    exit;
}

// 用户上传的文件：保存到下载目录的随机 token 子目录，文件名净化，不限制大小（由 nginx、php 层限制）
function upload_agent_file() {
    $file = isset($_FILES['file']) ? $_FILES['file'] : null;
    if (!is_array($file) || !isset($file['tmp_name']) || !is_string($file['tmp_name']) || $file['tmp_name'] === '' || !is_uploaded_file($file['tmp_name'])) {
        output_error(400, 'file required');
    }
    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        output_error(400, 'upload failed');
    }
    $dir = download_dir();
    if ($dir === null) {
        output_error(500, 'storage unavailable');
    }
    $token = create_download_token();
    $subdir = $dir . '/' . $token;
    if (!@mkdir($subdir, 0700, true)) {
        output_error(500, 'storage unavailable');
    }
    $name = sanitize_download_name(isset($file['name']) ? $file['name'] : '', $token);
    $path = $subdir . '/' . $name;
    if (!@move_uploaded_file($file['tmp_name'], $path)) {
        output_error(500, 'save failed');
    }
    @chmod($path, 0600);
    clearstatcache(true, $path);
    output_json(200, [
        'name' => $name,
        'path' => $path,
        'size_bytes' => (int)@filesize($path),
        'download_url' => download_url($token, $name),
    ]);
}

function tool_read_file($arguments, $workspace) {
    $path_argument = isset($arguments['path']) ? $arguments['path'] : '';
    if (!is_string($path_argument) || trim($path_argument) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: path'];
    }
    $path = resolve_workspace_path($path_argument, $workspace);
    if ($path === null) {
        return ['ok' => false, 'error_message' => '路径无效'];
    }
    if (is_dir($path)) {
        return ['ok' => false, 'path' => $path, 'error_message' => '目标是目录，不是文件'];
    }
    if (!is_file($path)) {
        return ['ok' => false, 'path' => $path, 'error_message' => '文件不存在'];
    }
    clearstatcache(true, $path);
    $size_bytes = (int)@filesize($path);
    if ($size_bytes >= READ_FILE_MAX_BYTES) {
        return ['ok' => false, 'path' => $path, 'size_bytes' => $size_bytes, 'error_message' => '文件过大: ' . $size_bytes . ' 字节, 仅支持读取小于 512KB 的文件'];
    }
    $content = @file_get_contents($path, false, null, 0, READ_FILE_MAX_BYTES);
    if ($content === false) {
        return ['ok' => false, 'path' => $path, 'error_message' => '文件读取失败'];
    }
    $size_bytes = strlen($content);
    if ($size_bytes >= READ_FILE_MAX_BYTES) {
        return ['ok' => false, 'path' => $path, 'size_bytes' => $size_bytes, 'error_message' => '文件过大: ' . $size_bytes . ' 字节, 仅支持读取小于 512KB 的文件'];
    }
    $modified_time = date('Y-m-d H:i:s', (int)@filemtime($path));
    if (strpos(substr($content, 0, 8192), "\0") !== false) {
        return [
            'ok' => false,
            'path' => $path,
            'size_bytes' => $size_bytes,
            'modified_time' => $modified_time,
            'is_binary' => true,
            'error_message' => '目标是二进制文件，不支持按文本读取',
        ];
    }
    $content = str_replace(["\r\n", "\r"], "\n", utf8_text($content));

    return [
        'ok' => true,
        'path' => $path,
        'size_bytes' => $size_bytes,
        'modified_time' => $modified_time,
        'total_lines' => $content === '' ? 0 : substr_count($content, "\n") + 1,
        'content' => $content,
    ];
}

function count_file_lines($path) {
    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return 0;
    }
    $lines = 0;
    $has_content = false;
    $pending_cr = false;
    while (!feof($handle)) {
        $chunk = fread($handle, 8192);
        if ($chunk === false) {
            break;
        }
        if (strlen($chunk) === 0) {
            continue;
        }
        $has_content = true;
        $offset = 0;
        if ($pending_cr && $chunk[0] === "\n") {
            $offset = 1;
        }
        $pending_cr = false;
        $segment = $offset > 0 ? substr($chunk, $offset) : $chunk;
        // 按 \r\n、\r 归一成 \n 后的换行数统计
        $lines += substr_count($segment, "\n") + substr_count($segment, "\r") - substr_count($segment, "\r\n");
        if (substr($segment, -1) === "\r") {
            $pending_cr = true;
        }
    }
    fclose($handle);
    return $has_content ? $lines + 1 : 0;
}

function tool_write_file($arguments, $workspace) {
    $path_argument = isset($arguments['path']) ? $arguments['path'] : '';
    if (!is_string($path_argument) || trim($path_argument) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: path'];
    }
    $path = resolve_workspace_path($path_argument, $workspace);
    if ($path === null) {
        return ['ok' => false, 'error_message' => '路径无效'];
    }
    if (is_dir($path)) {
        return ['ok' => false, 'path' => $path, 'error_message' => '目标是目录，不能写入文件'];
    }
    if (!array_key_exists('content', $arguments) || !is_string($arguments['content'])) {
        return ['ok' => false, 'path' => $path, 'error_message' => '缺少必填参数: content'];
    }
    $content = utf8_text($arguments['content']);
    if (strpos($content, "\xEF\xBB\xBF") === 0) {
        $content = substr($content, 3);
    }
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $total_lines = $content === '' ? 0 : substr_count($content, "\n") + 1;
    $existed = is_file($path);
    if ($existed) {
        // 保持原文件的 BOM 和换行符
        clearstatcache(true, $path);
        $head = (string)@file_get_contents($path, false, null, 0, 8192);
        if (strpos($head, "\xEF\xBB\xBF") === 0) {
            $content = "\xEF\xBB\xBF" . $content;
        }
        if (strpos($head, "\r\n") !== false) {
            $content = str_replace("\n", "\r\n", $content);
        } elseif (strpos($head, "\r") !== false) {
            $content = str_replace("\n", "\r", $content);
        }
    }
    $backup_path = null;
    $source_modified_time = $existed ? @filemtime($path) : false;
    if ($existed) {
        if (!is_dir(AGENT_BACKUP_DIR) && !@mkdir(AGENT_BACKUP_DIR, 0700, true)) {
            return ['ok' => false, 'path' => $path, 'error_message' => '备份失败，未写入文件'];
        }
        $backup_name = date('Ymd-His') . '-' . bin2hex(random_bytes(32));
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        if ($extension !== '') {
            $backup_name .= '.' . $extension;
        }
        $backup_path = AGENT_BACKUP_DIR . '/' . $backup_name;
        if (!@copy($path, $backup_path)) {
            return ['ok' => false, 'path' => $path, 'error_message' => '备份失败，未写入文件'];
        }
        @chmod($backup_path, 0600);
        if ($source_modified_time !== false) {
            @touch($backup_path, $source_modified_time);
        }
    }
    $parent = dirname($path);
    if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
        return ['ok' => false, 'path' => $path, 'error_message' => '创建目录失败'];
    }
    $bytes = @file_put_contents($path, $content, LOCK_EX);
    if ($bytes === false) {
        return ['ok' => false, 'path' => $path, 'error_message' => '文件写入失败'];
    }

    $result = [
        'ok' => true,
        'path' => $path,
        'size_bytes' => $bytes,
        'modified_time' => date('Y-m-d H:i:s', (int)@filemtime($path)),
        'total_lines' => $total_lines,
        'created' => !$existed,
    ];
    if ($existed) {
        clearstatcache(true, $backup_path);
        $result['backup_path'] = $backup_path;
        $result['backup_size_bytes'] = (int)@filesize($backup_path);
        $result['backup_modified_time'] = date('Y-m-d H:i:s', (int)@filemtime($backup_path));
        $result['backup_total_lines'] = count_file_lines($backup_path);
    }
    return $result;
}

// stdout 与 stderr 总量超过上限时一起写入临时文件，避免占满内存和撑爆上下文
function append_command_output(&$stdout, &$stderr, &$spills, $stream_index, $chunk) {
    if ($spills === false) {
        return;
    }
    if (is_array($spills)) {
        fwrite($spills[$stream_index]['handle'], $chunk);
        return;
    }
    if ($stream_index === 0) {
        $stdout .= $chunk;
    } else {
        $stderr .= $chunk;
    }
    if (strlen($stdout) + strlen($stderr) < RUN_OUTPUT_MAX_BYTES) {
        return;
    }
    $dir = download_dir();
    if ($dir === null) {
        $spills = false;
        return;
    }
    $spills = [];
    foreach (['stdout', 'stderr'] as $index => $stream_name) {
        $token = create_download_token();
        $subdir = $dir . '/' . $token;
        @mkdir($subdir, 0700, true);
        $filename = $stream_name . '.log';
        $path = $subdir . '/' . $filename;
        $handle = @fopen($path, 'wb');
        if ($handle === false) {
            foreach ($spills as $spill) {
                fclose($spill['handle']);
                @unlink($spill['path']);
            }
            $spills = false;
            return;
        }
        @chmod($path, 0600);
        $spills[$index] = ['token' => $token, 'name' => $filename, 'path' => $path, 'handle' => $handle];
    }
    fwrite($spills[0]['handle'], $stdout);
    fwrite($spills[1]['handle'], $stderr);
    $stdout = '';
    $stderr = '';
}

function match_extension_filters($filename, $include_patterns, $exclude_patterns) {
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $basename = strtolower($filename);

    foreach ($exclude_patterns as $pattern) {
        $pattern = strtolower(trim($pattern));
        if ($pattern === '' || $pattern === '*') {
            continue;
        }
        $regex = '/^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . '$/';
        if (preg_match($regex, $basename) || preg_match($regex, '.' . $extension)) {
            return false;
        }
    }

    if (empty($include_patterns) || in_array('*', $include_patterns, true)) {
        return true;
    }

    foreach ($include_patterns as $pattern) {
        $pattern = strtolower(trim($pattern));
        if ($pattern === '') {
            continue;
        }
        $regex = '/^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . '$/';
        if (preg_match($regex, $basename) || preg_match($regex, '.' . $extension)) {
            return true;
        }
    }

    return false;
}

function normalize_extension_patterns($value) {
    if (is_array($value)) {
        $result = [];
        foreach ($value as $pattern) {
            if (is_string($pattern) && trim($pattern) !== '') {
                $result[] = trim($pattern);
            }
        }
        return $result;
    }
    if (!is_string($value) || trim($value) === '') {
        return [];
    }
    $patterns = explode(',', $value);
    $result = [];
    foreach ($patterns as $pattern) {
        $pattern = trim($pattern);
        if ($pattern !== '') {
            $result[] = $pattern;
        }
    }
    return $result;
}

function search_text_in_file($path, $pattern, $mode, $context_lines) {
    clearstatcache(true, $path);
    if ((int)@filesize($path) >= READ_FILE_MAX_BYTES) {
        return ['ok' => false, 'error' => '文件过大，跳过'];
    }
    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return ['ok' => false, 'error' => '无法读取文件'];
    }
    // 只读文件头部做二进制检测，避免整文件读入内存
    $head = '';
    while (strlen($head) < 8192 && !feof($handle)) {
        $head .= fread($handle, 8192 - strlen($head));
    }
    if (strlen($head) > 0 && strpos($head, "\0") !== false) {
        fclose($handle);
        return ['ok' => false, 'error' => '二进制文件，跳过'];
    }
    rewind($handle);

    $is_regex = $mode === 'regex';
    if ($is_regex) {
        $delimiter = '/';
        $regex_pattern = strpos($pattern, $delimiter) === 0 ? $pattern : $delimiter . $pattern . $delimiter;
        if (@preg_match($regex_pattern, '') === false) {
            fclose($handle);
            return ['ok' => false, 'error' => '正则表达式无效: ' . $pattern];
        }
    }

    // 逐行流式读取，内存占用与文件大小无关
    $matches = [];
    $match_count = 0;
    $total_lines = 0;
    $window = [];  // 最近的 context_lines 行，作为匹配的前置上下文
    $pending = [];  // 已匹配但 after 上下文尚未补全的行
    while (($raw_line = fgets($handle)) !== false) {
        $total_lines++;
        $line = utf8_text(rtrim($raw_line, "\r\n"));

        foreach ($pending as $key => $entry) {
            if ($entry['after_remaining'] > 0) {
                $pending[$key]['context'][] = ['line_number' => $total_lines, 'text' => $line];
                $pending[$key]['after_remaining']--;
            }
        }
        foreach ($pending as $key => $entry) {
            if ($entry['after_remaining'] === 0) {
                $matches[] = ['line_number' => $entry['line_number'], 'context' => $entry['context']];
                unset($pending[$key]);
            }
        }

        $found = false;
        if ($is_regex) {
            $found = preg_match($regex_pattern, $line) === 1;
        } else {
            $found = strpos($line, $pattern) !== false;
        }
        if ($found) {
            $match_count++;
            $before = [];
            foreach ($window as $entry) {
                $before[] = ['line_number' => $entry['line_number'], 'text' => $entry['text']];
            }
            $pending[] = [
                'line_number' => $total_lines,
                'after_remaining' => $context_lines,
                'context' => array_merge($before, [['line_number' => $total_lines, 'text' => $line]]),
            ];
        }

        $window[] = ['line_number' => $total_lines, 'text' => $line];
        if (count($window) > $context_lines) {
            array_shift($window);
        }
    }
    fclose($handle);

    // 文件结束时，补全剩余匹配的上下文
    foreach ($pending as $entry) {
        $matches[] = ['line_number' => $entry['line_number'], 'context' => $entry['context']];
    }

    return [
        'ok' => true,
        'total_lines' => $total_lines,
        'match_count' => $match_count,
        'matches' => $matches,
    ];
}

function collect_matching_files($directory, $include_patterns, $exclude_patterns, &$file_list, $depth = 0) {
    if ($depth > 20) {
        return;
    }
    $handle = @opendir($directory);
    if ($handle === false) {
        return;
    }
    while (($entry = readdir($handle)) !== false) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full_path = $directory . '/' . $entry;
        if (is_dir($full_path)) {
            collect_matching_files($full_path, $include_patterns, $exclude_patterns, $file_list, $depth + 1);
            continue;
        }
        if (!is_file($full_path)) {
            continue;
        }
        if (!match_extension_filters($entry, $include_patterns, $exclude_patterns)) {
            continue;
        }
        $file_list[] = $full_path;
    }
    closedir($handle);
}

function tool_search_text($arguments, $workspace) {
    $directory_argument = isset($arguments['directory']) ? $arguments['directory'] : '';
    if (!is_string($directory_argument) || trim($directory_argument) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: directory'];
    }
    $directory = resolve_workspace_path($directory_argument, $workspace);
    if ($directory === null) {
        return ['ok' => false, 'error_message' => '路径无效'];
    }
    if (!is_dir($directory)) {
        return ['ok' => false, 'directory' => $directory, 'error_message' => '目录不存在'];
    }

    $source = isset($arguments['source']) ? $arguments['source'] : '';
    if (!is_string($source) || trim($source) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: source'];
    }
    $include_patterns = normalize_extension_patterns(isset($arguments['include']) ? $arguments['include'] : '*');
    $exclude_patterns = normalize_extension_patterns(isset($arguments['exclude']) ? $arguments['exclude'] : '');
    $mode = isset($arguments['pattern']) ? $arguments['pattern'] : 'text';
    if (!is_string($mode) || ($mode !== 'text' && $mode !== 'regex')) {
        $mode = 'text';
    }
    $context_lines = isset($arguments['context_lines']) ? (int)$arguments['context_lines'] : 2;
    if ($context_lines < 0) {
        $context_lines = 0;
    }

    $file_list = [];
    collect_matching_files($directory, $include_patterns, $exclude_patterns, $file_list);

    $results = [];
    $total_matches = 0;
    $scanned = 0;
    foreach ($file_list as $file_path) {
        $scanned++;
        $search_result = search_text_in_file($file_path, $source, $mode, $context_lines);
        if (!$search_result['ok']) {
            continue;
        }
        if ($search_result['match_count'] === 0) {
            continue;
        }
        $total_matches += $search_result['match_count'];
        $results[] = [
            'path' => $file_path,
            'match_count' => $search_result['match_count'],
            'total_lines' => $search_result['total_lines'],
            'matches' => $search_result['matches'],
        ];
    }

    $return_value = [
        'ok' => true,
        'directory' => $directory,
        'scanned_files' => $scanned,
        'total_matches' => $total_matches,
        'results' => $results,
    ];

    $json_size = strlen(json_encode($return_value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    if ($json_size >= RUN_OUTPUT_MAX_BYTES) {
        $dir = download_dir();
        if ($dir !== null) {
            $token = create_download_token();
            $subdir = $dir . '/' . $token;
            @mkdir($subdir, 0700, true);
            $spill_path = $subdir . '/search_results.json';
            $handle = @fopen($spill_path, 'wb');
            if ($handle !== false) {
                @fwrite($handle, json_encode($return_value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                @fclose($handle);
                @chmod($spill_path, 0600);
                clearstatcache(true, $spill_path);
                $return_value['results_file'] = $spill_path;
                $return_value['results_url'] = download_url($token, 'search_results.json');
                $return_value['results_size_bytes'] = (int)@filesize($spill_path);
                unset($return_value['results']);
            }
        }
    }

    return $return_value;
}

function tool_replace_text($arguments, $workspace) {
    $directory_argument = isset($arguments['directory']) ? $arguments['directory'] : '';
    if (!is_string($directory_argument) || trim($directory_argument) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: directory'];
    }
    $directory = resolve_workspace_path($directory_argument, $workspace);
    if ($directory === null) {
        return ['ok' => false, 'error_message' => '路径无效'];
    }
    if (!is_dir($directory)) {
        return ['ok' => false, 'directory' => $directory, 'error_message' => '目录不存在'];
    }

    $source = isset($arguments['source']) ? $arguments['source'] : '';
    if (!is_string($source) || trim($source) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: source'];
    }
    if (!array_key_exists('replace', $arguments) || !is_string($arguments['replace'])) {
        return ['ok' => false, 'error_message' => '缺少必填参数: replace'];
    }
    $replace = $arguments['replace'];
    $include_patterns = normalize_extension_patterns(isset($arguments['include']) ? $arguments['include'] : '*');
    $exclude_patterns = normalize_extension_patterns(isset($arguments['exclude']) ? $arguments['exclude'] : '');
    $mode = isset($arguments['pattern']) ? $arguments['pattern'] : 'text';
    if (!is_string($mode) || ($mode !== 'text' && $mode !== 'regex')) {
        $mode = 'text';
    }
    $regex_pattern = null;
    if ($mode === 'regex') {
        $delimiter = '/';
        $regex_pattern = strpos($source, $delimiter) === 0 ? $source : $delimiter . $source . $delimiter;
        if (@preg_match($regex_pattern, '') === false) {
            return ['ok' => false, 'error_message' => '正则表达式无效: ' . $source];
        }
    }

    $file_list = [];
    collect_matching_files($directory, $include_patterns, $exclude_patterns, $file_list);

    $results = [];
    $total_replacements = 0;
    $scanned = 0;
    $is_regex = $mode === 'regex';
    foreach ($file_list as $file_path) {
        $scanned++;
        // 符号链接跟随目标文件替换，保持链接结构不变
        $target_path = $file_path;
        if (is_link($file_path)) {
            $resolved = realpath($file_path);
            if ($resolved === false || !is_file($resolved)) {
                continue;
            }
            $target_path = $resolved;
        }
        $handle = @fopen($target_path, 'rb');
        if ($handle === false) {
            continue;
        }
        // 只读文件头部做二进制检测，避免整文件读入内存
        $head = '';
        while (strlen($head) < 8192 && !feof($handle)) {
            $head .= fread($handle, 8192 - strlen($head));
        }
        if (strlen($head) > 0 && strpos($head, "\0") !== false) {
            fclose($handle);
            continue;
        }
        rewind($handle);

        // 逐行流式处理写入临时文件，再原子改名，内存占用与文件大小无关
        $temp_path = $target_path . '.replace-tmp-' . bin2hex(random_bytes(8));
        $temp_handle = @fopen($temp_path, 'wb');
        if ($temp_handle === false) {
            fclose($handle);
            continue;
        }

        // 保持原文件的 BOM 和换行符
        $changed_lines = [];
        $file_replacements = 0;
        $total_lines = 0;
        $bom = '';
        while (($raw_line = fgets($handle)) !== false) {
            $total_lines++;
            if (substr($raw_line, -2) === "\r\n") {
                $line_end = "\r\n";
            } elseif (substr($raw_line, -1) === "\n") {
                $line_end = "\n";
            } elseif (substr($raw_line, -1) === "\r") {
                $line_end = "\r";
            } else {
                $line_end = '';
            }
            $line = utf8_text(rtrim($raw_line, "\r\n"));
            if ($total_lines === 1 && strpos($line, "\xEF\xBB\xBF") === 0) {
                $bom = "\xEF\xBB\xBF";
                $line = substr($line, 3);
            }
            if ($is_regex) {
                $new_line = preg_replace($regex_pattern, $replace, $line, -1, $line_replacements);
            } else {
                $new_line = str_replace($source, $replace, $line, $line_replacements);
            }
            if ($new_line !== null && $new_line !== $line) {
                $changed_lines[] = [
                    'line_number' => $total_lines,
                    'before' => $line,
                    'after' => $new_line,
                ];
                $file_replacements += $line_replacements;
                $line = $new_line;
            }
            fwrite($temp_handle, ($total_lines === 1 ? $bom : '') . $line . $line_end);
        }
        fclose($handle);
        fclose($temp_handle);

        if ($file_replacements === 0) {
            @unlink($temp_path);
            continue;
        }
        $total_replacements += $file_replacements;

        $result = [
            'path' => $file_path,
            'replacements' => $file_replacements,
            'total_lines' => $total_lines,
            'changed_lines' => $changed_lines,
        ];

        $existed = is_file($target_path);
        $backup_path = null;
        if ($existed) {
            if (!is_dir(AGENT_BACKUP_DIR) && !@mkdir(AGENT_BACKUP_DIR, 0700, true)) {
                $result['ok'] = false;
                $result['error_message'] = '备份失败，未写入文件';
                $results[] = $result;
                @unlink($temp_path);
                continue;
            }
            $backup_name = date('Ymd-His') . '-' . bin2hex(random_bytes(32));
            $extension = pathinfo($file_path, PATHINFO_EXTENSION);
            if ($extension !== '') {
                $backup_name .= '.' . $extension;
            }
            $backup_path = AGENT_BACKUP_DIR . '/' . $backup_name;
            if (!@copy($target_path, $backup_path)) {
                $result['ok'] = false;
                $result['error_message'] = '备份失败，未写入文件';
                $results[] = $result;
                @unlink($temp_path);
                continue;
            }
            @chmod($backup_path, 0600);
        }
        if (!@rename($temp_path, $target_path)) {
            $result['ok'] = false;
            $result['error_message'] = '文件写入失败';
            @unlink($temp_path);
        } else {
            clearstatcache(true, $target_path);
            $result['ok'] = true;
            $result['size_bytes'] = (int)@filesize($target_path);
            $result['modified_time'] = date('Y-m-d H:i:s', (int)@filemtime($target_path));
            if ($backup_path !== null) {
                clearstatcache(true, $backup_path);
                $result['backup_path'] = $backup_path;
            }
        }

        $results[] = $result;
    }

    $return_value = [
        'ok' => true,
        'directory' => $directory,
        'scanned_files' => $scanned,
        'total_replacements' => $total_replacements,
        'results' => $results,
    ];

    $json_size = strlen(json_encode($return_value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    if ($json_size >= RUN_OUTPUT_MAX_BYTES) {
        $dir = download_dir();
        if ($dir !== null) {
            $token = create_download_token();
            $subdir = $dir . '/' . $token;
            @mkdir($subdir, 0700, true);
            $spill_path = $subdir . '/replace_results.json';
            $handle = @fopen($spill_path, 'wb');
            if ($handle !== false) {
                @fwrite($handle, json_encode($return_value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                @fclose($handle);
                @chmod($spill_path, 0600);
                clearstatcache(true, $spill_path);
                $return_value['results_file'] = $spill_path;
                $return_value['results_url'] = download_url($token, 'replace_results.json');
                $return_value['results_size_bytes'] = (int)@filesize($spill_path);
                unset($return_value['results']);
            }
        }
    }

    return $return_value;
}

function tool_run_command($arguments, $workspace) {
    $command = isset($arguments['command']) ? $arguments['command'] : '';
    if (!is_string($command) || trim($command) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: command'];
    }
    $timeout = RUN_TIMEOUT_SECONDS;
    if (isset($arguments['timeout']) && $arguments['timeout'] !== '') {
        $timeout_value = $arguments['timeout'];
        $timeout_text = is_string($timeout_value) ? $timeout_value : json_encode($timeout_value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_numeric($timeout_value) || (int)$timeout_value != $timeout_value || (int)$timeout_value < 1 || (int)$timeout_value > 3600) {
            return ['ok' => false, 'error_message' => 'timeout 必须是 1-3600 的整数，当前值: ' . $timeout_text];
        }
        $timeout = (int)$timeout_value;
    }

    // 数组形式直接执行，不经过 PHP shell 拼接
    $process_command = ['timeout', '-k', '5', (string)$timeout, 'sh', '-c', $command];
    $pipes = [];
    $started = microtime(true);
    $process = @proc_open($process_command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $workspace);
    if (!is_resource($process)) {
        return ['ok' => false, 'error_message' => '启动进程失败'];
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $spills = null;
    $exit_code = null;
    $running = true;
    $deadline = $started + $timeout + 10;
    while ($running || !feof($pipes[1]) || !feof($pipes[2])) {
        $read = [];
        if (!feof($pipes[1])) {
            $read[] = $pipes[1];
        }
        if (!feof($pipes[2])) {
            $read[] = $pipes[2];
        }
        if (count($read) > 0) {
            $write = null;
            $except = null;
            @stream_select($read, $write, $except, 0, 100000);
            foreach ($read as $stream) {
                $chunk = fread($stream, 8192);
                if ($chunk === false || $chunk === '') {
                    continue;
                }
                if ($stream === $pipes[1]) {
                    append_command_output($stdout, $stderr, $spills, 0, $chunk);
                } else {
                    append_command_output($stdout, $stderr, $spills, 1, $chunk);
                }
            }
        } else {
            usleep(10000);
        }
        $status = proc_get_status($process);
        $running = $status['running'];
        if (!$running && $exit_code === null) {
            $exit_code = $status['exitcode'];
        }
        if ($deadline !== null && microtime(true) > $deadline) {
            @proc_terminate($process, 9);
            if ($exit_code === null) {
                $exit_code = -1;
            }
            break;
        }
    }
    if (is_array($spills)) {
        foreach ($spills as $spill) {
            fclose($spill['handle']);
        }
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    $close_code = proc_close($process);
    if ($exit_code === null) {
        $exit_code = $close_code;
    }
    $run_time_ms = (int)round((microtime(true) - $started) * 1000);

    $stdout = utf8_text($stdout);
    $stderr = utf8_text($stderr);
    $timed_out = in_array($exit_code, [124, 137, -1], true) && $run_time_ms >= $timeout * 1000;
    $result = [
        'ok' => $exit_code === 0 && !$timed_out,
        'command' => $command,
        'exit_code' => $exit_code,
        'timed_out' => $timed_out,
        'working_directory' => $workspace,
        'run_time_ms' => $run_time_ms,
    ];
    if (is_array($spills)) {
        clearstatcache(true, $spills[0]['path']);
        $result['stdout_file'] = $spills[0]['path'];
        $result['stdout_size_bytes'] = (int)@filesize($spills[0]['path']);
        $result['stdout_url'] = download_url($spills[0]['token'], $spills[0]['name']);
        clearstatcache(true, $spills[1]['path']);
        $result['stderr_file'] = $spills[1]['path'];
        $result['stderr_size_bytes'] = (int)@filesize($spills[1]['path']);
        $result['stderr_url'] = download_url($spills[1]['token'], $spills[1]['name']);
    } else {
        $result['stdout'] = $stdout;
        $result['stderr'] = $stderr;
    }
    if ($timed_out) {
        $result['error_message'] = '执行超时: ' . $timeout . ' 秒, 进程已终止';
    } elseif ($exit_code !== 0) {
        $result['error_message'] = '命令退出码非 0: ' . $exit_code;
    }
    return $result;
}

function tool_ask_user($arguments, $workspace, $on_ask_user, &$stream_log) {
    $question = isset($arguments['question']) ? $arguments['question'] : '';
    if (!is_string($question) || trim($question) === '') {
        return ['ok' => false, 'error_message' => '缺少必填参数: question'];
    }
    $options = [];
    if (array_key_exists('options', $arguments) && $arguments['options'] !== null) {
        if (!is_array($arguments['options'])) {
            return ['ok' => false, 'error_message' => 'options 必须是字符串数组'];
        }
        foreach ($arguments['options'] as $option) {
            if (!is_string($option)) {
                return ['ok' => false, 'error_message' => 'options 必须是字符串数组'];
            }
            $option = trim($option);
            if ($option !== '') {
                $options[] = $option;
            }
        }
    }
    if ($on_ask_user === null) {
        return ['ok' => false, 'error_message' => '当前非流式请求，不支持向用户提问，请自行决定并说明'];
    }
    $ask = create_ask_user(trim($question), $options);
    if ($ask === null) {
        return ['ok' => false, 'error_message' => '提问保存失败'];
    }
    $on_ask_user($ask);
    $deadline = time() + AGENT_ASK_USER_WAIT_SECONDS;
    while (time() < $deadline) {
        sleep(AGENT_ASK_USER_POLL_SECONDS);
        stream_output($stream_log, ": ping\n\n");
        if (connection_aborted()) {
            return ['ok' => false, 'error_message' => '用户已断开连接'];
        }
        $current = file_cache_get(AGENT_ASK_USER_FILE, $ask['id']);
        if (is_array($current)) {
            if (!empty($current['cancelled'])) {
                return ['ok' => false, 'error_message' => '用户已取消回答'];
            }
            if (isset($current['answer']) && is_string($current['answer'])) {
                return [
                    'ok' => true,
                    'answer' => $current['answer'],
                ];
            }
        }
    }
    return ['ok' => false, 'error_message' => '等待用户回答超时'];
}

function execute_tool($name, $arguments, $workspace, $ask_user_emit = null, &$stream_log = null) {
    if ($name === 'run_command') {
        return tool_run_command($arguments, $workspace);
    }
    if ($name === 'ask_user') {
        return tool_ask_user($arguments, $workspace, $ask_user_emit, $stream_log);
    }
    if ($name === 'read_file') {
        return tool_read_file($arguments, $workspace);
    }
    if ($name === 'write_file') {
        return tool_write_file($arguments, $workspace);
    }
    if ($name === 'search_text') {
        return tool_search_text($arguments, $workspace);
    }
    if ($name === 'replace_text') {
        return tool_replace_text($arguments, $workspace);
    }
    return ['ok' => false, 'error_message' => '未知工具: ' . $name];
}

function agent_tool_definitions() {
    return [
        [
            'type' => 'function',
            'function' => [
                        'name' => 'run_command',
                        'description' => '执行 shell 命令，返回退出码、stdout、stderr、耗时和是否超时。实际以 `timeout -k 5 <秒> sh -c <命令>` 方式执行，命令由 sh 解释执行，超时后进程被强制终止。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'command' => ['type' => 'string', 'description' => '要执行的 shell 命令（在工作目录内执行）'],
                        'timeout' => ['type' => 'integer', 'description' => '执行超时时间（单位秒，范围 1-3600，默认 60 秒）', 'minimum' => 1, 'maximum' => 3600],
                    ],
                    'required' => ['command'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'ask_user',
                'description' => '向用户提问并等待回答，用户可以从提供的选项列表中选择。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'question' => ['type' => 'string', 'description' => '要向用户提出的问题'],
                        'options' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '提供的选项列表（文本数组，用户可以手动输入或不选）'],
                    ],
                    'required' => ['question'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'read_file',
                'description' => '读取文本文件，返回文件内容、大小、修改时间、行数。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => ['type' => 'string', 'description' => '读取文件路径（相对工作目录，或绝对路径，文件必须小于 512KB）'],
                    ],
                    'required' => ['path'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'write_file',
                'description' => '写入文本文件，文件不存在则创建，已存在则覆盖全部内容，并保持原文件的 BOM 和换行符。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => ['type' => 'string', 'description' => '写入文件路径（相对工作目录，或绝对路径）'],
                        'content' => ['type' => 'string', 'description' => '要写入的文本内容（UTF-8 编码）'],
                    ],
                    'required' => ['path', 'content'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'search_text',
                'description' => '在指定目录的文本文件中搜索文本或正则表达式，返回每个匹配的文件、行号和上下文。超过 512KB 的文件跳过。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'directory' => ['type' => 'string', 'description' => '搜索目录（相对工作目录，或绝对路径）'],
                        'include' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '包含的文件后缀数组，支持 * 通配符，默认 *（所有文件），如 ["*.php", "*.js"]'],
                        'exclude' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '排除的文件后缀数组，支持 * 通配符，如 ["*.min.js", "*.map"]'],
                        'source' => ['type' => 'string', 'description' => '搜索的文本内容（仅支持单行，不含换行符）'],
                        'pattern' => ['type' => 'string', 'description' => '搜索模式：text（普通文本）或 regex（正则表达式），默认 text', 'enum' => ['text', 'regex']],
                        'context_lines' => ['type' => 'integer', 'description' => '每处匹配前后各显示的上下文行数，默认 2'],
                    ],
                    'required' => ['directory', 'source'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'replace_text',
                'description' => '在指定目录的文本文件中批量替换文本或正则表达式，写入前自动备份原文件，并保持原文件的 BOM 和换行符。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'directory' => ['type' => 'string', 'description' => '替换目录（相对工作目录，或绝对路径）'],
                        'include' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '包含的文件后缀数组，支持 * 通配符，默认 *（所有文件）'],
                        'exclude' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '排除的文件后缀数组，支持 * 通配符'],
                        'source' => ['type' => 'string', 'description' => '要替换的文本内容（仅支持单行，不含换行符）'],
                        'pattern' => ['type' => 'string', 'description' => '替换模式：text（普通文本）或 regex（正则表达式），默认 text', 'enum' => ['text', 'regex']],
                        'replace' => ['type' => 'string', 'description' => '替换后的文本'],
                    ],
                    'required' => ['directory', 'source', 'replace'],
                ],
            ],
        ],
    ];
}

function default_system_prompt_text() {
    return implode("\n", [
        '你是一个 LLM Agent 智能助手，可以调用 LLM 工具完成任务。',
        '可用工具：run_command（执行命令）、ask_user（询问用户）、read_file（读取文件）、write_file（写入文件）、search_text（搜索文本）、replace_text（替换文本）。',
        '',
        '需要用户确认同意或补充信息时，使用 ask_user 提问，不要替用户做重要的选择。',
        '对于关键的外部信息，或者命令执行的效果，使用工具进行确认，不做凭空猜测。',
        '最终回答时，使用和用户提问相同的语言。',
        '',
        '为了完成复杂的任务：',
        '1. 可以组合使用可用工具',
        '2. 可以尝试使用系统内的各种命令、软件、组件等',
        '3. 可以尝试编写 shell、python 脚本代码等',
        '4. 可以尝试访问互联网获取需要的数据或软件等',
        '',
        '当前日期：{date}',
        '操作系统：{system}',
        '工作目录：{workspace}',
        '本地命令行工具：{local_cli_tools}',
        '',
        '可下载文件的保存位置：' . AGENT_DOWNLOAD_DIR . '/<token>/<文件名>',
        '可下载文件的链接格式：' . AGENT_DOWNLOAD_URL . '/<token>/<URL 编码的文件名>',
        '用户无法直接访问服务器的文件',
        '因此，需要向用户提供文件时，用 `openssl rand -hex 64` 生成随机 `<token>`，作为临时文件夹，保存到指定位置',
        '然后，按指定的格式拼接，得到下载链接，提供给用户，可以使用 markdown 代码来展示',
        '其它不需要下载的普通的临时文件，放到 `/var/tmp/` 中的 `my-llm-agent-downloads` 文件夹以外的位置',
        '用户上传的文件也保存在上述保存位置，用户消息中会给出服务器路径和下载链接，文本文件可以用 read_file 读取',
        '',
        '需要注意，后续的所有操作，都必须严格按照以下规范执行，除非得到用户的额外确认和明确同意：',
        '1. 只允许在当前工程所在文件夹和系统临时文件夹内新增、修改、删除文件，禁止直接访问其它文件夹的文件',
        '2. 禁止执行关机、重启操作，禁止关停重要的应用程序或系统服务',
        '3. 禁止修改当前工程的代码记录。例如禁止执行 Git Commit、Revert 等命令',
    ]);
}

function apply_prompt_variables($prompt, $workspace) {
    $system_info = php_uname('s') . ' ' . php_uname('r');
    $prompt = str_replace('{date}', date('Y-m-d'), $prompt);
    $prompt = str_replace('{system}', $system_info, $prompt);
    $prompt = str_replace('{workspace}', $workspace, $prompt);
    if (strpos($prompt, '{local_cli_tools}') !== false) {
        $prompt = str_replace('{local_cli_tools}', local_cli_tools_prompt_text(), $prompt);
    }
    return $prompt;
}

// 探测本地命令行工具的位置和版本，失败时返回 ['_error' => 原因]
function detect_local_cli_tools($commands = null) {
    $workspace = workspace_dir();
    if ($workspace === null) {
        return ['_error' => '工作目录不可用'];
    }
    if ($commands === null) {
        $settings = get_session_settings();
        $commands = isset($settings['local_cli_tools']) && is_array($settings['local_cli_tools'])
            ? $settings['local_cli_tools']
            : AGENT_LOCAL_CLI_TOOLS_COMMANDS;
    }
    $commands = array_values(array_intersect(AGENT_LOCAL_CLI_TOOLS_COMMANDS, array_filter((array)$commands, 'is_string')));
    if (count($commands) === 0) {
        $commands = AGENT_LOCAL_CLI_TOOLS_COMMANDS;
    }
    $special_cases = [];
    foreach (array_intersect(array_keys(AGENT_LOCAL_CLI_TOOLS_SPECIAL_CASES_GET_VERSION), $commands) as $name) {
        $special_cases[] = $name . ') v=' . AGENT_LOCAL_CLI_TOOLS_SPECIAL_CASES_GET_VERSION[$name];
    }
    $script = "for c in " . implode(' ', array_map('escapeshellarg', $commands)) . '; do p=$(command -v "$c" 2>/dev/null) || continue; case "$c" in ' . implode(' ;; ', $special_cases) . ' ;; *) v=$("$c" --version 2>/dev/null | head -n 1) ;; esac; printf \'%s\t%s\t%s\n\' "$c" "$p" "$v"; done';
    $result = tool_run_command(['command' => $script, 'timeout' => 45], $workspace);
    if (!is_array($result) || empty($result['ok'])) {
        $message = is_array($result) && isset($result['error_message']) ? $result['error_message'] : '探测执行失败';
        return ['_error' => $message];
    }
    if (!isset($result['stdout']) || !is_string($result['stdout'])) {
        return ['_error' => '探测无输出'];
    }
    $tools = [];
    foreach (explode("\n", $result['stdout']) as $line) {
        $parts = explode("\t", $line, 3);
        if (count($parts) === 3 && $parts[1] !== '') {
            $tools[$parts[0]] = ['path' => $parts[1], 'version' => trim(preg_replace("/\x1B\[[0-9;]*[A-Za-z]/", '', $parts[2]))];
        }
    }
    if (count($tools) === 0) {
        return ['_error' => '服务器上均未找到这些命令'];
    }
    return $tools;
}

// 生成 {local_cli_tools} 变量的替换内容
function local_cli_tools_prompt_text() {
    $tools = detect_local_cli_tools();
    $lines = [];
    foreach (is_array($tools) ? $tools : [] as $name => $tool) {
        if (!is_array($tool) || !isset($tool['path'])) {
            continue;
        }
        $line = '- ' . $name . ': ' . $tool['path'];
        if (isset($tool['version']) && $tool['version'] !== '') {
            $line .= ', 版本 ' . $tool['version'];
        }
        $lines[] = $line;
    }
    if (count($lines) === 0) {
        return '<探测失败>';
    }
    return implode("\n", $lines);
}

function call_model($model, $payload) {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'curl unavailable'];
    }
    $payload_json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $curl_request = curl_init($model['url']);
    if ($curl_request === false) {
        return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'curl init error'];
    }
    $headers = ['Content-Type: application/json'];
    if (!empty($model['apiKey'])) {
        $headers[] = 'Authorization: Bearer ' . $model['apiKey'];
    }
    curl_setopt_array($curl_request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload_json,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    $body = curl_exec($curl_request);
    $status_code = curl_getinfo($curl_request, CURLINFO_HTTP_CODE);
    if ($body === false) {
        return ['ok' => false, 'status' => 502, 'data' => null, 'error' => 'upstream unavailable'];
    }
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'status' => 502, 'data' => null, 'error' => 'upstream json unavailable'];
    }
    if ($status_code >= 400) {
        return ['ok' => false, 'status' => $status_code, 'data' => $decoded, 'error' => 'upstream error'];
    }
    if (isset($decoded['error'])) {
        return ['ok' => false, 'status' => 502, 'data' => $decoded, 'error' => 'upstream json contains error'];
    }
    if (!isset($decoded['choices'][0]['message']) || !is_array($decoded['choices'][0]['message'])) {
        return ['ok' => false, 'status' => 502, 'data' => null, 'error' => 'upstream response invalid'];
    }
    return ['ok' => true, 'status' => $status_code, 'data' => $decoded, 'error' => ''];
}

function call_model_stream($model, $payload, $on_delta) {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'curl unavailable'];
    }
    $payload_json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $curl_request = curl_init($model['url']);
    if ($curl_request === false) {
        return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'curl init error'];
    }
    $state = [
        'raw' => '',
        'buffer' => '',
        'saw_data' => false,
        'error' => null,
        'id' => '',
        'created' => 0,
        'model' => $model['id'],
        'system_fingerprint' => null,
        'role' => 'assistant',
        'content' => '',
        'reasoning_content' => '',
        'tool_calls' => [],
        'finish_reason' => '',
        'usage' => null,
    ];
    $handle_data = function ($data) use (&$state, $on_delta) {
        exit_if_client_aborted();
        if ($data === '' || $data === '[DONE]') {
            return;
        }
        $chunk = json_decode($data, true);
        if (!is_array($chunk)) {
            return;
        }
        if (isset($chunk['error'])) {
            $state['error'] = $chunk['error'];
            return;
        }
        if (isset($chunk['id']) && is_string($chunk['id']) && $chunk['id'] !== '') {
            $state['id'] = $chunk['id'];
        }
        if (isset($chunk['created']) && is_numeric($chunk['created'])) {
            $state['created'] = (int)$chunk['created'];
        }
        if (isset($chunk['model']) && is_string($chunk['model']) && $chunk['model'] !== '') {
            $state['model'] = $chunk['model'];
        }
        if (isset($chunk['system_fingerprint'])) {
            $state['system_fingerprint'] = $chunk['system_fingerprint'];
        }
        if (isset($chunk['usage']) && is_array($chunk['usage'])) {
            $state['usage'] = $chunk['usage'];
        }
        if (!isset($chunk['choices'][0]) || !is_array($chunk['choices'][0])) {
            return;
        }
        $choice = $chunk['choices'][0];
        if (isset($choice['finish_reason']) && is_string($choice['finish_reason']) && $choice['finish_reason'] !== '') {
            $state['finish_reason'] = $choice['finish_reason'];
        }
        $delta = isset($choice['delta']) && is_array($choice['delta']) ? $choice['delta'] : [];
        if (isset($delta['role']) && is_string($delta['role']) && $delta['role'] !== '') {
            $state['role'] = $delta['role'];
        }
        if (isset($delta['content'])) {
            if (is_string($delta['content'])) {
                $state['content'] .= $delta['content'];
            } elseif (is_array($delta['content'])) {
                foreach ($delta['content'] as $part) {
                    if (isset($part['text']) && is_string($part['text'])) {
                        $state['content'] .= $part['text'];
                    }
                }
            }
        }
        if (isset($delta['reasoning_content']) && is_string($delta['reasoning_content'])) {
            $state['reasoning_content'] .= $delta['reasoning_content'];
        }
        if (isset($delta['tool_calls']) && is_array($delta['tool_calls'])) {
            foreach ($delta['tool_calls'] as $position => $tool_call) {
                if (!is_array($tool_call)) {
                    continue;
                }
                $tool_index = isset($tool_call['index']) && is_numeric($tool_call['index']) ? (int)$tool_call['index'] : (int)$position;
                if (!isset($state['tool_calls'][$tool_index])) {
                    $state['tool_calls'][$tool_index] = [
                        'id' => '',
                        'type' => 'function',
                        'function' => ['name' => '', 'arguments' => ''],
                    ];
                }
                if (isset($tool_call['id']) && is_string($tool_call['id']) && $tool_call['id'] !== '') {
                    $state['tool_calls'][$tool_index]['id'] = $tool_call['id'];
                }
                if (isset($tool_call['type']) && is_string($tool_call['type']) && $tool_call['type'] !== '') {
                    $state['tool_calls'][$tool_index]['type'] = $tool_call['type'];
                }
                if (isset($tool_call['function']['name']) && is_string($tool_call['function']['name'])) {
                    $state['tool_calls'][$tool_index]['function']['name'] .= $tool_call['function']['name'];
                }
                if (isset($tool_call['function']['arguments']) && is_string($tool_call['function']['arguments'])) {
                    $state['tool_calls'][$tool_index]['function']['arguments'] .= $tool_call['function']['arguments'];
                }
            }
        }
        if ($on_delta !== null) {
            $on_delta($delta, [
                'id' => $state['id'],
                'created' => $state['created'],
                'model' => $state['model'],
            ]);
        }
    };
    $headers = ['Content-Type: application/json'];
    if (!empty($model['apiKey'])) {
        $headers[] = 'Authorization: Bearer ' . $model['apiKey'];
    }
    curl_setopt_array($curl_request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload_json,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION => function ($curl_request, $chunk) use (&$state, $handle_data) {
            $state['raw'] .= $chunk;
            $status_code = (int)curl_getinfo($curl_request, CURLINFO_HTTP_CODE);
            if ($status_code >= 400) {
                return strlen($chunk);
            }
            $state['buffer'] .= $chunk;
            $state['buffer'] = str_replace("\r\n", "\n", $state['buffer']);
            $lines = explode("\n", $state['buffer']);
            $state['buffer'] = array_pop($lines);
            foreach ($lines as $line) {
                if (strpos($line, 'data:') !== 0) {
                    continue;
                }
                $data = trim(substr($line, 5));
                if ($data === '') {
                    continue;
                }
                $state['saw_data'] = true;
                $handle_data($data);
            }
            return strlen($chunk);
        },
    ]);
    $result = curl_exec($curl_request);
    $status_code = (int)curl_getinfo($curl_request, CURLINFO_HTTP_CODE);
    if ($result === false) {
        return ['ok' => false, 'status' => 502, 'data' => null, 'error' => 'upstream unavailable'];
    }
    if ($state['buffer'] !== '' && strpos($state['buffer'], 'data:') === 0) {
        $state['saw_data'] = true;
        $handle_data(trim(substr($state['buffer'], 5)));
    }
    if ($state['error'] !== null) {
        return ['ok' => false, 'status' => 502, 'data' => null, 'error' => 'upstream stream contains error'];
    }
    if ($status_code >= 400) {
        $decoded = json_decode($state['raw'], true);
        return ['ok' => false, 'status' => $status_code, 'data' => is_array($decoded) ? $decoded : null, 'error' => 'upstream error'];
    }
    if (!$state['saw_data']) {
        $decoded = json_decode($state['raw'], true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'status' => 502, 'data' => null, 'error' => 'upstream json unavailable'];
        }
        if (isset($decoded['error'])) {
            return ['ok' => false, 'status' => 502, 'data' => $decoded, 'error' => 'upstream json contains error'];
        }
        if (!isset($decoded['choices'][0]['message']) || !is_array($decoded['choices'][0]['message'])) {
            return ['ok' => false, 'status' => 502, 'data' => null, 'error' => 'upstream response invalid'];
        }
        return ['ok' => true, 'status' => $status_code, 'data' => $decoded, 'error' => ''];
    }
    ksort($state['tool_calls']);
    $message = ['role' => $state['role'], 'content' => $state['content']];
    if ($state['reasoning_content'] !== '') {
        $message['reasoning_content'] = $state['reasoning_content'];
    }
    if (count($state['tool_calls']) > 0) {
        $message['tool_calls'] = array_values($state['tool_calls']);
    }
    $response = [
        'id' => $state['id'] !== '' ? $state['id'] : 'chatcmpl-' . bin2hex(random_bytes(16)),
        'object' => 'chat.completion',
        'created' => $state['created'] > 0 ? $state['created'] : time(),
        'model' => $state['model'],
        'choices' => [[
            'index' => 0,
            'message' => $message,
            'finish_reason' => $state['finish_reason'] !== '' ? $state['finish_reason'] : 'stop',
        ]],
    ];
    if ($state['system_fingerprint'] !== null) {
        $response['system_fingerprint'] = $state['system_fingerprint'];
    }
    if ($state['usage'] !== null) {
        $response['usage'] = $state['usage'];
    }
    return ['ok' => true, 'status' => $status_code, 'data' => $response, 'error' => ''];
}

function normalize_chat_completion_response($response, $model_id) {
    $response['choices'] = array_values($response['choices']);
    $response['id'] = isset($response['id']) && is_string($response['id']) && $response['id'] !== '' ? $response['id'] : 'chatcmpl-' . bin2hex(random_bytes(16));
    $response['object'] = 'chat.completion';
    $response['created'] = isset($response['created']) && is_numeric($response['created']) ? (int)$response['created'] : time();
    $response['model'] = isset($response['model']) && is_string($response['model']) && $response['model'] !== '' ? $response['model'] : $model_id;

    foreach ($response['choices'] as $index => &$choice) {
        $choice['index'] = isset($choice['index']) && is_int($choice['index']) ? $choice['index'] : $index;
        $choice['finish_reason'] = isset($choice['finish_reason']) && is_string($choice['finish_reason']) ? $choice['finish_reason'] : 'stop';
    }
    unset($choice);
    return $response;
}

function agent_message_reasoning_content($message) {
    if (isset($message['reasoning_content']) && is_string($message['reasoning_content']) && $message['reasoning_content'] !== '') {
        return $message['reasoning_content'];
    }
    return '';
}

function stream_output(&$log, $text) {
    $log .= $text;
    echo $text;
    flush();
}

function output_sse_event(&$log, $event) {
    stream_output($log, 'data: ' . json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n");
}

function output_agent_tool_event(&$log, $index, $round, $name, $arguments, $result = null) {
    $event = [
        'type' => 'agent_tool',
        'index' => $index,
        'round' => $round,
        'name' => $name,
        'arguments' => $arguments,
    ];
    if ($result !== null) {
        $event['result'] = $result;
    }
    output_sse_event($log, $event);
}

function output_agent_ask_user_event(&$log, $ask) {
    output_sse_event($log, [
        'type' => 'agent_ask_user',
        'id' => $ask['id'],
        'question' => $ask['question'],
        'options' => $ask['options'],
        'expires_at' => $ask['expires_at'],
        'wait_seconds' => AGENT_ASK_USER_WAIT_SECONDS,
    ]);
}

function output_agent_error_event(&$log, $status, $body) {
    output_sse_event($log, ['type' => 'agent_error', 'status' => $status, 'body' => $body]);
    stream_output($log, "data: [DONE]\n\n");
}

function output_chat_completion_chunk(&$log, $chunk, $choices, $usage = null) {
    $chunk['choices'] = $choices;
    if ($usage !== null) {
        $chunk['usage'] = $usage;
    }
    stream_output($log, 'data: ' . json_encode($chunk, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n");
}

function output_agent_stream_delta(&$log, $chunk, $delta) {
    $out = [];
    if (isset($delta['role']) && is_string($delta['role'])) {
        $out['role'] = $delta['role'];
    }
    if (isset($delta['content']) && $delta['content'] !== null) {
        $out['content'] = $delta['content'];
    }
    if (isset($delta['reasoning_content']) && is_string($delta['reasoning_content'])) {
        $out['reasoning_content'] = $delta['reasoning_content'];
    }
    if (count($out) === 0) {
        return;
    }
    output_chat_completion_chunk($log, $chunk, [[
        'index' => 0,
        'delta' => $out,
        'finish_reason' => null,
    ]]);
}

function output_chat_completion_stream(&$log, $response, $content_streamed = false) {
    start_sse_stream();

    $chunk = [
        'id' => $response['id'],
        'object' => 'chat.completion.chunk',
        'created' => $response['created'],
        'model' => $response['model'],
    ];
    if (isset($response['system_fingerprint'])) {
        $chunk['system_fingerprint'] = $response['system_fingerprint'];
    }

    $choice = $response['choices'][0];
    $message = $choice['message'];
    if (!$content_streamed) {
        $delta = ['role' => 'assistant', 'content' => isset($message['content']) ? $message['content'] : ''];
        if (isset($message['reasoning_content']) && is_string($message['reasoning_content'])) {
            $delta['reasoning_content'] = $message['reasoning_content'];
        }
        $first_chunk = $chunk;
        $first_chunk['agent_trace'] = $response['agent_trace'];
        $first_chunk['agent_messages'] = $response['agent_messages'];
        output_chat_completion_chunk($log, $first_chunk, [[
            'index' => $choice['index'],
            'delta' => $delta,
            'finish_reason' => null,
        ]]);
    }

    $finish_chunk = $chunk;
    $finish_chunk['agent_trace'] = $response['agent_trace'];
    $finish_chunk['agent_messages'] = $response['agent_messages'];
    output_chat_completion_chunk($log, $finish_chunk, [[
        'index' => $choice['index'],
        'delta' => new stdClass(),
        'finish_reason' => $choice['finish_reason'],
    ]]);

    if (isset($response['usage'])) {
        output_chat_completion_chunk($log, $chunk, [], $response['usage']);
    }

    stream_output($log, "data: [DONE]\n\n");
}

function agent_request($config) {
    ignore_user_abort(true);
    set_time_limit(0);
    $input = file_get_contents('php://input');
    $request = json_decode($input, true);
    if (!is_array($request)) {
        append_agent_log($input, 400, 'request invalid');
        output_error(400, 'request invalid');
    }
    if (!isset($request['messages']) || !is_array($request['messages']) || count($request['messages']) === 0) {
        append_agent_log($request, 400, 'messages invalid');
        output_error(400, 'messages invalid');
    }

    $model = find_model_by_id($config, isset($request['model']) ? $request['model'] : '');
    if ($model === null) {
        append_agent_log($request, 404, 'model not found');
        output_error(404, 'model not found');
    }
    $workspace = workspace_dir();
    if ($workspace === null) {
        append_agent_log($request, 500, 'workspace unavailable');
        output_error(500, 'workspace unavailable');
    }

    $original_stream = isset($request['stream']) && $request['stream'] === true;
    $stream_log = '';
    $session_settings = get_session_settings();
    $messages = $request['messages'];
    $system_prompt = trim((string)$session_settings['system_prompt']);
    if ($system_prompt !== '') {
        $system_prompt = apply_prompt_variables($system_prompt, $workspace);
        array_unshift($messages, ['role' => 'system', 'content' => $system_prompt]);
    }
    $enabled_tools = $session_settings['tools'];
    $tools = array_values(array_filter(agent_tool_definitions(), function ($tool) use ($enabled_tools) {
        $name = isset($tool['function']['name']) ? $tool['function']['name'] : '';
        return in_array($name, $enabled_tools, true);
    }));
    $trace = [];
    $turn_messages = [];
    $response = null;
    $content_streamed = false;
    $stream_started = false;
    $stream_chunk = null;
    $round_has_tool_calls = false;
    $round_forwarded = false;
    $emit_delta = function ($delta, $envelope = null) use (&$stream_started, &$round_has_tool_calls, &$round_forwarded, &$stream_log, &$stream_chunk, $model, $request) {
        exit_if_client_aborted($request);
        if (isset($delta['tool_calls']) && is_array($delta['tool_calls']) && count($delta['tool_calls']) > 0) {
            $round_has_tool_calls = true;
            return;
        }
        if ($round_has_tool_calls) {
            return;
        }
        $reasoning = isset($delta['reasoning_content']) ? $delta['reasoning_content'] : null;
        $has_reasoning = is_string($reasoning) && $reasoning !== '';
        $has_content = isset($delta['content']) && $delta['content'] !== null && $delta['content'] !== '';
        if (!$has_reasoning && !$has_content) {
            return;
        }
        if (!$stream_started) {
            start_sse_stream();
            $stream_started = true;
        }
        if ($stream_chunk === null) {
            $stream_chunk = [
                'id' => isset($envelope['id']) && is_string($envelope['id']) && $envelope['id'] !== '' ? $envelope['id'] : 'chatcmpl-' . bin2hex(random_bytes(16)),
                'object' => 'chat.completion.chunk',
                'created' => isset($envelope['created']) && is_int($envelope['created']) && $envelope['created'] > 0 ? $envelope['created'] : time(),
                'model' => isset($envelope['model']) && is_string($envelope['model']) && $envelope['model'] !== '' ? $envelope['model'] : $model['id'],
            ];
        }
        $round_forwarded = true;
        output_agent_stream_delta($stream_log, $stream_chunk, $delta);
        exit_if_client_aborted($request);
    };
    $ask_user_emit = null;
    if ($original_stream) {
        $ask_user_emit = function ($ask) use (&$stream_started, &$stream_log, $request) {
            exit_if_client_aborted($request);
            if (!$stream_started) {
                start_sse_stream();
                $stream_started = true;
            }
            output_agent_ask_user_event($stream_log, $ask);
            exit_if_client_aborted($request);
        };
    }

    $round = 0;
    $agent = [];
    while (true) {
        exit_if_client_aborted($request);
        $round++;
        $payload = $request;
        $payload['model'] = $model['id'];
        $payload['messages'] = $messages;
        if ($tools === []) {
            unset($payload['tools'], $payload['tool_choice']);
        } else {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }
        $payload['stream'] = $original_stream;
        if ($original_stream) {
            $payload['stream_options'] = ['include_usage' => true];
        } else {
            unset($payload['stream_options']);
        }
        $round_has_tool_calls = false;
        $round_forwarded = false;

        if ($original_stream) {
            $result = call_model_stream($model, $payload, $emit_delta);
        } else {
            $result = call_model($model, $payload);
        }
        $agent[] = [
            'request' => $payload,
            'code' => $result['status'],
            'response' => $result['data'] !== null ? $result['data'] : $result['error'],
        ];
        exit_if_client_aborted($request);
        if (!$result['ok']) {
            if ($stream_started) {
                $error_body = $result['data'] !== null ? json_encode($result['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $result['error'];
                output_agent_error_event($stream_log, $result['status'], $error_body);
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                append_agent_log($request, $result['status'], $stream_log, $agent);
                exit;
            }
            if ($result['data'] !== null) {
                output_json($result['status'], $result['data'], false);
            } else {
                output_error($result['status'], $result['error'], false);
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            append_agent_log($request, $result['status'], $result['data'] !== null ? $result['data'] : $result['error'], $agent);
            exit;
        }

        $response = $result['data'];
        $response['choices'] = array_values($response['choices']);
        $message = $response['choices'][0]['message'];
        $tool_calls = isset($message['tool_calls']) && is_array($message['tool_calls']) ? $message['tool_calls'] : [];
        if (count($tool_calls) === 0) {
            $content_streamed = $round_forwarded;
            $final_content = '';
            if (isset($message['content'])) {
                if (is_string($message['content'])) {
                    $final_content = $message['content'];
                } elseif (is_array($message['content'])) {
                    foreach ($message['content'] as $part) {
                        if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                            $final_content .= $part['text'];
                        }
                    }
                }
            }
            $final_message = ['role' => 'assistant', 'content' => $final_content];
            $reasoning_content = agent_message_reasoning_content($message);
            if ($reasoning_content !== '') {
                $final_message['reasoning_content'] = $reasoning_content;
            }
            $turn_messages[] = $final_message;
            break;
        }

        $normalized_calls = [];
        foreach ($tool_calls as $tool_call) {
            $call_id = isset($tool_call['id']) && is_string($tool_call['id']) && $tool_call['id'] !== ''
                ? $tool_call['id']
                : 'call_' . bin2hex(random_bytes(8));
            $call_name = isset($tool_call['function']['name']) && is_string($tool_call['function']['name'])
                ? $tool_call['function']['name']
                : '';
            $raw_arguments = isset($tool_call['function']['arguments']) ? $tool_call['function']['arguments'] : '';
            if (is_array($raw_arguments)) {
                $raw_arguments = json_encode($raw_arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            if (!is_string($raw_arguments)) {
                $raw_arguments = '{}';
            }
            $normalized_calls[] = [
                'id' => $call_id,
                'type' => 'function',
                'function' => ['name' => $call_name, 'arguments' => $raw_arguments],
            ];
        }
        // 思考模型（DeepSeek / Kimi / GLM 等）要求工具循环内原样回传 reasoning_content
        $assistant_content = array_key_exists('content', $message) ? $message['content'] : null;
        if ($assistant_content === '' || $assistant_content === []) {
            $assistant_content = null;
        }
        $assistant_message = [
            'role' => 'assistant',
            'content' => $assistant_content,
        ];
        $reasoning_content = agent_message_reasoning_content($message);
        if ($reasoning_content !== '') {
            $assistant_message['reasoning_content'] = $reasoning_content;
        }
        $assistant_message['tool_calls'] = $normalized_calls;
        $messages[] = $assistant_message;
        $turn_messages[] = $assistant_message;

        foreach ($normalized_calls as $tool_call) {
            exit_if_client_aborted($request);
            $tool_started = microtime(true);
            $call_name = $tool_call['function']['name'];
            $raw_arguments = $tool_call['function']['arguments'];
            $arguments = json_decode($raw_arguments, true);
            $arguments_valid = is_array($arguments);
            if (!$arguments_valid) {
                $arguments = [];
            }
            // 解析失败时展示原始的参数字符串，便于排查问题；执行仍然跳过
            $display_arguments = $arguments_valid ? $arguments : $raw_arguments;
            // 流式请求：工具执行前和执行完各推送一次事件，便于前端实时展示
            if ($original_stream) {
                if (!$stream_started) {
                    start_sse_stream();
                    $stream_started = true;
                }
                output_agent_tool_event($stream_log, count($trace), $round, $call_name, $display_arguments);
                exit_if_client_aborted($request);
            }
            if (!in_array($call_name, $enabled_tools, true)) {
                $tool_result = ['ok' => false, 'error_message' => '工具未启用'];
            } elseif (!$arguments_valid) {
                $tool_result = ['ok' => false, 'error_message' => '工具参数不是合法的 JSON 对象'];
            } else {
                $tool_result = execute_tool($call_name, $arguments, $workspace, $ask_user_emit, $stream_log);
            }
            $result_common = ['ok' => $tool_result['ok']];
            if (array_key_exists('error_message', $tool_result)) {
                $result_common['error_message'] = $tool_result['error_message'];
            }
            $result_common['cost_time_ms'] = (int)round((microtime(true) - $tool_started) * 1000);
            unset($tool_result['ok'], $tool_result['error_message']);
            $tool_result = $result_common + $tool_result;
            exit_if_client_aborted($request);
            if ($original_stream) {
                output_agent_tool_event($stream_log, count($trace), $round, $call_name, $display_arguments, $tool_result);
            }
            $tool_message = [
                'role' => 'tool',
                'tool_call_id' => $tool_call['id'],
                'content' => json_encode($tool_result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];
            $messages[] = $tool_message;
            $turn_messages[] = $tool_message;
            $trace[] = [
                'round' => $round,
                'name' => $call_name,
                'arguments' => $display_arguments,
                'result' => $tool_result,
            ];
        }
    }

    $response = normalize_chat_completion_response($response, $model['id']);
    $response['agent_trace'] = $trace;
    $response['agent_messages'] = $turn_messages;
    if ($original_stream) {
        if ($stream_chunk !== null) {
            $response['id'] = $stream_chunk['id'];
            $response['created'] = $stream_chunk['created'];
            $response['model'] = $stream_chunk['model'];
        }
        output_chat_completion_stream($stream_log, $response, $content_streamed);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        append_agent_log($request, 200, $stream_log, $agent);
        return;
    }
    output_json(200, $response, false);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    append_agent_log($request, 200, $response, $agent);
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$path = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '';

if ($method === 'POST' && $path === '/v1/auth/verify') {
    verify_auth();
}
if ($method === 'GET' && strpos($path, '/v1/files/') === 0) {
    if (!preg_match('#^/v1/files/([a-f0-9]{128})/(.+)$#', $path, $matches)) {
        output_error(404, 'file not found');
    }
    serve_agent_download($matches[1], rawurldecode($matches[2]));
}
if (!check_session()) {
    header('X-Session-ID-Required: 1');
    output_error(401, 'session invalid');
}
if ($method === 'GET') {
    if ($path === '/v1/settings/get') {
        output_json(200, array_merge(get_session_settings(), ['default_system_prompt' => default_system_prompt_text()]));
    } elseif ($path === '/v1/log/view') {
        show_agent_log();
    } elseif ($path === '/v1/log/clear') {
        clear_agent_log();
    } elseif ($path === '/v1/local-cli-tools') {
        $commands = isset($_GET['tools']) && is_string($_GET['tools']) ? explode(',', $_GET['tools']) : null;
        $tools = detect_local_cli_tools($commands);
        output_json(200, is_array($tools) ? $tools : []);
    } elseif (strpos($path, '/v1/models/') === 0) {
        $config = read_model_config();
        get_model_info($config, urldecode(substr($path, strlen('/v1/models/'))));
    } else {
        $config = read_model_config();
        list_models($config);
    }
} elseif ($method === 'POST') {
    if ($path === '/v1/settings/set') {
        $input = file_get_contents('php://input');
        $request = json_decode($input, true);
        if (!is_array($request)) {
            output_error(400, 'request invalid');
        }
        $saved = save_session_settings($request);
        if (!$saved) {
            output_error(500, 'save failed');
        }
        output_json(200, get_session_settings());
    } elseif ($path === '/v1/ask_user/answer') {
        submit_ask_user();
    } elseif ($path === '/v1/files/upload') {
        upload_agent_file();
    } elseif ($path === '/v1/chat/completions') {
        $config = read_model_config();
        agent_request($config);
    } else {
        output_error(404, 'not found');
    }
} else {
    header('Allow: GET, POST');
    output_error(405, 'method not allowed');
}
