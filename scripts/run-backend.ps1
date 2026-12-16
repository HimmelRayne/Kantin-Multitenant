# ============================================================================
#  Menjalankan semua proses backend untuk pengembangan (Windows).
#  Membuka 4 jendela: API, WebSocket (Reverb), antrean job (Web Push), penjadwal.
#  Jalankan dari folder root proyek:
#     powershell -ExecutionPolicy Bypass -File scripts\run-backend.ps1
#  Tambahkan -Lan agar API & WebSocket bisa diakses HP di Wi-Fi yang sama.
# ============================================================================
param([switch]$Lan)

$backend = Join-Path (Split-Path -Parent $PSScriptRoot) 'backend'
$hostArg = if ($Lan) { '--host=0.0.0.0' } else { '--host=127.0.0.1' }

$processes = @(
    @{ Title = 'Kantin API';       Command = "php artisan serve $hostArg --port=8000" },
    @{ Title = 'Kantin WebSocket'; Command = 'php artisan reverb:start --host=0.0.0.0 --port=8080' },
    @{ Title = 'Kantin Antrean';   Command = 'php artisan queue:work --tries=3' },
    @{ Title = 'Kantin Penjadwal'; Command = 'php artisan schedule:work' }
)

foreach ($p in $processes) {
    Start-Process powershell -WorkingDirectory $backend -ArgumentList @(
        '-NoExit', '-Command', "`$Host.UI.RawUI.WindowTitle = '$($p.Title)'; $($p.Command)"
    )
}

Write-Host 'Empat jendela backend dibuka. Tutup jendelanya untuk menghentikan.' -ForegroundColor Green
Write-Host '  API       : http://localhost:8000/api/v1/health'
Write-Host '  WebSocket : ws://localhost:8080'
