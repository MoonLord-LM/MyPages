<?php

# 基于文件的缓存工具
# 单文件 JSON 数组存储，flock 保证读改写原子性，每次读写触发到期清理
# 记录结构: [ { "id": 记录标识，"expires_at": 失效时间戳，"data": 业务数据 } ]

// 写入一条记录，ttl 秒后到期删除; 写入失败返回 null
function file_cache_set($file, $id, $data, $ttl) {
    if (!is_string($id) || $id === '' || !is_int($ttl) || $ttl <= 0) {
        return false;
    }
    $parent = dirname($file);
    if (!is_dir($parent) && !@mkdir($parent, 0700, true)) {
        return false;
    }
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return false;
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return false;
    }
    $stored = json_decode((string)stream_get_contents($handle), true);
    $records = [];
    if (is_array($stored)) {
        $now = time();
        foreach ($stored as $entry) {
            if (!is_array($entry) || !isset($entry['id'], $entry['expires_at']) || !array_key_exists('data', $entry) || (int)$entry['expires_at'] <= $now) {
                continue;
            }
            if ((string)$entry['id'] === $id) {
                continue;
            }
            $records[] = $entry;
        }
    }
    $records[] = ['id' => $id, 'expires_at' => time() + $ttl, 'data' => $data];
    $json = json_encode($records, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false || !ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $json) === false || !fflush($handle)) {
        fclose($handle);
        return false;
    }
    fclose($handle);
    return true;
}

// 删除一条记录; 返回是否执行成功
function file_cache_delete($file, $id) {
    $parent = dirname($file);
    if (!is_dir($parent) && !@mkdir($parent, 0700, true)) {
        return false;
    }
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return false;
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return false;
    }
    $stored = json_decode((string)stream_get_contents($handle), true);
    $records = [];
    if (is_array($stored)) {
        $now = time();
        foreach ($stored as $entry) {
            if (!is_array($entry) || !isset($entry['id'], $entry['expires_at']) || !array_key_exists('data', $entry) || (int)$entry['expires_at'] <= $now) {
                continue;
            }
            if ((string)$entry['id'] === $id) {
                continue;
            }
            $records[] = $entry;
        }
    }
    $json = json_encode($records, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false || !ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $json) === false || !fflush($handle)) {
        fclose($handle);
        return false;
    }
    fclose($handle);
    return true;
}

// 读取一条记录，返回业务数据; 读取失败、不存在或已到期返回 null
function file_cache_get($file, $id) {
    $records = file_cache_list_all($file);
    if ($records === null) {
        return null;
    }
    foreach ($records as $record) {
        if ((string)$record['id'] === $id) {
            return $record['data'];
        }
    }
    return null;
}

// 读取全部记录，返回记录数组; 读取失败返回 null
function file_cache_list_all($file) {
    $parent = dirname($file);
    if (!is_dir($parent) && !@mkdir($parent, 0700, true)) {
        return null;
    }
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return null;
    }
    if (!flock($handle, LOCK_SH)) {
        fclose($handle);
        return null;
    }
    $stored = json_decode((string)stream_get_contents($handle), true);
    $records = [];
    if (is_array($stored)) {
        $now = time();
        foreach ($stored as $entry) {
            if (!is_array($entry) || !isset($entry['id'], $entry['expires_at']) || !array_key_exists('data', $entry) || (int)$entry['expires_at'] <= $now) {
                continue;
            }
            $records[] = $entry;
        }
    }
    fclose($handle);
    return $records;
}
