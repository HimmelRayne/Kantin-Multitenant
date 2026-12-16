"""Konfigurasi aplikasi.

Urutan prioritas alamat server:
  1. variabel lingkungan KANTIN_API_URL
  2. config.ini pertama yang ditemukan:
     a. %APPDATA%\\KantinAdmin\\config.ini  (diubah lewat "Pengaturan server" di halaman login)
     b. folder kerja saat ini
     c. folder program (.exe hasil installer)
     d. folder proyek (mode pengembangan)
  3. nilai bawaan http://localhost:8000/api/v1
"""

from __future__ import annotations

import configparser
import os
import sys
from dataclasses import dataclass
from pathlib import Path
from urllib.parse import urlparse

DEFAULT_API_URL = "http://localhost:8000/api/v1"
APP_DIR_NAME = "KantinAdmin"


@dataclass(frozen=True)
class AppConfig:
    api_url: str = DEFAULT_API_URL
    timeout: float = 10.0

    @property
    def broadcasting_auth_url(self) -> str:
        """http://host:8000/api/v1 -> http://host:8000/api/broadcasting/auth"""
        base = self.api_url
        if base.endswith("/v1"):
            base = base[: -len("/v1")]
        return f"{base}/broadcasting/auth"


def app_data_dir(environ: dict[str, str] | None = None) -> Path:
    env = os.environ if environ is None else environ
    base = env.get("APPDATA") or str(Path.home() / ".config")
    return Path(base) / APP_DIR_NAME


def user_config_path(environ: dict[str, str] | None = None) -> Path:
    return app_data_dir(environ) / "config.ini"


def _default_ini_paths() -> list[Path]:
    paths = [user_config_path(), Path.cwd() / "config.ini"]
    if getattr(sys, "frozen", False):
        paths.append(Path(sys.executable).resolve().parent / "config.ini")
    paths.append(Path(__file__).resolve().parent.parent / "config.ini")
    return paths


def normalize_api_url(value: str) -> str:
    """Rapikan & validasi alamat API. Melempar ValueError berbahasa Indonesia."""
    url = value.strip()
    if url and "://" not in url:
        url = f"http://{url}"
    url = url.rstrip("/") if not url.endswith("://") else url
    parsed = urlparse(url)
    if parsed.scheme not in ("http", "https") or not parsed.hostname:
        raise ValueError("Alamat harus diawali http:// atau https://, mis. http://192.168.1.10:8000/api/v1")
    if not parsed.path.rstrip("/").endswith("/api/v1"):
        url = f"{url}/api/v1" if parsed.path in ("", "/") else url
    return url


def load_config(path: str | os.PathLike[str] | None = None, environ: dict[str, str] | None = None) -> AppConfig:
    env = os.environ if environ is None else environ
    parser = configparser.ConfigParser()
    candidates = [Path(path)] if path else _default_ini_paths()
    for candidate in candidates:
        if candidate.is_file():
            parser.read(candidate, encoding="utf-8")
            break

    api_url = env.get("KANTIN_API_URL") or parser.get("server", "api_url", fallback=DEFAULT_API_URL)
    try:
        timeout = float(parser.get("server", "timeout", fallback="10"))
    except ValueError:
        timeout = 10.0

    return AppConfig(api_url=api_url.strip().rstrip("/"), timeout=max(1.0, timeout))


def save_user_config(config: AppConfig, path: str | os.PathLike[str] | None = None) -> Path:
    target = Path(path) if path else user_config_path()
    target.parent.mkdir(parents=True, exist_ok=True)
    parser = configparser.ConfigParser()
    parser["server"] = {"api_url": config.api_url, "timeout": f"{config.timeout:g}"}
    with open(target, "w", encoding="utf-8") as handle:
        handle.write("# Dibuat oleh Kantin Admin (Pengaturan server di halaman login)\n")
        parser.write(handle)
    return target
