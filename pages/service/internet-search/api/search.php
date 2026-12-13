<?php

require_once __DIR__ . '/common.php';

// 区分度较低的 Top100 字符
/*
    SET GLOBAL innodb_ft_aux_table = 'moonlord_cc/quark_share';
    SELECT WORD, SUM(occ) AS occurrences, SUM(DOC_COUNT) AS doc_mappings
    FROM (
        SELECT WORD, FIRST_DOC_ID, LAST_DOC_ID, DOC_COUNT, COUNT(*) AS occ
        FROM information_schema.INNODB_FT_INDEX_TABLE
        GROUP BY WORD, FIRST_DOC_ID, LAST_DOC_ID, DOC_COUNT
    ) t
    GROUP BY WORD
    ORDER BY occurrences DESC
    LIMIT 100;
*/
const NGRAM_LOW_DISTINCTION_CHARACTERS = '1026834579集aecdbf我的第了季i王剧一短人生后不天女子小是s家大心成二你张全李婚重神之来穿tw爱年ln她世开宠老上金三p刘ho夫在有当r千下z仙被个动他月归主山星真无妻陈太公姐总门文别m';
// 示例词组：
/*
    人生、真心、天下、女子、全家、成家、心动、当下、总有、之后
    我的、一年、千金、老公、夫人、仙女、归来、大山、重生、相爱
    短剧、大王、成婚、星月、你是、她在、主上、文书、第一季、第二季
*/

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

// 全文索引基于字符清理后的字段, 搜索关键词需要做同样的清理
function clean_quark_search_term($query) {
    $query = str_replace('https://pan.quark.cn/s/', '', $query);
    return preg_replace('/[^a-zA-Z0-9_\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{FF10}-\x{FF19}\x{FF21}-\x{FF3A}\x{FF41}-\x{FF5A}\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{AC00}-\x{D7AF}]/u', '', $query);
}

// MySQL 需要配置 ngram_token_size = 1
function build_search_condition($query, $mode) {
    $conditions = ['check_valid = 1'];
    $params = [];
    if ($query !== '') {
        if ($mode === 'ngram') {
            $matchQuery = clean_quark_search_term($query);
            $conditions[] = 'MATCH(share_title_search, share_desc_search, share_url_search) AGAINST(:term_match IN BOOLEAN MODE)';
            $params['term_match'] = $matchQuery;
            if (mb_strlen($matchQuery, 'UTF-8') === 1) {
                return [implode(' AND ', $conditions), $params];
            }
        }
        $escape = " ESCAPE '!'";
        $value = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';
        $conditions[] = '(share_title LIKE :term_title' . $escape .
                        ' OR share_desc LIKE :term_desc' . $escape .
                        ' OR share_url LIKE :term_url' . $escape . ')';
        $params['term_title'] = $value;
        $params['term_desc'] = $value;
        $params['term_url'] = $value;
    }
    return [implode(' AND ', $conditions), $params];
}

function search_quark_links($db, $query, $mode, $limit, $offset, $startTime) {
    list($condition, $params) = build_search_condition($query, $mode);
    $where = $condition === '' ? '' : ' WHERE ' . $condition;
    $summary_statement = $db->prepare('SELECT /*+ MAX_EXECUTION_TIME(60000) */ COUNT(*) AS row_count, COALESCE(SUM(file_size), 0) AS size_sum FROM quark_share' . $where);
    foreach ($params as $name => $value) {
        $summary_statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
    }
    $summary_statement->execute();
    $summary = $summary_statement->fetch();
    $total = (int)$summary['row_count'];
    $totalSize = (string)$summary['size_sum'];

    $statement = $db->prepare('SELECT /*+ MAX_EXECUTION_TIME(60000) */ * FROM quark_share' . $where . ' ORDER BY share_time DESC, share_url ASC LIMIT :limit OFFSET :offset');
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
    if ($query !== '' && $mode === 'ngram') {
        $matchQuery = clean_quark_search_term($query);
        if ($matchQuery === null || $matchQuery === '' || preg_match('/^[' . NGRAM_LOW_DISTINCTION_CHARACTERS . ']+$/iu', $matchQuery) === 1) {
            output_json(200, ['message' => '输入关键词的区分度太低']);
        }
    }
    $limit = read_int_param('limit', 100, 1, 1000);
    $offset = read_int_param('offset', 0, 0, PHP_INT_MAX);
    search_quark_links(open_quark_db(), $query, $mode, $limit, $offset, $startTime);
} catch (Throwable $exception) {
    error_log('search failed: ' . $exception->getMessage());
    output_error(500, 'search failed');
}
