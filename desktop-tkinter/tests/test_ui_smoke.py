"""Menjalankan ui_harness.py di proses terpisah agar tkinter tiruan tidak bercampur
dengan tkinter asli (bila terpasang)."""

import subprocess
import sys
from pathlib import Path


def test_ui_smoke_with_fake_tkinter():
    harness = Path(__file__).with_name("ui_harness.py")
    result = subprocess.run([sys.executable, str(harness)], capture_output=True, text=True, timeout=120)
    assert result.returncode == 0, result.stdout + result.stderr
    assert "UI OK" in result.stdout
