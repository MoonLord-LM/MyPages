<?php

# 需要配置文件：
# /var/www/config/local.json
# 配置文件格式：
# { "MySQL": { "host", "port", "tls", "username", "password" } }
# { "Elasticsearch": { "host", "port", "tls", "username", "password" } }

const LOCAL_CONFIG_FILE = '/var/www/config/local.json';
const QUARK_DB_NAME = 'moonlord_cc';
const QUARK_API = 'https://drive-h.quark.cn/1/clouddrive/share/sharepage';
const QUARK_SHARE_URL_PATTERN = '~^https://pan\.quark\.cn/s/([A-Za-z0-9]{12})~';
const QUARK_API_CONCURRENCY = 100;
const QUARK_DATA_DIR = '/var/www/deploy/MoonLord-LM/quark';
const QUARK_EXPORT_KEEP_COUNT = 3;
const ERROR_LOG_FILE = '/var/www/deploy/MoonLord-LM/php-error.log';

date_default_timezone_set('Asia/Shanghai');
mb_internal_encoding('UTF-8');
ini_set('default_charset', 'UTF-8');
ini_set('error_log', ERROR_LOG_FILE);

function output_json($status_code, $data, $exit = true) {
    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    if ($exit) {
        exit;
    }
}

function output_error($status_code, $message) {
    output_json($status_code, ['error' => ['message' => $message, 'type' => $message, 'code' => $message, 'param' => $message]]);
}

function allow_request_method($allowed_methods) {
    if (!in_array($_SERVER['REQUEST_METHOD'], $allowed_methods, true)) {
        header('Allow: ' . implode(', ', $allowed_methods));
        output_error(405, 'method not allowed');
    }
}

function read_database_config() {
    $content = @file_get_contents(LOCAL_CONFIG_FILE);
    if ($content === false) {
        error_log('database config unavailable');
        output_error(500, 'database config unavailable');
    }
    $config = json_decode($content, true);
    if (!is_array($config) || !isset($config['MySQL']) || !is_array($config['MySQL'])) {
        error_log('database config empty');
        output_error(500, 'database config empty');
    }
    $database = $config['MySQL'];
    foreach (['host', 'port', 'username', 'password'] as $field) {
        if (!isset($database[$field]) || !is_string($database[$field]) || $database[$field] === '') {
            error_log('database config incomplete: ' . $field);
            output_error(500, 'database config incomplete');
        }
    }
    return $database;
}

function read_elasticsearch_config() {
    $content = @file_get_contents(LOCAL_CONFIG_FILE);
    if ($content === false) {
        error_log('elasticsearch config unavailable');
        output_error(500, 'elasticsearch config unavailable');
    }
    $config = json_decode($content, true);
    if (!is_array($config) || !isset($config['Elasticsearch']) || !is_array($config['Elasticsearch'])) {
        error_log('elasticsearch config empty');
        output_error(500, 'elasticsearch config empty');
    }
    $elasticsearch = $config['Elasticsearch'];
    foreach (['host', 'port', 'username', 'password'] as $field) {
        if (!isset($elasticsearch[$field]) || !is_string($elasticsearch[$field]) || $elasticsearch[$field] === '') {
            error_log('elasticsearch config incomplete: ' . $field);
            output_error(500, 'elasticsearch config incomplete');
        }
    }
    return $elasticsearch;
}

function open_quark_db() {
    if (!extension_loaded('pdo_mysql')) {
        error_log('pdo_mysql extension unavailable');
        output_error(500, 'pdo_mysql extension unavailable');
    }
    $config = read_database_config();
    $dsn = 'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => true,
    ];
    if (isset($config['tls']) && $config['tls'] === true) {
        $options[PDO::MYSQL_ATTR_SSL_CAPATH] = '/etc/ssl/certs';
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }
    try {
        $db = new PDO($dsn, $config['username'], $config['password'], $options);
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        try {
            $db->query('SELECT 1 FROM `' . QUARK_DB_NAME . '`.`quark_share` LIMIT 0')->closeCursor();
        } catch (PDOException $exception) {
            $db->exec('CREATE DATABASE IF NOT EXISTS `' . QUARK_DB_NAME . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $db->exec('USE `' . QUARK_DB_NAME . '`');
            $db->exec(CREATE_QUARK_SHARE_TABLE);
        }
        $db->exec('USE `' . QUARK_DB_NAME . '`');
    } catch (Throwable $exception) {
        error_log('database unavailable: ' . $exception->getMessage());
        output_error(500, 'database unavailable');
    }
    return $db;
}

const CREATE_QUARK_SHARE_TABLE = <<<'SQL'
CREATE TABLE IF NOT EXISTS quark_share (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
    share_url VARCHAR(64) NOT NULL COMMENT '分享链接',
    check_valid BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '链接有效性: 0=未验证, 1=验证有效, 2=验证失效, 3=需要密码',
    check_status BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '链接有效性最新一次检查的状态码: 取 token/detail 接口 status 字段',
    check_code BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '链接有效性最新一次检查的业务码: 取 token/detail 接口 code 字段',
    check_message VARCHAR(255) NULL DEFAULT NULL COMMENT '链接有效性最新一次检查的提示信息: 取 token/detail 接口 message 字段',
    check_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '链接有效性最新一次检查的时间, 毫秒时间戳',
    share_title VARCHAR(255) NULL DEFAULT NULL COMMENT '分享标题: 取 detail 接口 data.share.title 字段',
    share_desc MEDIUMTEXT NULL COMMENT '分享描述: 取 detail 接口 data.list 中顶层文件夹的下一层子文件夹的 file_name 字段, 去重排序后, 用换行符拼接',
    share_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享时间, 毫秒时间戳: 取 detail 接口 data.share.first_file.updated_at 字段, 值为 0 时取 data.share.created_at 字段',
    author VARCHAR(64) NULL DEFAULT NULL COMMENT '分享用户昵称: 取 token 接口 data.author.nick_name 字段',
    file_entry_count BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '文件条目数, 含文件夹: 取 detail 接口 data.share.all_file_num 字段',
    file_count BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '文件数量, 不含文件夹: 取 detail 接口 data.share.file_only_num 字段',
    file_size BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '文件总大小, 单位字节: 取 detail 接口 data.share.size 字段',
    share_url_type BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '链接类型: 1=公开, 2=私密: 取 token 接口 data.url_type 字段',
    share_expired_type BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '有效期类型, 1=永久, 2=1天, 3=7天, 4=30天, 5=60天, 6=100天, 7=180天: 取 token 接口 data.expired_type 字段',
    share_status BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享状态, 1=正常, 3=失效: 取 detail 接口 data.share.status 字段',
    share_expired_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享到期时间, 毫秒时间戳: 取 detail 接口 data.share.expired_at 字段',
    share_created_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享创建时间, 毫秒时间戳: 取 detail 接口 data.share.created_at 字段',
    share_updated_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享更新时间, 毫秒时间戳: 取 detail 接口 data.share.updated_at 字段',
    share_first_file_updated_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '首个文件或文件夹的更新时间, 毫秒时间戳: 取 detail 接口 data.share.first_file.updated_at 字段',
    created_time DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '记录创建时间',
    updated_time DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6) COMMENT '记录更新时间',
    share_url_key VARCHAR(64) GENERATED ALWAYS AS (
        REPLACE(share_url, 'https://pan.quark.cn/s/', '')
    ) STORED NOT NULL COMMENT '搜索加速 share_url',
    share_title_search VARCHAR(255) GENERATED ALWAYS AS (
        REGEXP_REPLACE(share_title, '[^a-zA-Z0-9_\\u3400-\\u4DBF\\u4E00-\\u9FFF\\uFF10-\\uFF19\\uFF21-\\uFF3A\\uFF41-\\uFF5A\\u3040-\\u309F\\u30A0-\\u30FF\\uAC00-\\uD7AF]', '')
    ) STORED NULL COMMENT '搜索加速 share_title',
    share_desc_search MEDIUMTEXT GENERATED ALWAYS AS (
        REGEXP_REPLACE(share_desc, '[^a-zA-Z0-9_\\u3400-\\u4DBF\\u4E00-\\u9FFF\\uFF10-\\uFF19\\uFF21-\\uFF3A\\uFF41-\\uFF5A\\u3040-\\u309F\\u30A0-\\u30FF\\uAC00-\\uD7AF]', '')
    ) STORED NULL COMMENT '搜索加速 share_desc',
    PRIMARY KEY (id),
    UNIQUE KEY uk_quark_share_url (share_url),
    KEY idx_quark_share_valid_id (check_valid, id),
    KEY idx_quark_share_valid_url (check_valid, share_url),
    KEY idx_quark_share_valid_check_time (check_valid, check_time),
    KEY idx_quark_share_valid_time_url (check_valid, share_time DESC, share_url ASC),
    KEY idx_quark_share_valid_size (check_valid, file_size),
    KEY idx_quark_share_valid_url_key (check_valid, share_url_key),
    KEY idx_quark_share_updated_time_id_asc (updated_time ASC, id ASC),
    KEY idx_quark_share_updated_time_id_desc (updated_time DESC, id DESC),
    FULLTEXT KEY idx_quark_share_search_ngram (share_title_search, share_desc_search) WITH PARSER ngram
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='夸克分享链接表';
SQL;

const UPDATE_QUARK_VALID_LINK = <<<'SQL'
UPDATE quark_share
SET check_valid = 1,
    check_status = :check_status,
    check_code = :check_code,
    check_message = :check_message,
    check_time = :check_time,
    share_title = :share_title,
    share_desc = :share_desc,
    share_time = :share_time,
    author = :author,
    file_entry_count = :file_entry_count,
    file_count = :file_count,
    file_size = :file_size,
    share_url_type = :share_url_type,
    share_expired_type = :share_expired_type,
    share_status = :share_status,
    share_expired_time = :share_expired_time,
    share_created_time = :share_created_time,
    share_updated_time = :share_updated_time,
    share_first_file_updated_time = :share_first_file_updated_time
WHERE id = :id AND check_valid <= 1
SQL;

const UPDATE_QUARK_INVALID_LINK = <<<'SQL'
UPDATE quark_share
SET check_valid = 2,
    check_status = :check_status,
    check_code = :check_code,
    check_message = :check_message,
    check_time = :check_time,
    share_title = COALESCE(:share_title, share_title),
    share_desc = COALESCE(:share_desc, share_desc),
    share_time = COALESCE(:share_time, share_time),
    author = COALESCE(:author, author),
    file_entry_count = COALESCE(:file_entry_count, file_entry_count),
    file_count = COALESCE(:file_count, file_count),
    file_size = COALESCE(:file_size, file_size),
    share_url_type = COALESCE(:share_url_type, share_url_type),
    share_expired_type = COALESCE(:share_expired_type, share_expired_type),
    share_status = COALESCE(:share_status, share_status),
    share_expired_time = COALESCE(:share_expired_time, share_expired_time),
    share_created_time = COALESCE(:share_created_time, share_created_time),
    share_updated_time = COALESCE(:share_updated_time, share_updated_time),
    share_first_file_updated_time = COALESCE(:share_first_file_updated_time, share_first_file_updated_time)
WHERE id = :id AND check_valid <= 2
SQL;

const UPDATE_QUARK_FAILED_LINK = <<<'SQL'
UPDATE quark_share
SET check_valid = 0,
    check_status = :check_status,
    check_code = :check_code,
    check_message = :check_message,
    check_time = :check_time
WHERE id = :id AND check_valid <= 0
SQL;

const UPDATE_QUARK_PASSWORD_LINK = <<<'SQL'
UPDATE quark_share
SET check_valid = 3,
    check_status = :check_status,
    check_code = :check_code,
    check_message = :check_message,
    check_time = :check_time
WHERE id = :id AND check_valid <= 3
SQL;

function quark_share_record_params($record) {
    $shareDesc = $record['share_desc'] ?? null;
    return [
        'share_title' => $record['share_title'] ?? null,
        'share_desc' => $shareDesc === '' ? null : $shareDesc,
        'share_time' => $record['share_time'] ?? null,
        'author' => $record['author'] ?? null,
        'file_entry_count' => $record['file_entry_count'] ?? null,
        'file_count' => $record['file_count'] ?? null,
        'file_size' => $record['file_size'] ?? null,
        'share_url_type' => $record['share_url_type'] ?? null,
        'share_expired_type' => $record['share_expired_type'] ?? null,
        'share_status' => $record['share_status'] ?? null,
        'share_expired_time' => $record['share_expired_time'] ?? null,
        'share_created_time' => $record['share_created_time'] ?? null,
        'share_updated_time' => $record['share_updated_time'] ?? null,
        'share_first_file_updated_time' => $record['share_first_file_updated_time'] ?? null,
    ];
}

const QUARK_STRING_LIMITS = [
    'check_message' => ['type' => 'char', 'length' => 255],
    'share_title' => ['type' => 'char', 'length' => 255],
    'author' => ['type' => 'char', 'length' => 64],
    'share_desc' => ['type' => 'byte', 'length' => 16777215],
];

function quark_params_fit_columns($params, $record_id) {
    foreach (QUARK_STRING_LIMITS as $column => $limit) {
        if (!isset($params[$column]) || !is_string($params[$column])) {
            continue;
        }
        $value = $params[$column];
        $length = $limit['type'] === 'byte' ? strlen($value) : mb_strlen($value, 'UTF-8');
        if ($length > $limit['length']) {
            error_log('quark record ' . $record_id . ' skipped, ' . $column . ' length ' . $length);
            return false;
        }
    }
    return true;
}

function save_quark_records($db, $valid_records, $invalid_checks, $failed_checks, $password_checks) {
    $valid_statement = $db->prepare(UPDATE_QUARK_VALID_LINK);
    $invalid_statement = $db->prepare(UPDATE_QUARK_INVALID_LINK);
    $failed_statement = $db->prepare(UPDATE_QUARK_FAILED_LINK);
    $password_statement = $db->prepare(UPDATE_QUARK_PASSWORD_LINK);
    $check_time = (int)(microtime(true) * 1000);
    foreach ($valid_records as $record) {
        $params = array_merge(
            ['id' => $record['id'], 'check_time' => $check_time],
            quark_share_record_params($record),
            $record['check']
        );
        if (!quark_params_fit_columns($params, $record['id'])) {
            continue;
        }
        $valid_statement->execute($params);
    }
    foreach ($invalid_checks as $id => $result) {
        $record = $result['record'] ?? [];
        $params = array_merge(['id' => $id, 'check_time' => $check_time], quark_share_record_params($record), $result['check']);
        if (!quark_params_fit_columns($params, $id)) {
            continue;
        }
        $invalid_statement->execute($params);
    }
    foreach ($failed_checks as $id => $check) {
        $params = array_merge(['id' => $id, 'check_time' => $check_time], $check);
        if (!quark_params_fit_columns($params, $id)) {
            continue;
        }
        $failed_statement->execute($params);
    }
    foreach ($password_checks as $id => $check) {
        $params = array_merge(['id' => $id, 'check_time' => $check_time], $check);
        if (!quark_params_fit_columns($params, $id)) {
            continue;
        }
        $password_statement->execute($params);
    }
}

function format_date_time($value, $keep_raw_time = false) {
    if ($keep_raw_time) {
        return $value === null ? null : (int)$value;
    }
    if ($value === null || (int)$value === 0) {
        return null;
    }
    return date('Y-m-d H:i:s', (int)floor((int)$value / 1000));
}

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

function output_quark_row($row, $keep_raw_time = false) {
    return [
        'id' => (int)$row['id'],
        'share_url' => $row['share_url'],
        'check_valid' => (int)$row['check_valid'],
        'check_status' => $row['check_status'] === null ? null : (int)$row['check_status'],
        'check_code' => $row['check_code'] === null ? null : (int)$row['check_code'],
        'check_message' => $row['check_message'],
        'check_time' => format_date_time($row['check_time'], $keep_raw_time),
        'share_title' => $row['share_title'],
        'share_desc' => $row['share_desc'],
        'share_time' => format_date_time($row['share_time'], $keep_raw_time),
        'author' => $row['author'],
        'file_entry_count' => $row['file_entry_count'] === null ? null : (int)$row['file_entry_count'],
        'file_count' => $row['file_count'] === null ? null : (int)$row['file_count'],
        'file_size' => $row['file_size'] === null ? null : (int)$row['file_size'],
        'share_url_type' => $row['share_url_type'] === null ? null : (int)$row['share_url_type'],
        'share_expired_type' => $row['share_expired_type'] === null ? null : (int)$row['share_expired_type'],
        'share_status' => $row['share_status'] === null ? null : (int)$row['share_status'],
        'share_expired_time' => format_date_time($row['share_expired_time'], $keep_raw_time),
        'share_created_time' => format_date_time($row['share_created_time'], $keep_raw_time),
        'share_updated_time' => format_date_time($row['share_updated_time'], $keep_raw_time),
        'share_first_file_updated_time' => format_date_time($row['share_first_file_updated_time'], $keep_raw_time),
        'created_time' => $row['created_time'],
        'updated_time' => $row['updated_time'],
    ];
}

function query_quark_share_rows($db) {
    return $db->query('SELECT * FROM quark_share ORDER BY id ASC');
}

function write_gzip_by_7zip($binary, $path, $writer) {
    $archivePath = $path . '.gz';
    @unlink($archivePath);
    $command = escapeshellarg($binary) . ' a -tgzip -mx=9 -mmt=on -mtc=off -mtm=off -mta=off -bso0 -bsp0 -y ' . escapeshellarg($archivePath) . ' -si';
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $pipes = [];
    $process = proc_open($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        return false;
    }
    try {
        $writer($pipes[0]);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || !is_file($archivePath) || filesize($archivePath) === 0) {
            @unlink($archivePath);
            return false;
        }
        return @rename($archivePath, $path);
    } catch (Throwable $exception) {
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_terminate($process);
        proc_close($process);
        @unlink($archivePath);
        throw $exception;
    }
}

function write_quark_export_gzip($path, $writer) {
    $binary = trim((string)@shell_exec('command -v 7z 2>/dev/null'));
    if ($binary !== '' && write_gzip_by_7zip($binary, $path, $writer)) {
        return;
    }
    $handle = gzopen($path, 'wb9');
    if ($handle === false) {
        @unlink($path);
        throw new RuntimeException('gzip unavailable');
    }
    try {
        $writer($handle);
    } catch (Throwable $exception) {
        gzclose($handle);
        @unlink($path);
        throw $exception;
    }
    gzclose($handle);
}

function write_quark_json_data($handle, $db) {
    $statement = query_quark_share_rows($db);
    $count = 0;
    while ($row = $statement->fetch()) {
        $json = json_encode(output_quark_row($row), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        fwrite($handle, ($count === 0 ? "[\n" : ",\n") . '    ' . str_replace("\n", "\n    ", $json));
        $count++;
    }
    fwrite($handle, $count === 0 ? "[]\n" : "\n]\n");
}

function write_quark_min_json_data($handle, $db) {
    $statement = $db->query('SELECT * FROM quark_share WHERE check_valid = 1 ORDER BY id ASC');
    fwrite($handle, '[');
    $count = 0;
    while ($row = $statement->fetch()) {
        $item = output_quark_row($row);
        $values = [
            $item['share_title'] ?? '',
            $item['share_desc'] ?? '',
            $item['share_url'] ?? '',
            $item['share_time'] ?? '',
            $item['file_count'] ?? '',
            $item['file_size'] ?? '',
        ];
        $json = json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        fwrite($handle, ($count === 0 ? '' : ',') . substr($json, 1, -1));
        $count++;
    }
    fwrite($handle, "]\n");
}

function write_quark_csv_data($handle, $db) {
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, QUARK_EXPORT_COLUMNS);
    $statement = query_quark_share_rows($db);
    while ($row = $statement->fetch()) {
        $item = output_quark_row($row);
        $values = [];
        foreach (QUARK_EXPORT_COLUMNS as $column) {
            $values[] = $item[$column] === null ? '' : (string)$item[$column];
        }
        fputcsv($handle, $values);
    }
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
        throw new RuntimeException('sql quote failed');
    }
    return $quoted;
}

function build_quark_sql_head($db) {
    $statement = $db->query('SHOW CREATE TABLE quark_share');
    $definition = $statement->fetch(PDO::FETCH_NUM);
    $statement->closeCursor();
    if (!is_array($definition) || !isset($definition[1]) || !is_string($definition[1])) {
        throw new RuntimeException('table schema invalid');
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

function write_quark_sql_data($handle, $db) {
    fwrite($handle, build_quark_sql_head($db));
    $columns = [];
    foreach (QUARK_EXPORT_COLUMNS as $column) {
        $columns[] = '`' . $column . '`';
    }
    $column_list = implode(', ', $columns);
    $statement = query_quark_share_rows($db);
    while ($row = $statement->fetch()) {
        $item = output_quark_row($row, true);
        $values = [];
        foreach (QUARK_EXPORT_COLUMNS as $column) {
            $values[] = sql_literal($db, $item[$column]);
        }
        fwrite($handle, 'INSERT IGNORE INTO `quark_share` (' . $column_list . ') VALUES (' . implode(', ', $values) . ');' . "\n");
    }
}

function quark_export_files($format) {
    $suffix = str_replace('-', '.', $format);
    $files = glob(QUARK_DATA_DIR . '/data-' . str_repeat('?', 14) . '.' . $suffix . '.gz');
    return $files === false ? [] : $files;
}

function find_latest_quark_export($format) {
    $files = quark_export_files($format);
    if (count($files) === 0) {
        return null;
    }
    rsort($files, SORT_STRING);
    return $files[0];
}

function publish_quark_exports($db) {
    if (!is_dir(QUARK_DATA_DIR) && !mkdir(QUARK_DATA_DIR, 0755, true)) {
        throw new RuntimeException('export dir unavailable');
    }
    $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $timestamp = date('YmdHis');
    $writers = [
        'json' => function ($handle) use ($db) { write_quark_json_data($handle, $db); },
        'min-json' => function ($handle) use ($db) { write_quark_min_json_data($handle, $db); },
        'csv' => function ($handle) use ($db) { write_quark_csv_data($handle, $db); },
        'sql' => function ($handle) use ($db) { write_quark_sql_data($handle, $db); },
    ];
    foreach ($writers as $format => $writer) {
        $suffix = str_replace('-', '.', $format);
        $tempPath = tempnam('/var/tmp', 'quark_export_');
        if ($tempPath === false || strpos($tempPath, '/var/tmp/') !== 0) {
            throw new RuntimeException('temp file unavailable');
        }
        write_quark_export_gzip($tempPath, $writer);
        $stagingPath = QUARK_DATA_DIR . '/data-' . $timestamp . '.' . $suffix . '.gz.tmp';
        if (!@rename($tempPath, $stagingPath)) {
            if (!@copy($tempPath, $stagingPath)) {
                @unlink($tempPath);
                @unlink($stagingPath);
                throw new RuntimeException('export publish failed');
            }
            @unlink($tempPath);
        }
        $targetPath = QUARK_DATA_DIR . '/data-' . $timestamp . '.' . $suffix . '.gz';
        if (!rename($stagingPath, $targetPath)) {
            @unlink($stagingPath);
            throw new RuntimeException('export publish failed');
        }
    }
    foreach (array_keys($writers) as $format) {
        $files = quark_export_files($format);
        rsort($files, SORT_STRING);
        foreach (array_slice($files, QUARK_EXPORT_KEEP_COUNT) as $path) {
            @unlink($path);
        }
    }
}

function read_quark_urls() {
    $input = file_get_contents('php://input');
    if ($input === false) {
        return [];
    }
    preg_match_all('~https://pan\.quark\.cn/s/[A-Za-z0-9]{12}~', str_replace('\\/', '/', $input), $matches);
    return array_values(array_unique($matches[0]));
}

function build_quark_api_options($body = null) {
    static $share = false;
    if ($share === false) {
        $share = null;
        if (function_exists('curl_share_init')) {
            $share_handle = curl_share_init();
            if ($share_handle !== false) {
                curl_share_setopt($share_handle, CURLSHOPT_SHARE, CURL_LOCK_DATA_DNS);
                curl_share_setopt($share_handle, CURLSHOPT_SHARE, CURL_LOCK_DATA_SSL_SESSION);
                if (defined('CURL_LOCK_DATA_CONNECT')) {
                    curl_share_setopt($share_handle, CURLSHOPT_SHARE, CURL_LOCK_DATA_CONNECT);
                }
                $share = $share_handle;
            }
        }
    }
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/132.0.0.0 Safari/537.36',
        'Referer: https://pan.quark.cn/',
    ];
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_ENCODING => 'gzip',
        CURLOPT_PIPEWAIT => true,
    ];
    if ($share !== null) {
        $options[CURLOPT_SHARE] = $share;
    }
    if ($body !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $body;
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
    }
    return $options;
}

function request_quark_api($url, $body = null) {
    if (!function_exists('curl_init')) {
        return null;
    }
    $curl = curl_init($url);
    if ($curl === false) {
        return null;
    }
    curl_setopt_array($curl, build_quark_api_options($body));
    $response = curl_exec($curl);
    $statusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($response === false) {
        return null;
    }
    return ['status' => $statusCode, 'body' => $response];
}

# 同一请求内复用同一个 multi handle，保留连接与 HTTP/2 多路复用
function build_quark_api_multi() {
    static $multi = null;
    if ($multi === null) {
        $multi = curl_multi_init();
        curl_multi_setopt($multi, CURLMOPT_MAXCONNECTS, QUARK_API_CONCURRENCY * 2);
        if (defined('CURLPIPE_MULTIPLEX')) {
            curl_multi_setopt($multi, CURLMOPT_PIPELINING, CURLPIPE_MULTIPLEX);
        }
    }
    return $multi;
}

function request_quark_api_multi($requests) {
    $responses = [];
    if (count($requests) === 0) {
        return $responses;
    }
    if (!function_exists('curl_multi_init')) {
        foreach ($requests as $index => $request) {
            $responses[$index] = request_quark_api($request['url'], isset($request['body']) ? $request['body'] : null);
        }
        return $responses;
    }
    $multi = build_quark_api_multi();
    $indexes = array_keys($requests);
    $total = count($indexes);
    $position = 0;
    $active = [];
    while ($position < $total || count($active) > 0) {
        while (count($active) < QUARK_API_CONCURRENCY && $position < $total) {
            $index = $indexes[$position];
            $position++;
            $curl = curl_init($requests[$index]['url']);
            if ($curl === false) {
                $responses[$index] = null;
                continue;
            }
            curl_setopt_array($curl, build_quark_api_options(isset($requests[$index]['body']) ? $requests[$index]['body'] : null));
            curl_multi_add_handle($multi, $curl);
            $active[is_object($curl) ? spl_object_id($curl) : (int)$curl] = ['index' => $index, 'curl' => $curl];
        }
        do {
            $status = curl_multi_exec($multi, $running);
        } while ($status === CURLM_CALL_MULTI_PERFORM);
        while (($message = curl_multi_info_read($multi)) !== false) {
            if ($message['msg'] !== CURLMSG_DONE) {
                continue;
            }
            $curl = $message['handle'];
            $handle_id = is_object($curl) ? spl_object_id($curl) : (int)$curl;
            if (!isset($active[$handle_id])) {
                continue;
            }
            $index = $active[$handle_id]['index'];
            unset($active[$handle_id]);
            $body = curl_multi_getcontent($curl);
            $status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $responses[$index] = (curl_errno($curl) === 0 && is_string($body)) ? ['status' => $status_code, 'body' => $body] : null;
            curl_multi_remove_handle($multi, $curl);
            curl_close($curl);
        }
        if ($status !== CURLM_OK) {
            break;
        }
        if (count($active) > 0 && (count($active) >= QUARK_API_CONCURRENCY || $position >= $total)) {
            if (curl_multi_select($multi, 1.0) === -1) {
                usleep(1000);
            }
        }
    }
    foreach ($active as $entry) {
        curl_multi_remove_handle($multi, $entry['curl']);
        curl_close($entry['curl']);
        $responses[$entry['index']] = null;
    }
    foreach ($requests as $index => $request) {
        if (!array_key_exists($index, $responses)) {
            $responses[$index] = null;
        }
    }
    return $responses;
}

function build_quark_detail_url($shareId, $shareToken, $parentId, $page) {
    return QUARK_API . '/detail?' . http_build_query([
        'pr' => 'ucd',
        'fr' => 'pc',
        'pwd_id' => $shareId,
        'stoken' => $shareToken,
        'pdir_fid' => (string)$parentId,
        'force' => 0,
        '_page' => $page,
        '_size' => 100,
        '_fetch_banner' => 1,
        '_fetch_share' => 1,
    ]);
}

function quark_check_info($response) {
    if ($response === null) {
        return ['check_status' => null, 'check_code' => null, 'check_message' => null];
    }
    $body = json_decode($response['body'], true);
    if (!is_array($body)) {
        $body = [];
    }
    return [
        'check_status' => isset($body['status']) ? (int)$body['status'] : null,
        'check_code' => isset($body['code']) ? (int)$body['code'] : null,
        'check_message' => isset($body['message']) && is_string($body['message']) ? $body['message'] : null,
    ];
}

function quark_token_needs_password($response) {
    if ($response === null) {
        return false;
    }
    $body = json_decode($response['body'], true);
    return is_array($body) && isset($body['code']) && (int)$body['code'] === 41008;
}

function build_quark_share_record($url, $token, $share, $descNames = []) {
    $firstFileUpdatedTime = isset($share['first_file']) && is_array($share['first_file']) && isset($share['first_file']['updated_at']) ? (int)$share['first_file']['updated_at'] : null;
    $fileTime = $firstFileUpdatedTime !== null && $firstFileUpdatedTime > 0 ? $firstFileUpdatedTime : 0;
    if ($fileTime <= 0) {
        $fileTime = isset($share['created_at']) ? (int)$share['created_at'] : 0;
    }
    $sortedNames = array_keys($descNames);
    sort($sortedNames, SORT_STRING);
    return [
        'share_url' => $url,
        'share_title' => isset($share['title']) && is_string($share['title']) ? $share['title'] : null,
        'share_desc' => implode("\r\n", $sortedNames),
        'share_time' => $fileTime > 0 ? $fileTime : null,
        'author' => isset($token['data']['author']['nick_name']) && is_string($token['data']['author']['nick_name']) ? $token['data']['author']['nick_name'] : null,
        'file_entry_count' => isset($share['all_file_num']) ? (int)$share['all_file_num'] : null,
        'file_count' => isset($share['file_only_num']) ? (int)$share['file_only_num'] : null,
        'file_size' => isset($share['size']) ? (int)$share['size'] : null,
        'share_url_type' => isset($token['data']['url_type']) ? (int)$token['data']['url_type'] : null,
        'share_expired_type' => isset($token['data']['expired_type']) ? (int)$token['data']['expired_type'] : null,
        'share_status' => isset($share['status']) ? (int)$share['status'] : null,
        'share_expired_time' => isset($share['expired_at']) ? (int)$share['expired_at'] : null,
        'share_created_time' => isset($share['created_at']) ? (int)$share['created_at'] : null,
        'share_updated_time' => isset($share['updated_at']) ? (int)$share['updated_at'] : null,
        'share_first_file_updated_time' => $firstFileUpdatedTime,
    ];
}

function validate_quark_urls($urls) {
    $results = [];
    $shareIds = [];
    foreach ($urls as $index => $url) {
        if (!preg_match(QUARK_SHARE_URL_PATTERN, $url, $matches)) {
            $results[$index] = ['state' => 'invalid', 'check' => quark_check_info(null)];
            continue;
        }
        $shareIds[$index] = $matches[1];
    }

    $requests = [];
    foreach ($shareIds as $index => $shareId) {
        $requests[$index] = [
            'url' => QUARK_API . '/token?pr=ucd&fr=pc',
            'body' => json_encode(['pwd_id' => $shareId, 'passcode' => '']),
        ];
    }
    $tokens = [];
    $shareTokens = [];
    foreach (request_quark_api_multi($requests) as $index => $response) {
        if (quark_token_needs_password($response)) {
            $results[$index] = ['state' => 'password', 'check' => quark_check_info($response)];
            continue;
        }
        if ($response !== null && ($response['status'] === 404 || $response['status'] === 403)) {
            $results[$index] = ['state' => 'invalid', 'check' => quark_check_info($response)];
            continue;
        }
        if ($response === null || $response['status'] >= 400) {
            $results[$index] = ['state' => 'skip', 'check' => quark_check_info($response)];
            continue;
        }
        $token = json_decode($response['body'], true);
        if (!is_array($token) || !isset($token['code']) || (int)$token['code'] !== 0 || !isset($token['data']['stoken'])) {
            $results[$index] = ['state' => 'skip', 'check' => quark_check_info($response)];
            continue;
        }
        $tokens[$index] = $token;
        $shareTokens[$index] = (string)$token['data']['stoken'];
    }

    $requests = [];
    foreach ($shareTokens as $index => $shareToken) {
        $requests[$index] = ['url' => build_quark_detail_url($shareIds[$index], $shareToken, '0', 1)];
    }
    $details = [];
    $detailChecks = [];
    $now = (int)(microtime(true) * 1000);
    foreach (request_quark_api_multi($requests) as $index => $response) {
        $detailChecks[$index] = quark_check_info($response);
        if ($response === null || $response['status'] >= 400) {
            $results[$index] = ['state' => 'skip', 'check' => $detailChecks[$index]];
            continue;
        }
        $detail = json_decode($response['body'], true);
        if (!is_array($detail) || !isset($detail['code']) || (int)$detail['code'] !== 0 || !isset($detail['data']['share']) || !is_array($detail['data']['share'])) {
            $results[$index] = ['state' => 'skip', 'check' => $detailChecks[$index]];
            continue;
        }
        $share = $detail['data']['share'];
        if (!isset($share['status'], $share['expired_at'])) {
            $results[$index] = ['state' => 'skip', 'check' => $detailChecks[$index]];
            continue;
        }
        $expiredTime = (int)$share['expired_at'];
        if (($expiredTime > 0 && $expiredTime < $now) || (int)$share['status'] !== 1) {
            $results[$index] = [
                'state' => 'invalid',
                'check' => $detailChecks[$index],
                'record' => build_quark_share_record($urls[$index], $tokens[$index], $share),
            ];
            continue;
        }
        $details[$index] = $detail;
    }

    $descNames = [];
    $pageRequests = [];
    foreach ($details as $index => $detail) {
        $rootList = isset($detail['data']['list']) && is_array($detail['data']['list']) ? $detail['data']['list'] : [];
        foreach ($rootList as $rootPosition => $root) {
            if (!is_array($root) || empty($root['dir']) || !isset($root['fid'])) {
                continue;
            }
            $pageRequests[$index . '_' . $rootPosition] = [
                'index' => $index,
                'parentId' => (string)$root['fid'],
                'page' => 1,
            ];
        }
    }
    while (count($pageRequests) > 0) {
        $requests = [];
        foreach ($pageRequests as $key => $pageRequest) {
            $requests[$key] = ['url' => build_quark_detail_url($shareIds[$pageRequest['index']], $shareTokens[$pageRequest['index']], $pageRequest['parentId'], $pageRequest['page'])];
        }
        $nextPageRequests = [];
        foreach (request_quark_api_multi($requests) as $key => $response) {
            $pageRequest = $pageRequests[$key];
            if ($response === null || $response['status'] >= 400) {
                continue;
            }
            $data = json_decode($response['body'], true);
            if (!is_array($data) || !isset($data['code']) || (int)$data['code'] !== 0 || !isset($data['data']['list']) || !is_array($data['data']['list'])) {
                continue;
            }
            foreach ($data['data']['list'] as $item) {
                if (!is_array($item) || empty($item['dir'])) {
                    continue;
                }
                $name = isset($item['file_name']) && is_string($item['file_name']) ? trim($item['file_name']) : '';
                if ($name !== '') {
                    $descNames[$pageRequest['index']][$name] = true;
                }
            }
            $total = isset($data['metadata']['_total']) ? (int)$data['metadata']['_total'] : 0;
            if (count($data['data']['list']) > 0 && $pageRequest['page'] * 100 < $total) {
                $nextPageRequests[$key] = [
                    'index' => $pageRequest['index'],
                    'parentId' => $pageRequest['parentId'],
                    'page' => $pageRequest['page'] + 1,
                ];
            }
        }
        $pageRequests = $nextPageRequests;
    }

    foreach ($details as $index => $detail) {
        $descNamesForIndex = isset($descNames[$index]) ? $descNames[$index] : [];
        $results[$index] = [
            'state' => 'valid',
            'check' => $detailChecks[$index],
            'record' => build_quark_share_record($urls[$index], $tokens[$index], $detail['data']['share'], $descNamesForIndex),
        ];
    }
    return $results;
}
