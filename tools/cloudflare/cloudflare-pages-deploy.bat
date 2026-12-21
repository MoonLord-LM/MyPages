@echo off
chcp 65001 >nul
setlocal disabledelayedexpansion
set "script=%~0" & set "script_path=%~f0" & set "script_dir=%~dp0" & set "script_name=%~n0" & set "script_ext=%~x0" & set "script_name_ext=%~nx0"
setlocal enabledelayedexpansion
if /i "!cd!"=="!SystemRoot!\System32" ( cd /d "!script_dir!" )
powershell -NoProfile -Command "Write-Host '[ !script_name_ext! ]' -ForegroundColor Cyan" && echo.



powershell -NoProfile -Command "Write-Host '上传静态资源文件到 Cloudflare Pages 的指定工程' -ForegroundColor Green"
echo.



REM 检查 Node.js 组件
call node -v >nul 2>&1
if !errorlevel! neq 0 (
    echo 错误：缺少 Node.js 组件 & REM
    echo 请从 https://nodejs.org/en/download 下载，并完成安装 & REM
    "explorer.exe" "https://nodejs.org/en/download"
    echo.
    pause
    exit /b 1
)

REM 检查 npx 组件
call npx -v >nul 2>&1
if !errorlevel! neq 0 (
    echo 错误：缺少 npx 组件 & REM
    echo 请从 https://nodejs.org/en/download 下载，并完成安装 & REM
    "explorer.exe" "https://nodejs.org/en/download"
    echo.
    pause
    exit /b 1
)



REM 静态资源文件文件夹
for %%i in ("!script_dir!..\..\dist") do set "static_dir=%%~fi"

REM Cloudflare Pages 工程名
set "cloudflare_project=moonlord"

REM 网络代理设置
REM set HTTP_PROXY=http://127.0.0.1:10809
REM set HTTPS_PROXY=http://127.0.0.1:10809
REM set NO_PROXY=localhost,127.0.0.1



set "exclude_name1=_redirects"
set "exclude_name2=_headers"
for /f "delims=" %%c in ('
    powershell -NoProfile -Command ^
        "[System.Console]::OutputEncoding=[System.Text.Encoding]::UTF8;" ^
        "@(Get-ChildItem -LiteralPath $env:static_dir -File -Force -Recurse | Where-Object { $_.Name -ne $env:exclude_name1 -and $_.Name -ne $env:exclude_name2 }).Count"
') do set "file_count=%%c"
echo 文件总数：!file_count!
echo.

set "temp_dir=%temp%\MyPages_%random%_%random%_%random%_%random%\"
if exist "!temp_dir!" ( rmdir /s /q "!temp_dir!" )
if not exist "!temp_dir!" ( mkdir "!temp_dir!" )

cd /d "!temp_dir!"
if !errorlevel! neq 0 (
    echo 错误：无法进入临时目录
    echo.
    pause
    exit /b 1
)

REM Cloudflare 认证：优先使用 CLOUDFLARE_API_TOKEN 与 CLOUDFLARE_ACCOUNT_ID 环境变量
set "use_token=0"
if not "!CLOUDFLARE_API_TOKEN!"=="" (
    if not "!CLOUDFLARE_ACCOUNT_ID!"=="" (
        set "use_token=1"
    )
)
if "!use_token!"=="1" (
    echo 已检测到 CLOUDFLARE_API_TOKEN 与 CLOUDFLARE_ACCOUNT_ID 环境变量，使用令牌认证 & REM
) else (
    echo 环境变量 CLOUDFLARE_API_TOKEN 与 CLOUDFLARE_ACCOUNT_ID 不完整，改用 wrangler login 登录 & REM
    call npx -y wrangler login
)
echo.

:loop

    call npx -y wrangler pages deploy "!static_dir!" --project-name "!cloudflare_project!" --branch "main" --commit-message "!file_count!"
    if !errorlevel! neq 0 (
        echo 错误：上传部署失败
        echo.
        pause
        exit /b 1
    )

    echo.
    echo 处理完成，请选择输入 Y 重新上传，或者关闭窗口结束运行
    echo.

    set /p "input_yes="
    if !errorlevel! neq 0 (
        echo 无输入，退出脚本
        echo.
        exit /b 0
    )

goto loop



echo.
pause
exit /b 0
