"""Penyimpanan token login.

Memakai `keyring` (Windows Credential Manager) agar token tidak tersimpan sebagai
teks biasa di disk. Bila keyring tidak tersedia, token hanya disimpan di memori
(staf perlu login ulang setiap aplikasi dibuka).
"""

from __future__ import annotations

import logging

log = logging.getLogger(__name__)

SERVICE = "kantin-desktop"
ACCOUNT = "api-token"


class TokenStore:
    def __init__(self, backend=None):
        self._memory: str | None = None
        if backend is not None:
            self._keyring = backend
        else:
            try:
                import keyring  # type: ignore

                self._keyring = keyring
            except Exception:  # pragma: no cover - tergantung lingkungan
                self._keyring = None
                log.warning("Modul keyring tidak tersedia; token hanya disimpan di memori.")

    @property
    def persistent(self) -> bool:
        return self._keyring is not None

    def get(self) -> str | None:
        if self._keyring is not None:
            try:
                return self._keyring.get_password(SERVICE, ACCOUNT)
            except Exception as exc:  # pragma: no cover
                log.warning("Gagal membaca token dari keyring: %s", exc)
        return self._memory

    def set(self, token: str) -> None:
        self._memory = token
        if self._keyring is not None:
            try:
                self._keyring.set_password(SERVICE, ACCOUNT, token)
            except Exception as exc:  # pragma: no cover
                log.warning("Gagal menyimpan token ke keyring: %s", exc)

    def clear(self) -> None:
        self._memory = None
        if self._keyring is not None:
            try:
                self._keyring.delete_password(SERVICE, ACCOUNT)
            except Exception:
                pass  # token memang belum ada
