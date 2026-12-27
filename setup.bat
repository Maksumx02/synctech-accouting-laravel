@echo off
setlocal enabledelayedexpansion
cd /d "%~dp0"

set "PHP_DIR="
where php >nul 2>nul && for /f "delims=" %%I in ('where php') do set "PHP_DIR=%%~dpI"
if not defined PHP_DIR (
    for /d %%D in ("%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.*") do (
        if exist "%%~D\php.exe" set "PHP_DIR=%%~D"
    )
)
if not defined PHP_DIR (
    echo [ERROR] PHP 8.3+ tidak ditemukan. Instal via winget: winget install PHP.PHP.8.3
    pause
    exit /b 1
)
set "PATH=%PHP_DIR%;%PATH%"

if not exist ".env" copy ".env.example" ".env"

echo [1/5] Composer install...
call composer install --no-interaction
if errorlevel 1 exit /b 1

echo [2/5] Generate APP_KEY (jika kosong)...
php artisan key:generate --ansi --force

echo [3/5] Migrasi & Seeding database...
php artisan migrate --seed --force
if errorlevel 1 exit /b 1

echo [4/5] Install & build frontend (Tailwind + Alpine)...
call npm install --no-audit --no-fund
call npm run build
if errorlevel 1 exit /b 1

echo [5/5] Selesai! Jalankan run.bat untuk membuka aplikasi di port 8001.
pause
