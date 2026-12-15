<?php

require_once __DIR__ . '/common.php';

const ELK_INDEX = 'moonlord_cc_quark_share';

// 区分度较低的 Top 256 字符, 按映射文档数排序
/*
    SET GLOBAL innodb_ft_aux_table = 'moonlord_cc/quark_share';
    SELECT word, SUM(doc_count) AS sum_doc_count, SUM(position_count) AS sum_position_count
    FROM (
        SELECT word, first_doc_id, last_doc_id, doc_count, COUNT(*) AS position_count
        FROM information_schema.innodb_ft_index_table
        GROUP BY word, first_doc_id, last_doc_id, doc_count
    ) t
    GROUP BY word
    ORDER BY sum_doc_count DESC
    LIMIT 256;
*/
const NGRAM_CHAR_DISTINCTION_RATIOS = [
    '集' => 79.59, '0' => 75.60, '1' => 74.71, '6' => 69.30, '2' => 68.78,
    '8' => 68.64, '5' => 67.71, '3' => 67.67, '4' => 67.62, '7' => 67.45,
    '9' => 65.09, 'a' => 58.16, 'c' => 54.41, 'b' => 54.20, 'e' => 54.18,
    'd' => 54.18, 'f' => 54.01, '我' => 24.21, '的' => 13.29, '了' => 11.91,
    '第' => 11.35, '季' => 10.69, 'i' => 9.04, '王' => 8.97, '一' => 8.75,
    '剧' => 8.71, '人' => 8.15, '生' => 8.09, '短' => 8.09, '后' => 7.90,
    '不' => 7.57, '天' => 7.03, '女' => 7.01, '子' => 6.96, '是' => 6.52,
    '小' => 6.43, '大' => 6.14, '家' => 6.12, '心' => 5.96, '成' => 5.95,
    '二' => 5.36, '你' => 5.26, '李' => 5.09, '张' => 5.07, '重' => 5.02,
    '婚' => 4.99, '全' => 4.95, '神' => 4.84, '之' => 4.73, '来' => 4.68,
    '穿' => 4.50, '爱' => 4.39, '宠' => 4.10, '年' => 4.09, '她' => 4.08,
    '开' => 4.08, '老' => 4.07, '世' => 3.99, '上' => 3.97, '金' => 3.83,
    '三' => 3.80, '刘' => 3.77, '夫' => 3.67, '在' => 3.50, '有' => 3.36,
    '当' => 3.31, '下' => 3.26, '千' => 3.26, '被' => 3.23, '个' => 3.11,
    '仙' => 3.05, '他' => 2.99, '动' => 2.98, '归' => 2.96, '妻' => 2.85,
    '无' => 2.83, '主' => 2.83, '总' => 2.82, '月' => 2.81, '真' => 2.80,
    '山' => 2.78, '星' => 2.76, '陈' => 2.72, '公' => 2.68, '门' => 2.61,
    '别' => 2.57, '杨' => 2.56, '到' => 2.54, '回' => 2.50, 's' => 2.50,
    '君' => 2.44, '宝' => 2.44, '风' => 2.43, '情' => 2.42, '文' => 2.42,
    '太' => 2.41, '为' => 2.37, '手' => 2.36, '零' => 2.36, '万' => 2.34,
    '龙' => 2.33, '师' => 2.32, '帝' => 2.29, '姐' => 2.28, 'p' => 2.28,
    '宇' => 2.26, '光' => 2.24, '靠' => 2.23, '花' => 2.23, '美' => 2.19,
    '马' => 2.18, '反' => 2.17, '十' => 2.16, '白' => 2.13, '爷' => 2.10,
    '都' => 2.10, '系' => 2.09, '修' => 2.06, '书' => 2.06, '高' => 2.05,
    '七' => 2.05, '逆' => 2.05, '带' => 2.04, '嫁' => 2.04, '局' => 2.00,
    '身' => 1.97, 't' => 1.95, '明' => 1.95, '长' => 1.92, '好' => 1.92,
    '亲' => 1.89, '时' => 1.89, '代' => 1.87, '统' => 1.87, '越' => 1.87,
    '日' => 1.86, '八' => 1.85, '恋' => 1.85, '林' => 1.85, '前' => 1.85,
    '少' => 1.84, '界' => 1.84, '从' => 1.83, '男' => 1.82, '佳' => 1.82,
    '离' => 1.81, '漫' => 1.81, 'n' => 1.79, '儿' => 1.77, '四' => 1.77,
    '云' => 1.76, '入' => 1.71, '出' => 1.70, '团' => 1.70, '路' => 1.69,
    '错' => 1.67, '妃' => 1.66, '命' => 1.65, '雨' => 1.65, '养' => 1.65,
    '富' => 1.64, '海' => 1.64, '赵' => 1.64, '嘉' => 1.63, 'l' => 1.62,
    '医' => 1.61, 'o' => 1.61, '又' => 1.60, '五' => 1.59, '佬' => 1.59,
    'w' => 1.59, '国' => 1.58, '新' => 1.58, '萌' => 1.57, '头' => 1.57,
    '豪' => 1.54, '和' => 1.54, '黄' => 1.54, '能' => 1.53, '梦' => 1.53,
    '娇' => 1.53, 'h' => 1.52, '皇' => 1.50, '妈' => 1.49, '要' => 1.48,
    '深' => 1.48, '春' => 1.47, '这' => 1.46, '夜' => 1.44, '周' => 1.44,
    '道' => 1.43, '相' => 1.43, '青' => 1.43, '声' => 1.42, '古' => 1.42,
    '思' => 1.42, '中' => 1.41, '妹' => 1.41, '死' => 1.41, '地' => 1.41,
    '九' => 1.41, '只' => 1.40, '孙' => 1.39, '冷' => 1.39, '想' => 1.39,
    '双' => 1.38, '求' => 1.37, '安' => 1.37, '末' => 1.37, '派' => 1.37,
    '岁' => 1.35, '竟' => 1.35, '婆' => 1.35, '雪' => 1.34, '对' => 1.34,
    '裁' => 1.34, '城' => 1.33, '惹' => 1.33, '清' => 1.33, '源' => 1.33,
    'z' => 1.32, '醒' => 1.32, '阳' => 1.32, '娘' => 1.31, '满' => 1.31,
    '学' => 1.30, '袭' => 1.29, '装' => 1.29, '艺' => 1.28, '级' => 1.27,
    '自' => 1.27, '起' => 1.26, '野' => 1.26, '可' => 1.26, '尊' => 1.25,
    '灵' => 1.25, '魔' => 1.25, '间' => 1.24, '朱' => 1.23, '超' => 1.23,
    '江' => 1.23, '绝' => 1.22, 'k' => 1.21, '见' => 1.20, '吴' => 1.19,
    '如' => 1.17, '场' => 1.16, 'r' => 1.16, '落' => 1.16, '始' => 1.15,
    '爹' => 1.15, '里' => 1.15, '说' => 1.15, '破' => 1.15, '听' => 1.15,
    '乐' => 1.14,
];
const NGRAM_MATCH_TERM_LIMIT = 3;
const NGRAM_MATCH_RADIO_LIMIT = 10.0;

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

function request_elk_search($queryBody) {
    if (!function_exists('curl_init')) {
        output_error(500, 'curl unavailable');
    }
    $config = read_elasticsearch_config();
    $scheme = isset($config['tls']) && $config['tls'] === true ? 'https' : 'http';
    $url = $scheme . '://' . $config['host'] . ':' . $config['port'] . '/' . ELK_INDEX . '/_search';
    $curl = curl_init($url);
    if ($curl === false) {
        output_error(500, 'curl init error');
    }
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($queryBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_USERPWD => $config['username'] . ':' . $config['password'],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($curl);
    $statusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($response === false || $statusCode >= 400) {
        error_log('elk search failed: ' . $statusCode);
        output_error(500, 'elk search failed');
    }
    $responseData = json_decode($response, true);
    if (!is_array($responseData)) {
        output_error(500, 'elk search json error');
    }
    return $responseData;
}

function build_elk_search_body($query, $mode, $limit, $offset) {
    $filterClauses = [['term' => ['check_valid' => 1]]];
    if ($query !== '') {
        if ($mode === 'url') {
            $filterClauses[] = ['term' => ['share_url' => $query]];
        } elseif ($mode === 'key') {
            $filterClauses[] = ['term' => ['share_url' => 'https://pan.quark.cn/s/' . $query]];
        } else {
            $gramSize = min(mb_strlen($query, 'UTF-8'), 5);
            $matchClause = ['query' => $query, 'operator' => 'and'];
            $filterClauses[] = [
                'bool' => [
                    'should' => [
                        ['match' => ['share_title.char' . $gramSize => $matchClause]],
                        ['match' => ['share_desc.char' . $gramSize => $matchClause]],
                    ],
                    'minimum_should_match' => 1,
                ],
            ];
        }
    }
    return [
        'track_total_hits' => true,
        'from' => $offset,
        'size' => $limit,
        '_source' => true,
        'query' => ['bool' => ['filter' => $filterClauses]],
        'sort' => [
            ['share_time' => ['order' => 'desc', 'missing' => '_last']],
            ['share_url' => ['order' => 'asc']],
        ],
        'aggs' => [
            'total_size' => ['sum' => ['field' => 'file_size']],
        ],
    ];
}

// 选取区分度最高的单字, 生成 boolean 模式的 MATCH 表达式及预计扫描比例
function build_ngram_match_query($query) {
    // 全文索引基于字符清理后的字段, 搜索关键词需要做同样的清理
    $cleaned = preg_replace('/[^a-zA-Z0-9_\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{FF10}-\x{FF19}\x{FF21}-\x{FF3A}\x{FF41}-\x{FF5A}\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{AC00}-\x{D7AF}]/u', '', $query);
    if ($cleaned === null || $cleaned === '') {
        return ['cleaned' => '', 'term' => '', 'ratio' => 0.0];
    }
    $chars = preg_split('//u', $cleaned, -1, PREG_SPLIT_NO_EMPTY);
    $scored = [];
    foreach (array_values(array_unique($chars)) as $index => $char) {
        $scored[] = ['char' => $char, 'ratio' => NGRAM_CHAR_DISTINCTION_RATIOS[$char] ?? 0.0, 'index' => $index];
    }
    usort($scored, function ($left, $right) {
        if ($left['ratio'] !== $right['ratio']) {
            return $left['ratio'] <=> $right['ratio'];
        }
        return $left['index'] <=> $right['index'];
    });
    $terms = [];
    $ratios = [];
    foreach ($scored as $item) {
        if (count($terms) >= NGRAM_MATCH_TERM_LIMIT || $item['ratio'] >= NGRAM_MATCH_RADIO_LIMIT) {
            break;
        }
        $terms[] = '+' . $item['char'];
        $ratios[] = $item['ratio'];
    }
    return ['cleaned' => $cleaned, 'term' => implode(' ', $terms), 'ratio' => $ratios === [] ? 0.0 : min($ratios)];
}

// MySQL 需要配置 ngram_token_size = 1
function build_search_condition($query, $mode) {
    $conditions = ['check_valid = 1'];
    $params = [];
    if ($query !== '') {
        if ($mode === 'url') {
            $conditions[] = 'share_url = :term_url';
            $params['term_url'] = $query;
            return [implode(' AND ', $conditions), $params];
        }
        if ($mode === 'key') {
            $conditions[] = 'share_url_key = :term_url_key';
            $params['term_url_key'] = $query;
            return [implode(' AND ', $conditions), $params];
        }
        if ($mode === 'ngram') {
            $ngramQuery = build_ngram_match_query($query);
            $conditions[] = 'MATCH(share_title_search, share_desc_search) AGAINST(:term_match IN BOOLEAN MODE)';
            $params['term_match'] = $ngramQuery['term'];
            if ($ngramQuery['cleaned'] === '' || mb_strlen($ngramQuery['cleaned'], 'UTF-8') === 1) {
                return [implode(' AND ', $conditions), $params];
            }
        }
        $escape = " ESCAPE '!'";
        $value = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';
        $conditions[] = '(share_title LIKE :term_title' . $escape . ' OR share_desc LIKE :term_desc' . $escape . ')';
        $params['term_title'] = $value;
        $params['term_desc'] = $value;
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

function search_quark_links_es($query, $mode, $limit, $offset, $startTime) {
    $responseData = request_elk_search(build_elk_search_body($query, $mode, $limit, $offset));
    $total = isset($responseData['hits']['total']['value']) ? (int)$responseData['hits']['total']['value'] : 0;
    $totalSize = isset($responseData['aggregations']['total_size']['value']) ? (string)(int)$responseData['aggregations']['total_size']['value'] : '0';
    $items = [];
    foreach ($responseData['hits']['hits'] ?? [] as $hit) {
        if (isset($hit['_source']) && is_array($hit['_source'])) {
            $source = $hit['_source'] + array_fill_keys(QUARK_EXPORT_COLUMNS, null);
            $items[] = output_quark_row($source);
        }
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

    $isQuarkUrl = preg_match(QUARK_SHARE_URL_PATTERN, $query, $matchQuarkUrl) === 1;
    $isQuarkKey = preg_match('~^[A-Za-z0-9]{12}$~', $query) === 1;
    if ($isQuarkUrl) {
        $mode = 'url';
        $query = $matchQuarkUrl[0];
    } elseif ($isQuarkKey) {
        $mode = 'key';
    } else {
        $mode = isset($_GET['match_mode']) && is_string($_GET['match_mode']) ? $_GET['match_mode'] : 'elk';
        if ($mode !== 'like' && $mode !== 'ngram' && $mode !== 'elk') {
            output_error(400, 'invalid match_mode parameter');
        }
        if ($query !== '' && $mode === 'ngram') {
            $ngramQuery = build_ngram_match_query($query);
            if ($ngramQuery['cleaned'] === '') {
                output_json(200, ['message' => '输入关键词太短']);
            }
            if ($ngramQuery['ratio'] > NGRAM_MATCH_RADIO_LIMIT) {
                output_json(200, ['message' => '输入关键词的区分度太低，预计扫描 ' . number_format($ngramQuery['ratio'], 2, '.', '') . '% 的数据']);
            }
        }
    }

    $limit = read_int_param('limit', 100, 1, 1000);
    $offset = read_int_param('offset', 0, 0, PHP_INT_MAX);
    if ($mode === 'elk') {
        search_quark_links_es($query, $mode, $limit, $offset, $startTime);
    } else {
        search_quark_links(open_quark_db(), $query, $mode, $limit, $offset, $startTime);
    }
} catch (Throwable $exception) {
    error_log('search failed: ' . $exception->getMessage());
    output_error(500, 'search failed');
}
