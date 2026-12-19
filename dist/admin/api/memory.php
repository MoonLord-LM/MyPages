<?php

header('Access-Control-Allow-Origin: *');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

const MEMINFO_PATH = '/proc/meminfo';
const SWAPS_PATH = '/proc/swaps';
const ZRAM_ROOT = '/sys/block';
const ZRAM_PREFIX = 'zram';

function read_meminfo() {
    $result = [];
    $lines = @file(MEMINFO_PATH, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return $result;
    }
    foreach ($lines as $line) {
        if (preg_match('/^([A-Za-z]+):\s+(\d+)\s+kB$/', $line, $matches) === 1) {
            $result[$matches[1]] = (int)$matches[2] * 1024;
        }
    }
    return $result;
}

function read_swapfile_stats() {
    $result = ['total' => 0, 'used' => 0];
    $lines = @file(SWAPS_PATH, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return $result;
    }
    foreach ($lines as $line) {
        $fields = preg_split('/\s+/', trim($line));
        if (count($fields) < 4 || $fields[0] === 'Filename') {
            continue;
        }
        if ($fields[1] === 'file') {
            $result['total'] += (int)$fields[2] * 1024;
            $result['used'] += (int)$fields[3] * 1024;
        }
    }
    return $result;
}

function read_zram_swap_stats() {
    $result = ['size' => 0, 'used' => 0];
    $lines = @file(SWAPS_PATH, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return $result;
    }
    foreach ($lines as $line) {
        $fields = preg_split('/\s+/', trim($line));
        if (count($fields) < 4 || strpos($fields[0], 'zram') === false) {
            continue;
        }
        $result['size'] += (int)$fields[2] * 1024;
        $result['used'] += (int)$fields[3] * 1024;
    }
    return $result;
}

function read_zram_stats() {
    $result = ['disksize' => 0, 'orig_data_size' => 0, 'compr_data_size' => 0, 'mem_used_total' => 0, 'comp_algorithm' => ''];
    $zram_path = ZRAM_ROOT . '/' . ZRAM_PREFIX . '0';
    if (!is_dir($zram_path)) {
        return $result;
    }
    $content = @file_get_contents($zram_path . '/disksize');
    if ($content !== false) {
        $result['disksize'] = (int)trim($content);
    }
    $content = @file_get_contents($zram_path . '/comp_algorithm');
    if ($content !== false) {
        $result['comp_algorithm'] = trim($content);
    }
    $content = @file_get_contents($zram_path . '/mm_stat');
    if ($content !== false) {
        $fields = preg_split('/\s+/', trim($content));
        if (count($fields) >= 3) {
            $result['orig_data_size'] = (int)$fields[0];
            $result['compr_data_size'] = (int)$fields[1];
            $result['mem_used_total'] = (int)$fields[2];
        }
    }
    return $result;
}

function format_size($bytes, $total) {
    if ($total <= 0) {
        return 'NA';
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $value = (float)$bytes;
    $index = 0;
    while ($value >= 1024 && $index < count($units) - 1) {
        $value /= 1024;
        $index++;
    }
    return number_format($value, 2, '.', '') . ' ' . $units[$index];
}

function format_percent($part, $total) {
    if ($total <= 0) {
        return 'NA';
    }
    return number_format($part / $total * 100, 2, '.', '') . '%';
}

$meminfo = read_meminfo();
$zram_stats = read_zram_stats();
$zram_swap_stats = read_zram_swap_stats();

$physical_total = isset($meminfo['MemTotal']) ? $meminfo['MemTotal'] : 0;
if (isset($meminfo['MemAvailable'])) {
    $mem_available = $meminfo['MemAvailable'];
} else {
    $mem_free = isset($meminfo['MemFree']) ? $meminfo['MemFree'] : 0;
    $buffers = isset($meminfo['Buffers']) ? $meminfo['Buffers'] : 0;
    $cached = isset($meminfo['Cached']) ? $meminfo['Cached'] : 0;
    $mem_available = $mem_free + $buffers + $cached;
}
$physical_used = max(0, $physical_total - $mem_available);

$swapfile_stats = read_swapfile_stats();
$swap_total = $swapfile_stats['total'];
$swap_used = $swapfile_stats['used'];

$swap_all_total = $meminfo['SwapTotal'] ?? 0;
$swap_all_used = max(0, ($meminfo['SwapTotal'] ?? 0) - ($meminfo['SwapFree'] ?? 0));

$groups = [
    [
        'title' => '总量',
        'rows' => [
            ['内存总量', format_size($physical_total + $swap_all_total, $physical_total + $swap_all_total), 'total'],
            ['已用总量', format_size($physical_used + $swap_all_used, $physical_total + $swap_all_total), 'used'],
            ['总量使用率', format_percent($physical_used + $swap_all_used, $physical_total + $swap_all_total), 'rate'],
        ],
    ],
    [
        'title' => '物理内存 (physical)',
        'rows' => [
            ['物理内存总量', format_size($physical_total, $physical_total), 'total'],
            ['物理内存已用', format_size($physical_used, $physical_total), 'used'],
            ['物理内存可用', format_size($mem_available, $physical_total)],
            ['物理内存使用率', format_percent($physical_used, $physical_total), 'rate'],
            ['空闲 (MemFree)', format_size(isset($meminfo['MemFree']) ? $meminfo['MemFree'] : 0, $physical_total)],
            ['IO 缓冲区 (Buffers)', format_size(isset($meminfo['Buffers']) ? $meminfo['Buffers'] : 0, $physical_total)],
            ['磁盘文件缓存 (Cached)', format_size(isset($meminfo['Cached']) ? $meminfo['Cached'] : 0, $physical_total)],
            ['程序进程堆栈 (AnonPages)', format_size(isset($meminfo['AnonPages']) ? $meminfo['AnonPages'] : 0, $physical_total)],
            ['共享内存 (Shmem)', format_size(isset($meminfo['Shmem']) ? $meminfo['Shmem'] : 0, $physical_total)],
            ['Slab 可回收 (SReclaimable)', format_size(isset($meminfo['SReclaimable']) ? $meminfo['SReclaimable'] : 0, $physical_total)],
            ['Slab 不可回收 (SUnreclaim)', format_size(isset($meminfo['SUnreclaim']) ? $meminfo['SUnreclaim'] : 0, $physical_total)],
        ],
    ],
    [
        'title' => '内存压缩 (zram)',
        'rows' => [
            ['原始总量限制', format_size($zram_stats['disksize'], $zram_stats['disksize'])],
            ['大小', format_size($zram_swap_stats['size'], $zram_swap_stats['size']), 'total'],
            ['已用', format_size($zram_swap_stats['used'], $zram_swap_stats['size']), 'used'],
            ['使用率', format_percent($zram_swap_stats['used'], $zram_swap_stats['size']), 'rate'],
            ['压缩前大小', format_size($zram_stats['orig_data_size'], $zram_stats['disksize'])],
            ['压缩后大小', format_size($zram_stats['compr_data_size'], $zram_stats['disksize'])],
            ['实际使用大小', format_size($zram_stats['mem_used_total'], $zram_stats['disksize'])],
            ['压缩算法', $zram_stats['comp_algorithm'] !== '' ? $zram_stats['comp_algorithm'] : 'NA'],
            ['算法压缩率 (压缩后 / 原始)', format_percent($zram_stats['compr_data_size'], $zram_stats['orig_data_size'])],
            ['实际压缩率 (实际使用 / 原始)', format_percent($zram_stats['mem_used_total'], $zram_stats['orig_data_size'])],
        ],
    ],
    [
        'title' => '虚拟内存 (swap)',
        'rows' => [
            ['大小', format_size($swap_total, $swap_total), 'total'],
            ['已用', format_size($swap_used, $swap_total), 'used'],
            ['使用率', format_percent($swap_used, $swap_total), 'rate'],
        ],
    ],
];

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>内存使用情况</title>
<style>
:root { color-scheme: light; }
body {
  margin: 0;
  background: #ffffff;
  color: #1f2328;
  font-family: "Microsoft YaHei UI", sans-serif;
  font-size: 14px;
}
.wrap { box-sizing: content-box; max-width: 900px; margin: 0 auto; padding: 30px 24px 48px; }
.wrap > h1 {
  font-size: 28px; padding-bottom: .3em; border-bottom: 1px solid #d8dee4;
  margin: 0 0 20px; font-weight: 600; line-height: 1.25;
}
table { border-collapse: collapse; width: 100%; }
th, td { border: 1px solid #d1d9e0; padding: 8px 12px; text-align: left; }
.group th { background: #f6f8fa; font-weight: 600; }
.value { text-align: right; font-variant-numeric: tabular-nums; }
tr[data-link-group] td { transition: background-color .15s ease; }
tbody:has(tr[data-link-group="total"]:hover) tr[data-link-group="total"] td,
tbody:has(tr[data-link-group="used"]:hover) tr[data-link-group="used"] td,
tbody:has(tr[data-link-group="rate"]:hover) tr[data-link-group="rate"] td { background: #fff3b0; }
.meta { margin: 16px 0 0; color: #59636e; }
</style>
</head>
<body>
<div class="wrap">
  <h1>内存使用情况</h1>
  <table>
    <tbody>
<?php foreach ($groups as $group) { ?>
      <tr class="group"><th colspan="2"><?php echo $group['title']; ?></th></tr>
<?php foreach ($group['rows'] as $row) { ?>
<?php $linkGroup = isset($row[2]) ? $row[2] : ''; ?>
      <tr<?php if ($linkGroup !== '') { ?> data-link-group="<?php echo $linkGroup; ?>"<?php } ?>><td><?php echo $row[0]; ?></td><td class="value"><?php echo $row[1]; ?></td></tr>
<?php } ?>
<?php } ?>
    </tbody>
  </table>
  <p class="meta">探测时间: <?php echo date('Y-m-d H:i:s'); ?></p>
</div>
</body>
</html>
