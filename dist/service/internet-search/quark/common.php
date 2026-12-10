<?php

# 需要配置文件：
# /var/www/config/local.json
# 配置文件格式：
# { "MySQL": { "host", "port", "tls", "username", "password" } }

const LOCAL_CONFIG_FILE = '/var/www/config/local.json';
const QUARK_DB_NAME = 'moonlord_cc';
const QUARK_API = 'https://drive-h.quark.cn/1/clouddrive/share/sharepage';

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
        output_error(500, 'database config unavailable');
    }
    $config = json_decode($content, true);
    if (!is_array($config) || !isset($config['MySQL']) || !is_array($config['MySQL'])) {
        output_error(500, 'database config invalid');
    }
    $database = $config['MySQL'];
    foreach (['host', 'port', 'username', 'password'] as $field) {
        if (!isset($database[$field]) || !is_string($database[$field]) || $database[$field] === '') {
            output_error(500, 'database config invalid');
        }
    }
    return $database;
}

function open_quark_db() {
    if (!extension_loaded('pdo_mysql')) {
        output_error(500, 'pdo_mysql extension unavailable');
    }
    $config = read_database_config();
    $dsn = 'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (isset($config['tls']) && $config['tls'] === true) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }
    try {
        $db = new PDO($dsn, $config['username'], $config['password'], $options);
        $db->exec('CREATE DATABASE IF NOT EXISTS `' . QUARK_DB_NAME . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $db->exec('USE `' . QUARK_DB_NAME . '`');
    } catch (Throwable $exception) {
        output_error(500, 'database unavailable');
    }
    return $db;
}

const CREATE_QUARK_SHARE_TABLE = <<<'SQL'
CREATE TABLE IF NOT EXISTS quark_share (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
    share_url VARCHAR(64) NOT NULL COMMENT '分享链接',
    check_valid BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '链接有效性: 0 未验证, 1 有效, 2 失效',
    check_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '链接有效性最新一次检查时间, 毫秒时间戳',
    share_title VARCHAR(255) NULL DEFAULT NULL COMMENT '分享标题: 取 detail 接口 data.share.title 字段',
    share_desc TEXT NULL COMMENT '分享描述: 取 detail 接口 data.list 中顶层文件夹的下一层子文件夹的 file_name 字段, 去重排序后, 用换行符拼接',
    share_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享时间, 毫秒时间戳: 取 detail 接口 data.share.first_file.updated_at 字段, 值为 0 时取 data.share.created_at 字段',
    author VARCHAR(64) NULL DEFAULT NULL COMMENT '分享用户昵称: 取 token 接口 data.author.nick_name 字段',
    file_entry_count BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '文件条目数, 含文件夹: 取 detail 接口 data.share.all_file_num 字段',
    file_count BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '文件数量, 不含文件夹: 取 detail 接口 data.share.file_only_num 字段',
    file_size BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '文件总大小, 单位字节: 取 detail 接口 data.share.size 字段',
    share_status BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享状态, 1 正常, 3 失效: 取 detail 接口 data.share.status 字段',
    share_expired_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享到期时间, 毫秒时间戳: 取 detail 接口 data.share.expired_at 字段',
    share_created_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享创建时间, 毫秒时间戳: 取 detail 接口 data.share.created_at 字段',
    share_updated_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '分享更新时间, 毫秒时间戳: 取 detail 接口 data.share.updated_at 字段',
    share_first_file_updated_time BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '首个文件或文件夹的更新时间, 毫秒时间戳: 取 detail 接口 data.share.first_file.updated_at 字段',
    created_time DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '记录创建时间',
    updated_time DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6) COMMENT '记录更新时间',
    PRIMARY KEY (id),
    UNIQUE KEY uk_quark_share_url (share_url),
    KEY idx_quark_share_author (author),
    KEY idx_quark_share_order (share_time DESC, share_url ASC),
    KEY idx_quark_share_valid_time (check_valid, share_time DESC, share_url ASC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='夸克分享链接表';
SQL;

function prepare_quark_share_table($db) {
    $statement = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'quark_share'");
    $statement->execute();
    if ((int)$statement->fetchColumn() > 0) {
        return false;
    }
    $db->exec(CREATE_QUARK_SHARE_TABLE);
    return true;
}

const INSERT_QUARK_VALID_LINK = <<<'SQL'
INSERT INTO quark_share (share_url, check_valid, check_time, share_title, share_desc, share_time, author, file_entry_count, file_count, file_size, share_status, share_expired_time, share_created_time, share_updated_time, share_first_file_updated_time)
VALUES (:share_url, :check_valid, :check_time, :share_title, :share_desc, :share_time, :author, :file_entry_count, :file_count, :file_size, :share_status, :share_expired_time, :share_created_time, :share_updated_time, :share_first_file_updated_time)
ON DUPLICATE KEY UPDATE
    check_valid = VALUES(check_valid),
    check_time = VALUES(check_time),
    share_title = VALUES(share_title),
    share_desc = VALUES(share_desc),
    share_time = VALUES(share_time),
    author = VALUES(author),
    file_entry_count = VALUES(file_entry_count),
    file_count = VALUES(file_count),
    file_size = VALUES(file_size),
    share_status = VALUES(share_status),
    share_expired_time = VALUES(share_expired_time),
    share_created_time = VALUES(share_created_time),
    share_updated_time = VALUES(share_updated_time),
    share_first_file_updated_time = VALUES(share_first_file_updated_time)
SQL;

const INSERT_QUARK_INVALID_LINK = <<<'SQL'
INSERT INTO quark_share (share_url, check_valid, check_time, share_title, share_desc, share_time, author, file_entry_count, file_count, file_size, share_status, share_expired_time, share_created_time, share_updated_time, share_first_file_updated_time)
VALUES (:share_url, 2, :check_time, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL)
ON DUPLICATE KEY UPDATE check_valid = 2, check_time = VALUES(check_time)
SQL;

function save_quark_records($db, $valid_records, $invalid_urls) {
    $valid_statement = $db->prepare(INSERT_QUARK_VALID_LINK);
    $invalid_statement = $db->prepare(INSERT_QUARK_INVALID_LINK);
    $check_time = (int)(microtime(true) * 1000);
    $db->beginTransaction();
    try {
        foreach ($valid_records as $record) {
            $valid_statement->execute([
                'share_url' => $record['share_url'],
                'check_valid' => 1,
                'check_time' => $check_time,
                'share_title' => $record['share_title'],
                'share_desc' => $record['share_desc'] === '' ? null : $record['share_desc'],
                'share_time' => $record['share_time'],
                'author' => $record['author'],
                'file_entry_count' => $record['file_entry_count'],
                'file_count' => $record['file_count'],
                'file_size' => $record['file_size'],
                'share_status' => $record['share_status'],
                'share_expired_time' => $record['share_expired_time'],
                'share_created_time' => $record['share_created_time'],
                'share_updated_time' => $record['share_updated_time'],
                'share_first_file_updated_time' => $record['share_first_file_updated_time'],
            ]);
        }
        foreach ($invalid_urls as $url) {
            $invalid_statement->execute(['share_url' => $url, 'check_time' => $check_time]);
        }
        $db->commit();
    } catch (Throwable $exception) {
        $db->rollBack();
        output_error(500, 'save failed');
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

function output_quark_row($row, $keep_raw_time = false) {
    return [
        'id' => (int)$row['id'],
        'share_url' => $row['share_url'],
        'check_valid' => (int)$row['check_valid'],
        'check_time' => format_date_time($row['check_time'], $keep_raw_time),
        'share_title' => $row['share_title'],
        'share_desc' => $row['share_desc'],
        'share_time' => format_date_time($row['share_time'], $keep_raw_time),
        'author' => $row['author'],
        'file_entry_count' => $row['file_entry_count'] === null ? null : (int)$row['file_entry_count'],
        'file_count' => $row['file_count'] === null ? null : (int)$row['file_count'],
        'file_size' => $row['file_size'] === null ? null : (int)$row['file_size'],
        'share_status' => $row['share_status'] === null ? null : (int)$row['share_status'],
        'share_expired_time' => format_date_time($row['share_expired_time'], $keep_raw_time),
        'share_created_time' => format_date_time($row['share_created_time'], $keep_raw_time),
        'share_updated_time' => format_date_time($row['share_updated_time'], $keep_raw_time),
        'share_first_file_updated_time' => format_date_time($row['share_first_file_updated_time'], $keep_raw_time),
        'created_time' => $row['created_time'],
        'updated_time' => $row['updated_time'],
    ];
}

function read_quark_urls() {
    $input = file_get_contents('php://input');
    if ($input === false) {
        return [];
    }
    preg_match_all('~https://pan\.quark\.cn/s/[A-Za-z0-9]+~', str_replace('\\/', '/', $input), $matches);
    return array_values(array_unique($matches[0]));
}

function request_quark_api($url, $body = null) {
    if (!function_exists('curl_init')) {
        return null;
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
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ];
    if ($body !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $body;
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
    }
    $curl = curl_init($url);
    if ($curl === false) {
        return null;
    }
    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($response === false) {
        return null;
    }
    return ['status' => $status_code, 'body' => $response];
}

function read_quark_desc($pwd_id, $stoken, $root_list) {
    $names = [];
    foreach ($root_list as $root) {
        if (!is_array($root) || empty($root['dir']) || !isset($root['fid'])) {
            continue;
        }
        $page = 1;
        while (true) {
            $url = QUARK_API . '/detail?' . http_build_query([
                'pr' => 'ucd',
                'fr' => 'pc',
                'pwd_id' => $pwd_id,
                'stoken' => $stoken,
                'pdir_fid' => (string)$root['fid'],
                'force' => 0,
                '_page' => $page,
                '_size' => 50,
                '_fetch_banner' => 1,
                '_fetch_share' => 1,
            ]);
            $response = request_quark_api($url);
            if ($response === null || $response['status'] >= 400) {
                break;
            }
            $data = json_decode($response['body'], true);
            if (!is_array($data) || !isset($data['code']) || (int)$data['code'] !== 0 || !isset($data['data']['list']) || !is_array($data['data']['list'])) {
                break;
            }
            foreach ($data['data']['list'] as $item) {
                if (!is_array($item) || empty($item['dir'])) {
                    continue;
                }
                $name = isset($item['file_name']) && is_string($item['file_name']) ? trim($item['file_name']) : '';
                if ($name !== '') {
                    $names[$name] = true;
                }
            }
            $total = isset($data['metadata']['_total']) ? (int)$data['metadata']['_total'] : 0;
            if (count($data['data']['list']) === 0 || $page * 50 >= $total) {
                break;
            }
            $page++;
        }
    }
    $sorted = array_keys($names);
    sort($sorted, SORT_STRING);
    return implode("\r\n", $sorted);
}

function validate_quark_url($url) {
    if (!preg_match('~^https://pan\.quark\.cn/s/([A-Za-z0-9]+)~', $url, $matches)) {
        return ['state' => 'invalid', 'url' => $url];
    }
    $pwd_id = $matches[1];
    $token_response = request_quark_api(QUARK_API . '/token?pr=ucd&fr=pc', json_encode(['pwd_id' => $pwd_id, 'passcode' => '']));
    if ($token_response === null || $token_response['status'] >= 400) {
        return ['state' => 'skip', 'url' => $url];
    }
    $token = json_decode($token_response['body'], true);
    if (!is_array($token) || !isset($token['code']) || (int)$token['code'] !== 0 || !isset($token['data']['stoken'])) {
        return ['state' => 'skip', 'url' => $url];
    }
    $stoken = (string)$token['data']['stoken'];
    $detail_url = QUARK_API . '/detail?' . http_build_query([
        'pr' => 'ucd',
        'fr' => 'pc',
        'pwd_id' => $pwd_id,
        'stoken' => $stoken,
        'pdir_fid' => '0',
        'force' => 0,
        '_page' => 1,
        '_size' => 50,
        '_fetch_banner' => 1,
        '_fetch_share' => 1,
    ]);
    $detail_response = request_quark_api($detail_url);
    if ($detail_response !== null && $detail_response['status'] === 404) {
        return ['state' => 'invalid', 'url' => $url];
    }
    if ($detail_response === null || $detail_response['status'] >= 400) {
        return ['state' => 'skip', 'url' => $url];
    }
    $detail = json_decode($detail_response['body'], true);
    if (!is_array($detail) || !isset($detail['code']) || (int)$detail['code'] !== 0 || !isset($detail['data']['share']) || !is_array($detail['data']['share'])) {
        return ['state' => 'skip', 'url' => $url];
    }
    $share = $detail['data']['share'];
    if (!isset($share['status'], $share['expired_at'])) {
        return ['state' => 'skip', 'url' => $url];
    }
    $expired_at = (int)$share['expired_at'];
    if (($expired_at > 0 && $expired_at < (int)(microtime(true) * 1000)) || (int)$share['status'] !== 1) {
        return ['state' => 'invalid', 'url' => $url];
    }
    $first_file_updated_time = isset($share['first_file']) && is_array($share['first_file']) && isset($share['first_file']['updated_at']) ? (int)$share['first_file']['updated_at'] : null;
    $file_time = $first_file_updated_time !== null && $first_file_updated_time > 0 ? $first_file_updated_time : 0;
    if ($file_time <= 0) {
        $file_time = isset($share['created_at']) ? (int)$share['created_at'] : 0;
    }
    return [
        'state' => 'valid',
        'record' => [
            'share_url' => $url,
            'share_title' => isset($share['title']) && is_string($share['title']) ? $share['title'] : null,
            'share_desc' => read_quark_desc($pwd_id, $stoken, isset($detail['data']['list']) ? $detail['data']['list'] : []),
            'share_time' => $file_time > 0 ? $file_time : null,
            'author' => isset($token['data']['author']['nick_name']) && is_string($token['data']['author']['nick_name']) ? $token['data']['author']['nick_name'] : null,
            'file_entry_count' => isset($share['all_file_num']) ? (int)$share['all_file_num'] : null,
            'file_count' => isset($share['file_only_num']) ? (int)$share['file_only_num'] : null,
            'file_size' => isset($share['size']) ? (int)$share['size'] : null,
            'share_status' => isset($share['status']) ? (int)$share['status'] : null,
            'share_expired_time' => isset($share['expired_at']) ? (int)$share['expired_at'] : null,
            'share_created_time' => isset($share['created_at']) ? (int)$share['created_at'] : null,
            'share_updated_time' => isset($share['updated_at']) ? (int)$share['updated_at'] : null,
            'share_first_file_updated_time' => $first_file_updated_time,
        ],
    ];
}
