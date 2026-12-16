@echo off
rem Menjalankan aplikasi desktop admin kantin (Windows).
rem Pertama kali: membuat virtualenv .venv dan memasang paket dari requirements.txt.
cd /d "%~dp0"

if not exist ".venv\Scripts\python.exe" (
    echo Membuat virtualenv .venv ...
    py -3 -m venv .venv 2>nul || python -m venv .venv
    if errorlevel 1 (
        echo Python 3.10+ belum terpasang. Unduh dari https://www.python.org/downloads/
        pause
        exit /b 1
    )
)

call ".venv\Scripts\activate.bat"
python -m pip install --disable-pip-version-check -q -r requirements.txt
if errorlevel 1 (
    echo Gagal memasang paket. Periksa koneksi internet.
    pause
    exit /b 1
)

if not exist "config.ini" copy "config.example.ini" "config.ini" >nul

python -m kantin_desktop
if errorlevel 1 pause
