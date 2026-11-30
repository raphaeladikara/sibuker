@echo off
rem Menyalakan server Laravel untuk start-web.bat dan start-dashboard.bat. Jangan dijalankan langsung.
rem Dipanggil dengan:  call scripts\jalankan.bat PORT URL
rem
rem Kenapa ada pengecekan port: kalau port sudah dipegang program lain (misalnya tunnel SSH), "php artisan serve"
rem diam-diam pindah ke port berikutnya, sedangkan browser tetap dibuka ke port lama. Hasilnya yang terbuka aplikasi
rem lain, bukan SIBUKER. Di sini server dipaksa memakai port yang diminta (--tries=0), dan browser baru dibuka setelah
rem SIBUKER benar-benar menjawab di port itu.

set "SRV_PORT=%~1"
set "SRV_URL=%~2"

powershell -NoProfile -Command "$c = Get-NetTCPConnection -State Listen -LocalPort %SRV_PORT% -ErrorAction SilentlyContinue | Select-Object -First 1; if (-not $c) { exit 0 }; $p = Get-CimInstance Win32_Process -Filter ('ProcessId=' + $c.OwningProcess); Write-Host ('[ERROR] Port %SRV_PORT% sudah dipakai program lain: ' + $p.Name + ' (PID ' + $c.OwningProcess + ')'); if ($p.CommandLine) { Write-Host ('        ' + $p.CommandLine) }; exit 1"
if errorlevel 1 (
    echo         Tutup program itu dulu. Kalau itu SIBUKER yang masih jalan di jendela lain, pakai jendela itu saja.
    exit /b 1
)

rem Pembuka browser jalan di background: tunggu sampai halaman SIBUKER menjawab, baru buka.
start "" /b powershell -NoProfile -WindowStyle Hidden -Command "$ok = $false; for ($i = 0; $i -lt 120; $i++) { try { $null = Invoke-WebRequest -UseBasicParsing -TimeoutSec 2 -MaximumRedirection 0 'http://127.0.0.1:%SRV_PORT%/' -ErrorAction Stop; $ok = $true; break } catch { if ($_.Exception.Response) { $ok = $true; break } }; Start-Sleep -Milliseconds 500 }; if ($ok) { Start-Process '%SRV_URL%' }"

php artisan serve --host=127.0.0.1 --port=%SRV_PORT% --tries=0
rem Server berhenti (Ctrl+C / jendela ditutup) bukan kegagalan setup.
exit /b 0
