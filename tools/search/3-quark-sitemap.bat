@echo off
chcp 65001 >nul
setlocal disabledelayedexpansion
set "script=%~0" & set "script_path=%~f0" & set "script_dir=%~dp0" & set "script_name=%~n0" & set "script_ext=%~x0" & set "script_name_ext=%~nx0"
setlocal enabledelayedexpansion
if /i "!cd!"=="!SystemRoot!\System32" ( cd /d "!script_dir!" )
powershell -NoProfile -Command "Write-Host '[ !script_name_ext! ]' -ForegroundColor Cyan" && echo.



powershell -NoProfile -Command "Write-Host '从指定的网站的 /sitemap.xml 列出的网页中，采集夸克网盘分享链接' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://www.soquark.com' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://panws.net' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://www.zlxapp.top' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://www.qileso.com' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '采集数据源 https://xiaojiwo.top' -ForegroundColor Green"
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

$headers = @{
    'User-Agent' = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/132.0.0.0 Safari/537.36';
    'Referer' = 'https://pan.quark.cn/'
}
$threadCount = 50
$requestDelayMinMs = 0
$requestDelayMaxMs = 0
$progressIntervalSeconds = 30
if ([System.Net.ServicePointManager]::DefaultConnectionLimit -lt $threadCount) {
    [System.Net.ServicePointManager]::DefaultConnectionLimit = $threadCount
}
$extractPattern = 'https://pan\.quark\.cn/s/[A-Za-z0-9]{12}'
$staticExt = @(
    'mp4','mkv','ts','avi','wmv','flv','rmvb','rm','vob','mpg','mpeg','3gp','m4v','f4v','mov','webm',
    'flac','m4a','mp3','wav','ogg','aac','opus','wma','alac','ac3','eac3','mp2',
    'jpg','jpeg','png','webp','bmp','gif','tif','tiff','avif','heic','heif','jfif','psd','ico',
    'srt','ass',
    'ttf','otf','woff2','woff','eot',
    '7z','zip','rar','tar','gz','bz2','xz','tgz','tbz2','zst','cab','lz4','iso','exe','001',
    'doc','docx','xls','xlsx','ppt','pptx','pdf','csv',
    'css','js','ejs','svg','svgz','eps','pict','mid','midi','ps','pls','swf','class','jar','apk','dmg','bin'
)
$staticSet = [System.Collections.Generic.HashSet[string]]::new([string[]]$staticExt, [System.StringComparer]::OrdinalIgnoreCase)
$badEscape = @('%60', '%22', '%27', '%00', '%0A', '%0D')
$sites = @(
    @{ Host = 'soquark.com';    Root = 'https://www.soquark.com/' }
    @{ Host = 'panws.net';      Root = 'https://panws.net/' }
    @{ Host = 'www.zlxapp.top'; Root = 'https://www.zlxapp.top/' }
    @{ Host = 'www.qileso.com'; Root = 'https://www.qileso.com/' }
    @{ Host = 'xiaojiwo.top';   Root = 'https://xiaojiwo.top/' }
)
[System.Net.WebRequest]::DefaultWebProxy = [System.Net.GlobalProxySelection]::GetEmptyWebProxy()
foreach ($site in $sites) {
    try {
        $null = Invoke-WebRequest -Uri $site.Root -Headers $headers -TimeoutSec 10 -UseBasicParsing -ErrorAction Stop
    } catch {
        Write-Host ('直连检测失败，使用系统代理：' + $_.Exception.Message)
        [System.Net.WebRequest]::DefaultWebProxy = [System.Net.WebRequest]::GetSystemWebProxy()
    }
    break
}

$collectScript = {
    param($item, $headers, $extractPattern, $cookieSeed, $cookieDomain)
    [System.Console]::OutputEncoding = [System.Text.Encoding]::UTF8
    $ProgressPreference='SilentlyContinue';

    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    foreach ($name in $cookieSeed.Keys) {
        try { $session.Cookies.Add([System.Net.Cookie]::new([string]$name, [string]$cookieSeed[$name], '/', $cookieDomain)) } catch { }
    }

    $result = [pscustomobject]@{
        Url     = $item.Url
        Kind    = $item.Kind
        Ok      = $false
        Error   = ''
        Locs    = [System.Collections.Generic.List[string]]::new()
        Links   = [System.Collections.Generic.List[string]]::new()
        Hrefs   = [System.Collections.Generic.List[string]]::new()
        Cookies = @{}
    }
    try {
        $response = $null
        for ($attempt = 1; $attempt -le 2; $attempt++) {
            try {
                $response = Invoke-WebRequest -Uri $item.Url -Headers $headers -TimeoutSec 30 -UseBasicParsing -WebSession $session -ErrorAction Stop
                break
            } catch {
                if ($attempt -eq 1) {
                    if ($requestDelayMaxMs -gt 0) {
                        Start-Sleep -Milliseconds (Get-Random -Minimum $requestDelayMinMs -Maximum ($requestDelayMaxMs + 1))
                    }
                    continue
                }
                throw
            }
        }
        $html = [string]$response.Content
        if ($item.Kind -eq 'sitemap') {
            foreach ($match in [regex]::Matches($html, '<(?:\w+:)?loc>\s*([^<]+?)\s*</(?:\w+:)?loc>')) {
                [void]$result.Locs.Add($match.Groups[1].Value.Trim())
            }
            $result.Ok = $result.Locs.Count -gt 0
        } else {
            $html = [System.Net.WebUtility]::HtmlDecode($html)
            $html = $html.Replace('\/', '/').Replace('\u002F', '/').Replace('\u002f', '/')
            foreach ($match in [regex]::Matches($html, $extractPattern)) {
                [void]$result.Links.Add($match.Value)
            }
            $hrefSeen = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::OrdinalIgnoreCase)
            foreach ($match in [regex]::Matches($html, '(?is)href\s*=\s*(?:"([^"]*)"|''([^'']*)''|([^\s>]+))')) {
                $value = $match.Groups[1].Value
                if (-not $value) { $value = $match.Groups[2].Value }
                if (-not $value) { $value = $match.Groups[3].Value }
                $value = $value.Trim()
                if ($value -and $hrefSeen.Add($value)) { [void]$result.Hrefs.Add($value) }
            }
            $result.Ok = $true
        }
    } catch {
        $result.Error = $_.Exception.Message
    }
    try {
        foreach ($cookie in $session.Cookies.GetCookies($item.Url)) { $result.Cookies[$cookie.Name] = $cookie.Value }
    } catch { }
    return $result
}

function Resolve-Page-Url([System.Uri]$base, [string]$raw, [string]$rootPrefix) {
    $absolute = $null
    try {
        $absolute = [System.Uri]::new($base, [System.Net.WebUtility]::HtmlDecode($raw).Trim()).AbsoluteUri
    } catch { return $null }
    if (-not $absolute.StartsWith($rootPrefix, [System.StringComparison]::OrdinalIgnoreCase)) { return $null }
    foreach ($bad in $badEscape) {
        if ($absolute.IndexOf($bad, [System.StringComparison]::OrdinalIgnoreCase) -ge 0) { return $null }
    }
    $absolute = $absolute -replace '[#?].*$', ''
    $dot = $absolute.LastIndexOf('.')
    if ($dot -ge 0 -and $staticSet.Contains($absolute.Substring($dot + 1))) { return $null }
    return $absolute
}

function Receive-Collect-Result([object]$queue, [object]$inFlight, [string]$kind) {
    while ($inFlight.Count -lt $threadCount -and $queue.Count -gt 0) {
        $url = $queue.Dequeue()
        $item = [pscustomobject]@{ Url = $url; Kind = $kind }
        $pipe = [powershell]::Create()
        $pipe.RunspacePool = $pool
        [void]$pipe.AddScript($collectScript).AddArgument($item).AddArgument($headers).AddArgument($extractPattern).AddArgument($cookieSeed).AddArgument($cookieDomain)
        [void]$inFlight.Add([pscustomobject]@{ Pipe = $pipe; Handle = $pipe.BeginInvoke(); Item = $item })
        if ($kind -eq 'page' -and $requestDelayMaxMs -gt 0) {
            $sleepMs = Get-Random -Minimum $requestDelayMinMs -Maximum ($requestDelayMaxMs + 1)
            if ($sleepMs -gt 0) { Start-Sleep -Milliseconds $sleepMs }
        }
    }
    $done = $null
    foreach ($job in $inFlight) {
        if ($job.Handle.IsCompleted) { $done = $job; break }
    }
    if ($null -eq $done) { return $null }
    [void]$inFlight.Remove($done)
    $result = $null
    try {
        $output = $done.Pipe.EndInvoke($done.Handle)
        if ($output.Count -gt 0) { $result = $output[$output.Count - 1] }
    } catch {
        Write-Host ('采集任务失败：' + $_.Exception.Message)
        $result = $null
    } finally {
        $done.Pipe.Dispose()
    }
    if ($result -and $result.Cookies) {
        foreach ($name in $result.Cookies.Keys) { $cookieSeed[$name] = $result.Cookies[$name] }
    }
    return $result
}

$pool = [runspacefactory]::CreateRunspacePool(1, $threadCount)
$pool.Open()

foreach ($site in $sites) {
    $root = [System.Uri]::new($site.Root)
    $rootPrefix = [string]$site.Root

    $warmSession = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    try {
        $null = Invoke-WebRequest -Uri $site.Root -Headers $headers -TimeoutSec 30 -UseBasicParsing -WebSession $warmSession -ErrorAction Stop
    } catch {
        Write-Host ('站点首页访问失败：' + $_.Exception.Message)
    }
    $cookieSeed = @{}
    $cookieDomain = $root.Host
    foreach ($cookie in $warmSession.Cookies.GetCookies($site.Root)) {
        $cookieSeed[$cookie.Name] = $cookie.Value
    }

    $sitemapSeen = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::OrdinalIgnoreCase)
    $pageSeen = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::OrdinalIgnoreCase)
    $sitemapQueue = [System.Collections.Generic.Queue[string]]::new()
    $pageQueue = [System.Collections.Generic.Queue[string]]::new()

    $sitemapLocation = 'sitemap.xml'
    if ($site.Sitemap) { $sitemapLocation = [string]$site.Sitemap }
    $startUrl = [System.Uri]::new($root, $sitemapLocation).AbsoluteUri
    [void]$sitemapSeen.Add($startUrl)
    $sitemapQueue.Enqueue($startUrl)
    Write-Host ('开始采集站点 ' + $site.Root)
    Write-Host ('页面采集延迟：' + $requestDelayMinMs + '~' + $requestDelayMaxMs + ' 毫秒随机，线程数：' + $threadCount)
    $sitemapCount = 0
    $pageCount = 0
    $processedCount = 0
    $lastProgressAt = Get-Date
    $linkFile = $site.Host + '.txt'
    $linkWriter = [System.IO.StreamWriter]::new($linkFile, $false, [System.Text.Encoding]::UTF8)
    $linkCount = 0

    $inFlight = [System.Collections.Generic.List[object]]::new()
    while ($sitemapQueue.Count -gt 0 -or $inFlight.Count -gt 0) {
        $result = Receive-Collect-Result $sitemapQueue $inFlight 'sitemap'
        if ($null -eq $result) { Start-Sleep -Milliseconds 20; continue }
        $sitemapCount++
        $processedCount++
        if ($processedCount % 100 -eq 0 -or ((Get-Date) - $lastProgressAt).TotalSeconds -ge $progressIntervalSeconds) {
            Write-Host ('采集进度：站点地图 ' + $sitemapCount + ' 个，网页 ' + $pageCount + ' 个，累计 ' + $linkCount + ' 条')
            $lastProgressAt = Get-Date
        }
        if (-not $result.Ok) { if ($result.Error) { Write-Host ('站点地图采集失败：' + $result.Error) }; continue }
        foreach ($location in $result.Locs) {
            $absolute = $null
            try {
                $absolute = [System.Uri]::new($root, [System.Net.WebUtility]::HtmlDecode($location)).AbsoluteUri
            } catch { continue }
            if ($absolute -match '\.xml($|\?)') {
                if ($sitemapSeen.Add($absolute)) { $sitemapQueue.Enqueue($absolute) }
                continue
            }
            $pageUrl = Resolve-Page-Url $root $location $rootPrefix
            if ($null -eq $pageUrl) { continue }
            if ($pageSeen.Add($pageUrl)) { $pageQueue.Enqueue($pageUrl) }
        }
    }

    Write-Host ('站点地图采集完成：' + $sitemapCount + ' 个，待采集页面 ' + $pageQueue.Count + ' 个')
    $inFlight = [System.Collections.Generic.List[object]]::new()
    while ($pageQueue.Count -gt 0 -or $inFlight.Count -gt 0) {
        $result = Receive-Collect-Result $pageQueue $inFlight 'page'
        if ($null -eq $result) { Start-Sleep -Milliseconds 20; continue }
        $pageCount++
        $processedCount++
        if ($processedCount % 100 -eq 0 -or ((Get-Date) - $lastProgressAt).TotalSeconds -ge $progressIntervalSeconds) {
            Write-Host ('采集进度：站点地图 ' + $sitemapCount + ' 个，网页 ' + $pageCount + ' 个，累计 ' + $linkCount + ' 条')
            $lastProgressAt = Get-Date
        }
        if ($result.Error) { Write-Host ('网页采集失败：' + $result.Error) }
        if ($result.Ok) {
            foreach ($link in $result.Links) { $linkWriter.WriteLine($link); $linkCount++ }
            $pageBase = $null
            try { $pageBase = [System.Uri]::new($result.Url) } catch { $pageBase = $root }
            foreach ($href in $result.Hrefs) {
                $pageUrl = Resolve-Page-Url $pageBase $href $rootPrefix
                if ($null -eq $pageUrl) { continue }
                if ($pageSeen.Add($pageUrl)) { $pageQueue.Enqueue($pageUrl) }
            }
        }
    }
    $linkWriter.Close()
    Write-Host ('站点 ' + $site.Host + ' 采集完成，累计 ' + $linkCount + ' 条')
}

$pool.Close()
Write-Host '全部站点采集结束'

$allUrls = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::OrdinalIgnoreCase)
foreach ($site in $sites) {
    $linkFile = $site.Host + '.txt'
    if (Test-Path $linkFile) {
        foreach ($line in [System.IO.File]::ReadLines($linkFile)) {
            $url = $line.Trim()
            if ($url) { [void]$allUrls.Add($url) }
        }
    }
}
Write-Host ('去重后共 ' + $allUrls.Count + ' 条链接')
if ($allUrls.Count -eq 0) {
    exit 0
}

$maxBodyBytes = 64 * 1024
$bodyChunks = [System.Collections.Generic.List[string]]::new()
$chunkLines = [System.Collections.Generic.List[string]]::new()
$chunkBytes = 0
foreach ($url in $allUrls) {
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

foreach ($site in $sites) {
    $linkFile = $site.Host + '.txt'
    if (Test-Path $linkFile) { Remove-Item $linkFile -Force }
}
-----END POWERSHELL CODE-----
