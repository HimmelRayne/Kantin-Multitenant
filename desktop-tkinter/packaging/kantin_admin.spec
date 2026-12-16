# -*- mode: python ; coding: utf-8 -*-
# PyInstaller spec: menghasilkan dist\KantinAdmin\KantinAdmin.exe (mode folder, tanpa jendela konsol).
# Dijalankan oleh packaging\build-windows.ps1 — jangan dijalankan dari folder lain.
from pathlib import Path

from PyInstaller.utils.hooks import collect_submodules

ROOT = Path(SPECPATH).parent  # folder desktop-tkinter

hiddenimports = (
    collect_submodules("keyring.backends")      # Windows Credential Manager
    + ["websocket", "qrcode.image.pure", "png"]  # websocket-client, QR tanpa Pillow
)

a = Analysis(
    [str(ROOT / "packaging" / "kantin_admin_entry.py")],
    pathex=[str(ROOT)],
    datas=[(str(ROOT / "kantin_desktop" / "assets"), "kantin_desktop/assets")],
    hiddenimports=hiddenimports,
    excludes=["pytest", "PIL", "numpy"],
    noarchive=False,
)
pyz = PYZ(a.pure)

exe = EXE(
    pyz,
    a.scripts,
    [],
    exclude_binaries=True,
    name="KantinAdmin",
    icon=str(ROOT / "packaging" / "kantin.ico"),
    console=False,
    upx=False,
)

coll = COLLECT(exe, a.binaries, a.datas, name="KantinAdmin", upx=False)
