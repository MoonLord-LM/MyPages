@echo off
chcp 65001 >nul
setlocal disabledelayedexpansion
set "script=%~0" & set "script_path=%~f0" & set "script_dir=%~dp0" & set "script_name=%~n0" & set "script_ext=%~x0" & set "script_name_ext=%~nx0"
setlocal enabledelayedexpansion
if /i "!cd!"=="!SystemRoot!\System32" ( cd /d "!script_dir!" )
powershell -NoProfile -Command "Write-Host '[ !script_name_ext! ]' -ForegroundColor Cyan" && echo.



powershell -NoProfile -Command "Write-Host '调用当前目录中的工具脚本' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '调用 1-quark-url.bat 脚本，采集夸克网盘资源链接并上报' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '调用 2-quark-telegram.bat 脚本，采集夸克网盘资源链接并上报' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '调用 3-quark-sitemap.bat 脚本，采集夸克网盘资源链接并上报' -ForegroundColor Green"
powershell -NoProfile -Command "Write-Host '触发链接有效性检查，调用 https://www.moonlord.cc/service/internet-search/api/data.php 接口' -ForegroundColor Green"
echo.



REM 设置 Git 仓库的本地配置
git config --local core.autocrlf false
git config --local core.safecrlf false
git config --local core.ignorecase false
git config --local core.quotepath false
git config --local i18n.logoutputencoding utf-8
git config --local i18n.commitencoding utf-8

echo.
echo 当前 Git 配置：
git config --local --list
echo.



set "tool1=!script_dir!1-quark-url.bat"
set "tool2=!script_dir!2-quark-telegram.bat"
set "tool3=!script_dir!3-quark-sitemap.bat"
set "check_url=https://www.moonlord.cc/service/internet-search/api/data.php"

echo 开始调用: !tool1! & REM
echo.
call "!tool1!" <nul
if !errorlevel! neq 0 (
    echo 错误：执行失败
    echo.
    pause
    exit /b 1
)

echo 开始调用: !tool2! & REM
echo.
call "!tool2!" <nul
if !errorlevel! neq 0 (
    echo 错误：执行失败
    echo.
    pause
    exit /b 1
)

echo 开始调用: !tool3! & REM
echo.
call "!tool3!" <nul
if !errorlevel! neq 0 (
    echo 错误：执行失败
    echo.
    pause
    exit /b 1
)

echo 开始请求: !check_url! & REM
echo.
curl --silent --show-error --fail "!check_url!"
if !errorlevel! neq 0 (
    echo 错误：请求失败
    echo.
    pause
    exit /b 1
)

echo.
pause
exit /b 0
