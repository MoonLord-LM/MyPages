<?php

require_once __DIR__ . '/common.php';

$startTime = microtime(true);

function read_int_param($name, $default, $min, $max) {
    if (!isset($_GET[$name])) {
        return $default;
    }
    $value = filter_var($_GET[$name], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($value === false) {
        output_error(400, 'invalid parameter');
    }
    return $value;
}

function build_search_condition($query, $valid) {
    $conditions = [];
    $params = [];
    if ($valid !== null) {
        $conditions[] = 'check_valid = :check_valid';
        $params['check_valid'] = $valid;
    }
    $escape = " ESCAPE '!'";
    $terms = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);
    foreach ($terms as $index => $term) {
        $value = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
        $clause = '(share_title LIKE :term_' . $index . '_title' . $escape . ' OR share_desc LIKE :term_' . $index . '_desc' . $escape
            . ' OR author LIKE :term_' . $index . '_author' . $escape . ' OR share_url LIKE :term_' . $index . '_url' . $escape . ')';
        $conditions[] = $clause;
        $params['term_' . $index . '_title'] = $value;
        $params['term_' . $index . '_desc'] = $value;
        $params['term_' . $index . '_author'] = $value;
        $params['term_' . $index . '_url'] = $value;
    }
    if (count($conditions) === 0) {
        $conditions[] = '1 = 1';
    }
    return [implode(' AND ', $conditions), $params];
}

function search_quark_links($db, $query, $valid, $limit, $offset, $startTime) {
    list($condition, $params) = build_search_condition($query, $valid);
    $count_statement = $db->prepare('SELECT COUNT(*) FROM quark_share WHERE ' . $condition);
    foreach ($params as $name => $value) {
        $count_statement->bindValue(':' . $name, $value, $name === 'check_valid' ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $count_statement->execute();
    $total = (int)$count_statement->fetchColumn();

    $statement = $db->prepare('SELECT * FROM quark_share WHERE ' . $condition . ' ORDER BY share_time DESC, share_url ASC LIMIT :limit OFFSET :offset');
    foreach ($params as $name => $value) {
        $statement->bindValue(':' . $name, $value, $name === 'check_valid' ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();
    $items = [];
    foreach ($statement->fetchAll() as $row) {
        $items[] = output_quark_row($row);
    }
    $costTimeMs = (int)round((microtime(true) - $startTime) * 1000);
    output_json(200, ['query' => $query, 'total' => $total, 'limit' => $limit, 'offset' => $offset, 'cost_time_ms' => $costTimeMs, 'items' => $items]);
}

allow_request_method(['GET']);

$query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if (mb_strlen($query) > 100) {
    output_error(400, 'invalid parameter');
}
$valid = null;
if (isset($_GET['valid'])) {
    if ($_GET['valid'] === '0') {
        $valid = 0;
    }
    elseif ($_GET['valid'] === '1' || $_GET['valid'] === 'true') {
        $valid = 1;
    }
    elseif ($_GET['valid'] === '2' || $_GET['valid'] === 'false') {
        $valid = 2;
    }
    else {
        output_error(400, 'invalid parameter');
    }
}
$limit = read_int_param('limit', 100, 1, 1000);
$offset = read_int_param('offset', 0, 0, PHP_INT_MAX);
search_quark_links(open_quark_db(), $query, $valid, $limit, $offset, $startTime);
