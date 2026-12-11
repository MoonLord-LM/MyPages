<?php

require_once __DIR__ . '/common.php';

$startTime = microtime(true);

function read_int_param($name, $default, $min, $max) {
    if (!isset($_GET[$name])) {
        return $default;
    }
    $value = filter_var($_GET[$name], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($value === false) {
        output_error(400, 'invalid integer parameter');
    }
    return $value;
}

function build_search_condition($query, $mode) {
    $conditions = ['check_valid = 1'];
    $params = [];
    if ($query !== '') {
        $escape = " ESCAPE '!'";
        $value = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';
        $conditions[] = '(share_title LIKE :term_title' . $escape .
                        ' OR share_desc LIKE :term_desc' . $escape .
                        ' OR share_url LIKE :term_url' . $escape . ')';
        $params['term_title'] = $value;
        $params['term_desc'] = $value;
        $params['term_url'] = $value;

        if ($mode === 'ngram') {
            // 布尔操作符会改变 AGAINST 语义，统一替换为空格后再参与全文召回
            $matchQuery = str_replace(['+', '-', '"', '*', '(', ')', '~', '@', '<', '>'], ' ', $query);
            $matchQuery = trim($matchQuery);
            if ($matchQuery !== '') {
                $conditions[] = 'MATCH(share_title, share_desc, share_url) AGAINST(:term_match IN BOOLEAN MODE)';
                $params['term_match'] = $matchQuery;
            }
        }
    }
    return [implode(' AND ', $conditions), $params];
}

function search_quark_links($db, $query, $mode, $limit, $offset, $startTime) {
    list($condition, $params) = build_search_condition($query, $mode);
    $where = $condition === '' ? '' : ' WHERE ' . $condition;
    $summary_statement = $db->prepare('SELECT COUNT(*) AS row_count, COALESCE(SUM(file_size), 0) AS size_sum FROM quark_share' . $where);
    foreach ($params as $name => $value) {
        $summary_statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
    }
    $summary_statement->execute();
    $summary = $summary_statement->fetch();
    $total = (int)$summary['row_count'];
    $totalSize = (string)$summary['size_sum'];

    $statement = $db->prepare('SELECT * FROM quark_share' . $where . ' ORDER BY share_time DESC, share_url ASC LIMIT :limit OFFSET :offset');
    foreach ($params as $name => $value) {
        $statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
    }
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();
    $items = [];
    foreach ($statement->fetchAll() as $row) {
        $items[] = output_quark_row($row);
    }
    $costTimeMs = (int)round((microtime(true) - $startTime) * 1000);
    output_json(200, ['query' => $query, 'offset' => $offset, 'limit' => $limit, 'total' => $total, 'total_size' => $totalSize, 'cost_time_ms' => $costTimeMs, 'items' => $items]);
}

try {
    allow_request_method(['GET']);

    $query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
    if (mb_strlen($query) > 100) {
        output_error(400, 'invalid q parameter');
    }
    $mode = isset($_GET['match_mode']) && is_string($_GET['match_mode']) ? $_GET['match_mode'] : 'ngram';
    if ($mode !== 'like' && $mode !== 'ngram') {
        output_error(400, 'invalid match_mode parameter');
    }
    $limit = read_int_param('limit', 100, 1, 1000);
    $offset = read_int_param('offset', 0, 0, PHP_INT_MAX);
    search_quark_links(open_quark_db(), $query, $mode, $limit, $offset, $startTime);
} catch (Throwable $exception) {
    error_log('search failed: ' . $exception->getMessage());
    output_error(500, 'search failed');
}
