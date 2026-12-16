<#
.SYNOPSIS
  Membangun KantinAdmin.exe (PyInstaller) dan installer KantinAdmin-Setup-<versi>.exe (Inno Setup 6).

.DESCRIPTION
  Jalankan di Windows 10/11 dari folder desktop-tkinter:
      powershell -ExecutionPolicy Bypass -File packaging\build-windows.ps1
  Butuh: Python 3.10+ (python.org) dan, untuk installer, Inno Setup 6 (https://jrsoftware.org/isdl.php).
  Tanpa Inno Setup, hasilnya tetap folder dist\KantinAdmin yang bisa disalin ke komputer lain.
#>
param([switch]$SkipTests)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$version = (Select-String -Path 'kantin_desktop\__init__.py' -Pattern '__version__ = "(.+)"').Matches[0].Groups[1].Value
Write-Host "==> Kantin Admin $version" -ForegroundColor Cyan

if (-not (Test-Path '.venv-build\Scripts\python.exe')) {
    Write-Host '==> Membuat virtualenv build (.venv-build)...' -ForegroundColor Cyan
    py -3 -m venv .venv-build 2>$null
    if ($LASTEXITCODE -ne 0) { python -m venv .venv-build }
}
$py = Join-Path $root '.venv-build\Scripts\python.exe'

& $py -m pip install --disable-pip-version-check -q -r requirements-dev.txt "pyinstaller>=6.10,<7"
if ($LASTEXITCODE -ne 0) { throw 'pip install gagal.' }

if (-not $SkipTests) {
    Write-Host '==> Menjalankan pengujian...' -ForegroundColor Cyan
    & $py -m pytest -q
    if ($LASTEXITCODE -ne 0) { throw 'Pengujian gagal; build dibatalkan.' }
}

Write-Host '==> PyInstaller...' -ForegroundColor Cyan
& $py -m PyInstaller --noconfirm --clean --distpath dist --workpath build packaging\kantin_admin.spec
if ($LASTEXITCODE -ne 0) { throw 'PyInstaller gagal.' }
Copy-Item 'config.example.ini' 'dist\KantinAdmin\config.example.ini' -Force

$iscc = @(
    (Get-Command iscc.exe -ErrorAction SilentlyContinue).Source,
    "${env:ProgramFiles(x86)}\Inno Setup 6\ISCC.exe",
    "$env:ProgramFiles\Inno Setup 6\ISCC.exe",
    "$env:LOCALAPPDATA\Programs\Inno Setup 6\ISCC.exe"
) | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1

if ($iscc) {
    Write-Host '==> Inno Setup...' -ForegroundColor Cyan
    & $iscc "/DAppVersion=$version" packaging\installer.iss
    if ($LASTEXITCODE -ne 0) { throw 'Inno Setup gagal.' }
    Write-Host ''
    Write-Host "Selesai: dist\installer\KantinAdmin-Setup-$version.exe" -ForegroundColor Green
} else {
    Write-Warning 'Inno Setup 6 tidak ditemukan; installer tidak dibuat.'
    Write-Host 'Folder siap pakai: dist\KantinAdmin (jalankan KantinAdmin.exe).' -ForegroundColor Green
}
