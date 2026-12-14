@echo off
chcp 65001 >nul
setlocal disabledelayedexpansion
set "script=%~0" & set "script_path=%~f0" & set "script_dir=%~dp0" & set "script_name=%~n0" & set "script_ext=%~x0" & set "script_name_ext=%~nx0"
setlocal enabledelayedexpansion
if /i "!cd!"=="!SystemRoot!\System32" ( cd /d "!script_dir!" )
powershell -NoProfile -Command "Write-Host '[ !script_name_ext! ]' -ForegroundColor Cyan" && echo.



powershell -NoProfile -Command "Write-Host '从指定的 Telegram 频道中，采集夸克网盘分享链接' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://t.me/s/kduanju' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://t.me/s/yoyokuakeduanju' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://t.me/s/Quark_Movies' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://t.me/s/QuarkFree' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://t.me/s/Aliyun_4K_Movies' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://t.me/s/vip115hot' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://t.me/s/Netdisk_Movies' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集到的链接直接上报到 https://www.moonlord.cc/service/internet-search/api/import.php 接口' -ForegroundColor Green"
echo.



set "import_url=https://www.moonlord.cc/service/internet-search/api/import.php"



REM 从自身文件末尾的 -----BEGIN POWERSHELL CODE----- / -----END POWERSHELL CODE----- 之间提取 PowerShell 代码
set "begin_marker=-----BEGIN POWERSHELL CODE-----"
set "end_marker=-----END POWERSHELL CODE-----"
powershell -NoProfile -Command ^
    "[System.Console]::OutputEncoding=[System.Text.Encoding]::UTF8;" ^
    "$lines = Get-Content -Encoding UTF8 -LiteralPath $env:script_path;" ^
    "$begin = [array]::IndexOf($lines, $env:begin_marker) + 1;" ^
    "$end = [array]::IndexOf($lines, $env:end_marker);" ^
    "if ($begin -lt 1 -or $end -lt $begin) {" ^
    "    Write-Host '错误：未找到内嵌的 PowerShell 代码块' -ForegroundColor Red;" ^
    "    exit 1;" ^
    "};" ^
    "$code = $lines[$begin..($end - 1)] -join [System.Environment]::NewLine;" ^
    "Invoke-Expression $code"
if !errorlevel! neq 0 (
    echo 错误：处理失败
    echo.
    pause
    exit /b 1
)



echo.
pause
exit /b 0



-----BEGIN POWERSHELL CODE-----
[System.Console]::OutputEncoding=[System.Text.Encoding]::UTF8;
$ProgressPreference='SilentlyContinue';

$extractPattern = 'https://pan\.quark\.cn/s/[A-Za-z0-9]{12}'
$headers = @{ 'User-Agent' = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/132.0.0.0 Safari/537.36' }
$channels = @('kduanju', 'yoyokuakeduanju', 'Quark_Movies', 'QuarkFree', 'Aliyun_4K_Movies', 'vip115hot', 'Netdisk_Movies')
$maxPages = 100

[System.Net.WebRequest]::DefaultWebProxy = [System.Net.GlobalProxySelection]::GetEmptyWebProxy()
try {
    $null = Invoke-WebRequest -Uri 'https://t.me/' -Headers $headers -TimeoutSec 10 -UseBasicParsing -ErrorAction Stop
} catch {
    Write-Host ('直连检测失败，使用系统代理：' + $_.Exception.Message)
    [System.Net.WebRequest]::DefaultWebProxy = [System.Net.WebRequest]::GetSystemWebProxy()
}

$urls = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::OrdinalIgnoreCase)
$channelIndex = 0
foreach ($channel in $channels) {
    $channelIndex++
    $channelStartCount = $urls.Count
    Write-Host ('开始采集频道 ' + $channel)
    $before = $null
    for ($page = 0; $page -lt $maxPages; $page++) {
        $uri = 'https://t.me/s/' + $channel
        if ($before) { $uri += '?before=' + $before }
        try {
            $response = Invoke-WebRequest -Uri $uri -Headers $headers -TimeoutSec 30 -UseBasicParsing
            $html = [string]$response.Content
        } catch {
            Write-Host ('频道 ' + $channel + ' 页面获取失败，停止采集：' + $_.Exception.Message)
            break
        }
        foreach ($match in [regex]::Matches($html, $extractPattern)) {
            [void]$urls.Add($match.Value)
        }
        Write-Host ('采集进度：频道 ' + $channelIndex + '/' + $channels.Count + '，第 ' + ($page + 1) + '/' + $maxPages + ' 页，本频道 ' + ($urls.Count - $channelStartCount) + ' 条，累计 ' + $urls.Count + ' 条')
        $postIds = [regex]::Matches($html, 'data-post="' + [regex]::Escape($channel) + '/(\d+)"')
        if ($postIds.Count -eq 0) { break }
        $minId = [int]::MaxValue
        foreach ($postId in $postIds) {
            $value = [int]$postId.Groups[1].Value
            if ($value -lt $minId) { $minId = $value }
        }
        if ($minId -eq $before) { break }
        $before = $minId
    }
    Write-Host ('频道 ' + $channel + ' 采集完成，累计 ' + $urls.Count + ' 条')
}
if ($urls.Count -eq 0) {
    Write-Host '未提取到夸克资源链接'
    exit 0
}

$maxBodyBytes = 64 * 1024
$bodyChunks = [System.Collections.Generic.List[string]]::new()
$chunkLines = [System.Collections.Generic.List[string]]::new()
$chunkBytes = 0
foreach ($url in $urls) {
    $urlBytes = [System.Text.Encoding]::UTF8.GetByteCount($url) + 1
    if ($chunkLines.Count -gt 0 -and $chunkBytes + $urlBytes -gt $maxBodyBytes) {
        [void]$bodyChunks.Add([string]::Join("`n", $chunkLines))
        $chunkLines.Clear()
        $chunkBytes = 0
    }
    [void]$chunkLines.Add($url)
    $chunkBytes += $urlBytes
}
if ($chunkLines.Count -gt 0) {
    [void]$bodyChunks.Add([string]::Join("`n", $chunkLines))
}

$totalBytes = 0
foreach ($bodyChunk in $bodyChunks) {
    $totalBytes += [System.Text.Encoding]::UTF8.GetByteCount($bodyChunk)
}

Write-Host ''
Write-Host ('开始上传 [0/' + $totalBytes + ']')
$received = 0
$inserted = 0
$skipped = 0
$completedBytes = 0
foreach ($bodyChunk in $bodyChunks) {
    $response = $null
    for ($attempt = 1; $attempt -le 3; $attempt++) {
        try {
            $response = Invoke-RestMethod -Uri $env:import_url -Method Post -Body $bodyChunk -ContentType 'text/plain; charset=utf-8' -TimeoutSec 60 -UseBasicParsing
            break
        } catch {
            if ($attempt -eq 3) {
                Write-Host ('错误：上报失败：' + $_.Exception.Message) -ForegroundColor Red
                exit 1
            }
            Start-Sleep -Seconds 30
        }
    }
    if ($null -eq $response.received) {
        Write-Host '错误：上报异常' -ForegroundColor Red
        exit 1
    }
    $received += $response.received
    $inserted += $response.inserted
    $skipped += $response.skipped
    $completedBytes += [System.Text.Encoding]::UTF8.GetByteCount($bodyChunk)
    Write-Host ('上传进度 [' + $completedBytes + '/' + $totalBytes + '] - ' + ('{0:F2}' -f ($completedBytes * 100 / $totalBytes)) + '%')
}
Write-Host ''

Write-Host ('上报成功：' + $bodyChunks.Count + ' 个请求，收到 ' + $received + ' 条，新增 ' + $inserted + ' 条，跳过 ' + $skipped + ' 条') -ForegroundColor Green
-----END POWERSHELL CODE-----
