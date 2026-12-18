<?php

require_once __DIR__ . '/common.php';

const ELK_INDEX = 'moonlord_cc_quark_share';

// 区分度较低的 Top 500 字符, 按映射文档数排序
/*
    import json
    import subprocess
    from collections import Counter

    config = json.load(open('/var/www/config/local.json', encoding='utf-8'))['MySQL']
    command = [
        'mysql', '-h' + config['host'], '-P' + config['port'],
        '-u' + config['username'], '-p' + config['password'],
        '--ssl-mode=REQUIRED', '--quick', '--batch', '--skip-column-names',
        '--default-character-set=utf8mb4',
        '-e', "SELECT IFNULL(share_title_search, ''), IFNULL(share_desc_search, '') FROM moonlord_cc.quark_share",
    ]
    character_counts = Counter()
    total_documents = 0
    process = subprocess.Popen(command, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    for line in process.stdout:
        total_documents += 1
        field_values = line.rstrip(b'\n').split(b'\t')
        text = b''.join(field_values).decode('utf-8', 'replace')
        character_counts.update(set(text))
    process.wait()
    for index, (character, document_count) in enumerate(character_counts.most_common(500), 1):
        ratio = document_count * 100.0 / total_documents
        print('%d\t%s\t%.2f' % (index, character, ratio))
*/
const NGRAM_CHAR_DISTINCTION_RATIOS = [
    '0' => 34.78, '1' => 32.70, '2' => 32.01, '4' => 19.53, 't' => 18.65,
    '3' => 17.87, '集' => 17.37, 'x' => 16.24, '6' => 15.39, '8' => 15.12,
    '5' => 14.98, '的' => 13.91, 'p' => 13.70, '9' => 12.27, '7' => 11.76,
    '作' => 9.38, 'm' => 8.96, '我' => 8.76, '者' => 8.33, 'i' => 8.32,
    '全' => 8.15, '人' => 8.14, '中' => 7.70, 'a' => 7.31, '版' => 7.14,
    'e' => 7.10, '大' => 6.72, 'o' => 6.56, '一' => 6.52, '之' => 6.37,
    '生' => 5.88, '小' => 5.67, '国' => 5.57, 'd' => 5.53, 'P' => 5.51,
    'A' => 5.39, '天' => 5.25, '语' => 5.18, 'v' => 5.15, '字' => 5.02,
    'D' => 4.82, 'S' => 4.70, 'u' => 4.66, '第' => 4.64, 'B' => 4.40,
    '子' => 4.39, '学' => 4.33, '本' => 4.31, 'b' => 4.30, 'n' => 4.26,
    '不' => 4.23, 'r' => 4.21, '文' => 4.14, '年' => 4.09, 'f' => 4.01,
    '了' => 3.98, '女' => 3.97, 's' => 3.97, 'T' => 3.96, 'k' => 3.90,
    '王' => 3.88, 'C' => 3.79, 'l' => 3.65, '新' => 3.64, '神' => 3.63,
    '后' => 3.61, '剧' => 3.45, '高' => 3.43, '英' => 3.38, 'R' => 3.33,
    '上' => 3.31, '影' => 3.29, '爱' => 3.27, 'H' => 3.27, 'z' => 3.25,
    '家' => 3.23, 'G' => 3.18, 'K' => 3.18, '三' => 3.12, '季' => 3.11,
    '_' => 3.09, '电' => 3.05, '你' => 3.04, '是' => 3.04, '美' => 3.03,
    '时' => 3.00, '校' => 3.00, '世' => 2.99, '手' => 2.99, 'M' => 2.97,
    '心' => 2.87, '日' => 2.81, '成' => 2.74, '有' => 2.73, '重' => 2.69,
    '无' => 2.65, '课' => 2.65, '二' => 2.63, '对' => 2.60, '动' => 2.56,
    '下' => 2.52, 'h' => 2.48, 'E' => 2.45, 'c' => 2.45, '开' => 2.45,
    '完' => 2.43, 'y' => 2.43, '战' => 2.41, 'w' => 2.38, '情' => 2.34,
    '视' => 2.32, 'L' => 2.32, '教' => 2.31, '级' => 2.29, '精' => 2.29,
    '书' => 2.26, 'I' => 2.26, '在' => 2.26, '月' => 2.25, '界' => 2.24,
    '外' => 2.24, '师' => 2.21, '来' => 2.19, '星' => 2.18, '双' => 2.18,
    '金' => 2.18, '合' => 2.14, '系' => 2.14, '老' => 2.13, '幕' => 2.13,
    '风' => 2.12, '与' => 2.11, 'F' => 2.11, '机' => 2.09, '资' => 2.07,
    '光' => 2.07, '法' => 2.06, '个' => 2.05, '程' => 2.03, '理' => 2.02,
    '主' => 2.00, 'X' => 1.93, '多' => 1.93, '地' => 1.92, '看' => 1.87,
    '分' => 1.86, '片' => 1.85, '海' => 1.84, 'V' => 1.83, '穿' => 1.83,
    '事' => 1.82, '源' => 1.81, '册' => 1.81, '公' => 1.80, '记' => 1.80,
    'W' => 1.78, '实' => 1.77, '用' => 1.76, '龙' => 1.76, '十' => 1.75,
    '门' => 1.74, 'g' => 1.74, 'N' => 1.72, '可' => 1.70, '结' => 1.70,
    '花' => 1.69, '品' => 1.69, '山' => 1.68, '更' => 1.67, '最' => 1.67,
    '真' => 1.67, '白' => 1.67, '道' => 1.66, '带' => 1.66, '物' => 1.65,
    '行' => 1.63, '安' => 1.63, '奇' => 1.61, '游' => 1.60, '长' => 1.60,
    '音' => 1.57, '代' => 1.57, '明' => 1.57, '清' => 1.57, '和' => 1.57,
    '仙' => 1.56, '到' => 1.56, '婚' => 1.56, '知' => 1.55, '能' => 1.55,
    '魔' => 1.54, '修' => 1.53, '短' => 1.53, '万' => 1.52, '传' => 1.51,
    '总' => 1.50, '四' => 1.50, '超' => 1.49, '黑' => 1.49, '少' => 1.49,
    '番' => 1.49, '夜' => 1.48, '考' => 1.48, '好' => 1.47, '特' => 1.44,
    '李' => 1.44, '网' => 1.44, '方' => 1.44, '张' => 1.44, '为' => 1.43,
    '部' => 1.42, '宠' => 1.42, '保' => 1.42, '解' => 1.40, '必' => 1.40,
    '说' => 1.40, '内' => 1.39, 'O' => 1.39, '原' => 1.38, '题' => 1.38,
    '失' => 1.38, '存' => 1.37, '点' => 1.36, '马' => 1.36, '云' => 1.36,
    '夫' => 1.36, '数' => 1.36, '千' => 1.35, '频' => 1.33, '装' => 1.32,
    '会' => 1.31, '自' => 1.30, '男' => 1.29, '科' => 1.29, '乐' => 1.27,
    '梦' => 1.26, '帝' => 1.26, '讲' => 1.26, '经' => 1.26, '同' => 1.25,
    '妻' => 1.25, '从' => 1.25, '太' => 1.24, '量' => 1.24, '红' => 1.24,
    '儿' => 1.23, '都' => 1.23, '化' => 1.23, '宝' => 1.23, 'J' => 1.23,
    '如' => 1.23, '死' => 1.23, '当' => 1.22, '回' => 1.22, '医' => 1.22,
    'U' => 1.21, '里' => 1.21, '南' => 1.21, '流' => 1.21, '七' => 1.21,
    '杀' => 1.20, '入' => 1.20, '出' => 1.19, '五' => 1.19, '被' => 1.18,
    '林' => 1.17, '史' => 1.17, '西' => 1.17, '基' => 1.17, '华' => 1.16,
    '别' => 1.16, '套' => 1.16, '前' => 1.15, '命' => 1.14, '统' => 1.14,
    '限' => 1.14, '火' => 1.13, '城' => 1.13, '青' => 1.12, '间' => 1.12,
    '蓝' => 1.11, '斯' => 1.11, '古' => 1.11, '力' => 1.11, '体' => 1.11,
    '名' => 1.11, '单' => 1.11, '案' => 1.10, '业' => 1.10, '工' => 1.10,
    '播' => 1.10, '水' => 1.10, '春' => 1.09, '想' => 1.09, '图' => 1.09,
    '色' => 1.09, '恋' => 1.08, '要' => 1.08, '九' => 1.08, '空' => 1.08,
    '件' => 1.07, '东' => 1.07, '选' => 1.07, '路' => 1.07, '场' => 1.07,
    '灵' => 1.06, '身' => 1.06, '恐' => 1.06, '简' => 1.06, '头' => 1.05,
    '通' => 1.05, '读' => 1.05, '他' => 1.05, '面' => 1.04, '她' => 1.04,
    '思' => 1.04, '克' => 1.04, '制' => 1.03, '先' => 1.03, '戏' => 1.03,
    '八' => 1.02, '附' => 1.02, '鬼' => 1.01, '惊' => 1.01, '画' => 1.01,
    '韩' => 1.00, '盘' => 1.00, '列' => 1.00, '步' => 1.00, '漫' => 1.00,
    '整' => 0.99, '卷' => 0.99, '习' => 0.99, '士' => 0.98, '君' => 0.98,
    '零' => 0.97, '录' => 0.97, '走' => 0.97, '飞' => 0.96, '刘' => 0.96,
    '狂' => 0.96, '局' => 0.95, 'Y' => 0.95, '起' => 0.95, '初' => 0.95,
    '免' => 0.95, '江' => 0.95, '强' => 0.95, '藏' => 0.94, '计' => 0.94,
    '何' => 0.94, '六' => 0.94, '声' => 0.94, '故' => 0.93, '发' => 0.93,
    '典' => 0.92, '百' => 0.92, '变' => 0.91, '怖' => 0.91, '容' => 0.91,
    '球' => 0.90, '罗' => 0.90, '么' => 0.89, '活' => 0.89, '北' => 0.89,
    '相' => 0.88, '越' => 0.88, '秘' => 0.88, '术' => 0.88, '归' => 0.87,
    '黄' => 0.87, '绝' => 0.87, '请' => 0.87, '雨' => 0.86, '复' => 0.86,
    '优' => 0.86, '专' => 0.86, '武' => 0.85, '们' => 0.85, '极' => 0.85,
    '期' => 0.84, '周' => 0.84, '快' => 0.84, '领' => 0.83, '市' => 0.83,
    '班' => 0.83, '剑' => 0.83, '雪' => 0.83, '尔' => 0.83, '练' => 0.83,
    '打' => 0.83, '元' => 0.83, '陈' => 0.82, '模' => 0.82, '反' => 0.82,
    '封' => 0.82, '姐' => 0.82, '篇' => 0.82, '血' => 0.82, '防' => 0.81,
    '德' => 0.81, 'Z' => 0.81, '这' => 0.81, '阳' => 0.81, '异' => 0.80,
    '共' => 0.80, '歌' => 0.80, '养' => 0.80, '正' => 0.80, '鱼' => 0.79,
    '始' => 0.79, '码' => 0.79, '深' => 0.79, '纪' => 0.79, '过' => 0.78,
    '问' => 0.78, '破' => 0.78, '户' => 0.77, '妃' => 0.77, '技' => 0.76,
    '见' => 0.76, '追' => 0.76, '幻' => 0.76, '末' => 0.76, '比' => 0.75,
    '器' => 0.75, '落' => 0.75, '密' => 0.75, '逆' => 0.75, '亲' => 0.74,
    '喜' => 0.73, '话' => 0.73, '关' => 0.73, '皇' => 0.73, '历' => 0.73,
    '娇' => 0.73, '意' => 0.73, '友' => 0.73, '进' => 0.72, '夏' => 0.72,
    '野' => 0.72, '离' => 0.71, '义' => 0.71, '联' => 0.71, '度' => 0.71,
    '础' => 0.71, '种' => 0.70, '言' => 0.70, '霸' => 0.70, '试' => 0.70,
    '常' => 0.70, '只' => 0.70, '豆' => 0.69, '利' => 0.69, '料' => 0.69,
    '端' => 0.69, '猫' => 0.69, '爷' => 0.69, '宇' => 0.69, '现' => 0.69,
    '运' => 0.69, '阿' => 0.69, '罪' => 0.69, '丨' => 0.69, '定' => 0.69,
    '观' => 0.68, '识' => 0.68, '恶' => 0.68, '拉' => 0.68, '军' => 0.67,
    '平' => 0.67, '魂' => 0.67, '河' => 0.67, '豪' => 0.66, '就' => 0.66,
    '格' => 0.66, '线' => 0.66, '车' => 0.66, '怪' => 0.66, '放' => 0.66,
    '以' => 0.66, '类' => 0.66, '导' => 0.65, '杨' => 0.65, '费' => 0.65,
    '论' => 0.65, '维' => 0.65, '雄' => 0.64, '裁' => 0.64, '号' => 0.64,
    '妖' => 0.64, '听' => 0.64, '团' => 0.64, '福' => 0.64, '官' => 0.64,
    '加' => 0.64, '营' => 0.63, '尊' => 0.63, '商' => 0.63, '唐' => 0.63,
];
const NGRAM_MATCH_TERM_LIMIT = 3;
const NGRAM_MATCH_RADIO_LIMIT = 1.00;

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
