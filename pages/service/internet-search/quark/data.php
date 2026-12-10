<?php

require_once __DIR__ . '/common.php';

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

function check_quark_batch($db, $rows) {
    $records = [];
    $invalid_urls = [];
    foreach ($rows as $row) {
        $result = validate_quark_url($row['share_url']);
        if ($result['state'] === 'valid') {
            $records[] = $result['record'];
        }
        elseif ($result['state'] === 'invalid') {
            $invalid_urls[] = $row['share_url'];
        }
    }
    save_quark_records($db, $records, $invalid_urls);
}

function run_quark_check_tasks($db) {
    $statement = $db->query('SELECT share_url FROM quark_share WHERE check_valid IN (1, 2) ORDER BY check_time ASC LIMIT 100');
    check_quark_batch($db, $statement->fetchAll());

    $last_id = 0;
    while (true) {
        $statement = $db->prepare('SELECT id, share_url FROM quark_share WHERE check_valid = 0 AND id > :last_id ORDER BY id ASC LIMIT 100');
        $statement->execute(['last_id' => $last_id]);
        $rows = $statement->fetchAll();
        if (count($rows) === 0) {
            break;
        }
        $last_id = (int)$rows[count($rows) - 1]['id'];
        check_quark_batch($db, $rows);
    }
}

allow_request_method(['GET', 'POST']);

try {
    $db = open_quark_db();
    $statement = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'quark_share'");
    $statement->execute();
    $existed = (int)$statement->fetchColumn() > 0;
    if (!$existed) {
        $db->exec(CREATE_QUARK_SHARE_TABLE);
    }
} catch (Throwable $exception) {
    output_error(500, 'table creation failed');
}

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($existed ? 'table exists' : 'table created', JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    ignore_user_abort(true);
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}

set_time_limit(0);
run_quark_check_tasks($db);
