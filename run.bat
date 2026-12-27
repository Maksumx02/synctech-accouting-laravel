@echo off
setlocal
cd /d "%~dp0"

set "PHP_DIR="
where php >nul 2>nul && for /f "delims=" %%I in ('where php') do set "PHP_DIR=%%~dpI"
if not defined PHP_DIR (
    for /d %%D in ("%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.*") do (
        if exist "%%~D\php.exe" set "PHP_DIR=%%~D"
    )
)
if not defined PHP_DIR (
    echo [ERROR] PHP 8.3+ tidak ditemukan.
    pause
    exit /b 1
)
set "PATH=%PHP_DIR%;%PATH%"

echo Menjalankan SynchTech Solution Accounting (Laravel) di http://0.0.0.0:8001 ...
echo Akses lokal : http://localhost:8001
echo Akses LAN   : http://192.168.18.3:8001
php artisan serve --host=0.0.0.0 --port=8001
