@echo off
chcp 65001 >nul
setlocal disabledelayedexpansion
set "script=%~0" & set "script_path=%~f0" & set "script_dir=%~dp0" & set "script_name=%~n0" & set "script_ext=%~x0" & set "script_name_ext=%~nx0"
setlocal enabledelayedexpansion
if /i "!cd!"=="!SystemRoot!\System32" ( cd /d "!script_dir!" )
powershell -NoProfile -Command "Write-Host '[ !script_name_ext! ]' -ForegroundColor Cyan" && echo.



powershell -NoProfile -Command "Write-Host '从当前目录下的 txt、json、csv 文件中，采集夸克网盘分享链接' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集到的链接直接上报到 https://www.moonlord.cc/service/internet-search/api/import.php 接口' -ForegroundColor Green"
echo.



set "import_url=https://www.moonlord.cc/service/internet-search/api/import.php"
set "work_dir=!cd!"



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
$urls = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::OrdinalIgnoreCase)

$textFiles = @([System.IO.Directory]::EnumerateFiles($env:work_dir) | Where-Object { $_ -match '\.(txt|json|csv)$' })
if ($textFiles.Count -eq 0) {
    Write-Host '错误：未找到 txt、json、csv 文件' -ForegroundColor Red
    exit 1
}
foreach ($textFile in $textFiles) {
    $content = [System.IO.File]::ReadAllText($textFile, [System.Text.Encoding]::UTF8)
    foreach ($match in [regex]::Matches($content, $extractPattern)) {
        [void]$urls.Add($match.Value)
    }
}
Write-Host ('从 ' + $textFiles.Count + ' 个文件中采集到 ' + $urls.Count + ' 条链接')
if ($urls.Count -eq 0) {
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
