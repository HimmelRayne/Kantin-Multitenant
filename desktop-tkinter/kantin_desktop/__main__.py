"""Titik masuk: python -m kantin_desktop (atau KantinAdmin.exe hasil installer)."""

from __future__ import annotations

import logging
import sys
from logging.handlers import RotatingFileHandler


def _setup_logging() -> None:
    from .config import app_data_dir

    handlers: list[logging.Handler] = []
    try:
        log_dir = app_data_dir()
        log_dir.mkdir(parents=True, exist_ok=True)
        handlers.append(RotatingFileHandler(log_dir / "kantin-admin.log", maxBytes=1_000_000, backupCount=3,
                                            encoding="utf-8"))
    except OSError:
        pass
    if sys.stderr is not None:  # .exe tanpa konsol tidak punya stderr
        handlers.append(logging.StreamHandler())
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s",
                        handlers=handlers or [logging.NullHandler()])


def main() -> int:
    _setup_logging()

    try:
        import tkinter  # noqa: F401
    except ImportError:
        print("Tkinter tidak tersedia. Pasang Python dari python.org (opsi 'tcl/tk and IDLE' dicentang).")
        return 1

    from .config import load_config
    from .ui.app import App

    try:
        app = App(load_config())
    except Exception as error:  # noqa: BLE001 - tampilkan ke pengguna, lalu keluar
        logging.exception("Aplikasi gagal dibuka")
        from tkinter import messagebox

        messagebox.showerror("Kantin Admin", f"Aplikasi gagal dibuka:\n{error}\n\nDetail ada di file log "
                                             "%APPDATA%\\KantinAdmin\\kantin-admin.log")
        return 1
    app.mainloop()
    return 0


if __name__ == "__main__":
    sys.exit(main())
