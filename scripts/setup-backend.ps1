# ============================================================================
#  Setup backend Laravel (Windows PowerShell)
#  Menggabungkan kode aplikasi di folder backend/ dengan kerangka Laravel 13 resmi.
#  Jalankan dari folder root proyek:
#     powershell -ExecutionPolicy Bypass -File scripts\setup-backend.ps1
#  Aman dijalankan ulang: file milik proyek tidak pernah ditimpa.
# ============================================================================
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$backend = Join-Path $root 'backend'
$tmp = Join-Path $root '.laravel-skeleton'

function Require-Command($name, $hint) {
    if (-not (Get-Command $name -ErrorAction SilentlyContinue)) {
        throw "Perintah '$name' tidak ditemukan. $hint"
    }
}

Require-Command php 'Pasang PHP 8.3+ (mis. lewat Laragon/XAMPP) dan tambahkan ke PATH.'
Require-Command composer 'Pasang Composer dari https://getcomposer.org'

$phpOk = php -r "echo version_compare(PHP_VERSION, '8.3.0', '>=') ? '1' : '0';"
if ($phpOk -ne '1') { throw 'Laravel 13 membutuhkan PHP 8.3 atau lebih baru.' }

if (-not (Test-Path (Join-Path $backend 'vendor'))) {
    if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }

    Write-Host '==> Mengunduh kerangka Laravel 13...' -ForegroundColor Cyan
    composer create-project laravel/laravel:^13.0 $tmp --no-interaction --prefer-dist
    if ($LASTEXITCODE -ne 0) { throw 'composer create-project gagal.' }

    # Migration users bawaan diganti oleh versi proyek; buang dari kerangka bila namanya berbeda.
    Get-ChildItem (Join-Path $tmp 'database\migrations') -Filter '*create_users_table.php' |
        Where-Object { -not (Test-Path (Join-Path $backend "database\migrations\$($_.Name)")) } |
        Remove-Item -Force

    Write-Host '==> Menyalin kerangka tanpa menimpa file proyek...' -ForegroundColor Cyan
    # /XC /XN /XO = hanya salin file yang belum ada di tujuan
    robocopy $tmp $backend /E /XC /XN /XO /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy gagal (kode $LASTEXITCODE)." }

    Remove-Item $tmp -Recurse -Force
}

Push-Location $backend
try {
    Write-Host '==> Memasang Sanctum, Reverb (WebSocket), dan Web Push...' -ForegroundColor Cyan
    composer require laravel/sanctum laravel/reverb minishlink/web-push --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'composer require gagal.' }

    # .env dari kerangka Laravel (SQLite) diganti .env proyek (MySQL) sekali saja.
    $hasProjectEnv = (Test-Path '.env') -and (Select-String -Path '.env' -Pattern '^KANTIN_TIMEZONE=' -Quiet)
    if (-not $hasProjectEnv) {
        Copy-Item '.env.example' '.env' -Force
        php artisan key:generate --force
    }

    # Reverb: menambah REVERB_* acak ke .env dan mengaktifkan BROADCAST_CONNECTION=reverb.
    if (-not (Select-String -Path '.env' -Pattern '^REVERB_APP_KEY=.+' -Quiet)) {
        Write-Host '==> Menyiapkan Laravel Reverb...' -ForegroundColor Cyan
        php artisan reverb:install --no-interaction
        if ($LASTEXITCODE -ne 0) { Write-Warning 'reverb:install gagal; real-time nonaktif sampai REVERB_* diisi manual (lihat README).' }
    }

    Write-Host '==> Membuat kunci VAPID untuk Web Push...' -ForegroundColor Cyan
    php artisan kantin:vapid
    if ($LASTEXITCODE -ne 0) { Write-Warning 'Kunci VAPID belum dibuat; notifikasi push nonaktif (lihat README).' }

    Write-Host ''
    Write-Host 'Selesai. Langkah berikutnya:' -ForegroundColor Green
    Write-Host '  1. Buat database MySQL:  CREATE DATABASE kantin_multitenant CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
    Write-Host '  2. Sesuaikan DB_USERNAME / DB_PASSWORD di backend\.env'
    Write-Host '  3. cd backend; php artisan migrate --seed'
    Write-Host '  4. php artisan test'
    Write-Host '  5. Jalankan semua proses backend:  powershell -ExecutionPolicy Bypass -File scripts\run-backend.ps1'
}
finally {
    Pop-Location
}
