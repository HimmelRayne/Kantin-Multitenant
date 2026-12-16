#!/usr/bin/env bash
# Menjalankan aplikasi desktop admin kantin (Linux/macOS, untuk pengembangan).
set -euo pipefail
cd "$(dirname "$0")"
if [ ! -x .venv/bin/python ]; then
  python3 -m venv .venv
fi
.venv/bin/python -m pip install --disable-pip-version-check -q -r requirements.txt
[ -f config.ini ] || cp config.example.ini config.ini
exec .venv/bin/python -m kantin_desktop
