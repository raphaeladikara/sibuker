@echo off
setlocal
title SIBUKER - Dashboard Analitik
cd /d "%~dp0"

rem Menjalankan dashboard Analitik (/admin/analitik) yang membaca data warehouse sibuker_dw.
rem Pakai:  start-dashboard.bat            jalankan dashboard (sibuker_dw diimpor kalau belum ada atau dump-nya berubah)
rem         start-dashboard.bat muat-ulang  timpa sibuker_dw dengan isi database\dw\sibuker_dw.sql
rem Sidik SHA-256 dump yang terakhir diimpor disimpan di storage\app\sibuker_dw.sha256. Kalau dump di repositori
rem berubah (misalnya setelah git pull), sibuker_dw otomatis diimpor ulang supaya dashboard ikut versi terbaru.
rem Port 8001 dipakai supaya bisa jalan bersamaan dengan start-web.bat di port 8000.

set "PORT=8001"
set "URL=http://127.0.0.1:%PORT%/admin/analitik"
set "DW_NAME=sibuker_dw"
set "DW_DUMP=database\dw\sibuker_dw.sql"
set "DW_TANDA=storage\app\sibuker_dw.sha256"

call scripts\siapkan.bat
if errorlevel 1 goto :gagal

echo.
echo === Data warehouse %DW_NAME% ===
set "ADA_DW=1"
%MYSQL% -N -e "SELECT 1 FROM fakta_lamaran LIMIT 1" %DW_NAME% >nul 2>nul
if errorlevel 1 set "ADA_DW=0"

if not exist "%DW_DUMP%" (
    if "%ADA_DW%"=="1" (
        echo %DW_DUMP% tidak ditemukan, %DW_NAME% yang ada dipakai apa adanya.
        goto :dw_siap
    )
    echo [ERROR] %DW_DUMP% tidak ditemukan dan %DW_NAME% belum ada.
    goto :gagal
)

set "HASH_DUMP="
for /f "delims=" %%h in ('powershell -NoProfile -Command "(Get-FileHash -Algorithm SHA256 -LiteralPath '%DW_DUMP%').Hash"') do set "HASH_DUMP=%%h"
set "HASH_LAMA="
if exist "%DW_TANDA%" set /p HASH_LAMA=<"%DW_TANDA%"

if /i "%~1"=="muat-ulang" (
    echo Diminta muat ulang.
    goto :dw_impor
)
if "%ADA_DW%"=="0" goto :dw_impor
if /i "%HASH_DUMP%"=="%HASH_LAMA%" (
    echo %DW_NAME% sudah sesuai dengan %DW_DUMP%.
    goto :dw_siap
)
echo %DW_DUMP% berbeda dengan yang terakhir diimpor, %DW_NAME% diimpor ulang.

:dw_impor
echo Mengimpor %DW_DUMP% ke %DW_NAME%...
%MYSQL% -e "DROP DATABASE IF EXISTS %DW_NAME%; CREATE DATABASE %DW_NAME% CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 goto :gagal
%MYSQL% %DW_NAME% < "%DW_DUMP%"
if errorlevel 1 goto :gagal
if defined HASH_DUMP (>"%DW_TANDA%" echo %HASH_DUMP%)
rem Isi DW kembali ke dump, jadi catatan batch terakhir dari tombol "Jalankan ETL" tidak berlaku lagi.
if exist "storage\app\private\etl_terakhir.txt" del /q "storage\app\private\etl_terakhir.txt"
echo Impor selesai.
:dw_siap

echo.
echo === Menjalankan dashboard ===
echo.
echo   Buka %URL%   (tutup jendela ini untuk menghentikan server)
echo   Masuk sebagai admin@sibuker.test, kata sandi: password
echo   Halaman Performa pelamar: /pencari/performa, masuk sebagai dimas@mail.test
echo.

call scripts\jalankan.bat %PORT% "%URL%"
if errorlevel 1 goto :gagal
goto :eof

:gagal
echo.
echo Setup gagal. Lihat pesan di atas.
pause
exit /b 1
