"""Titik masuk untuk PyInstaller (PyInstaller membutuhkan skrip, bukan `python -m`)."""

import sys

from kantin_desktop.__main__ import main

if __name__ == "__main__":
    sys.exit(main())
