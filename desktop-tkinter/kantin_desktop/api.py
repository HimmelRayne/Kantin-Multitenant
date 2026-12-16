"""Klien REST API backend Laravel (/api/v1). Aman dipakai dari beberapa thread."""

from __future__ import annotations

import threading
from typing import Any, Callable

import requests

JSON = dict[str, Any]


class ApiError(Exception):
    """Respons non-2xx dari backend, atau backend tidak dapat dihubungi (status 0)."""

    def __init__(self, status: int, message: str, errors: dict[str, Any] | None = None):
        super().__init__(message)
        self.status = status
        self.message = message
        self.errors = errors or {}

    def field_errors(self) -> dict[str, str]:
        """Pesan pertama per field dari error validasi 422."""
        result: dict[str, str] = {}
        for key, messages in self.errors.items():
            result[key] = messages[0] if isinstance(messages, list) and messages else str(messages)
        return result

    def first_message(self) -> str:
        errors = self.field_errors()
        return next(iter(errors.values())) if errors else self.message


class ApiClient:
    def __init__(self, base_url: str, timeout: float = 10.0, broadcasting_auth_url: str | None = None,
                 session_factory: Callable[[], requests.Session] = requests.Session):
        self.base_url = base_url.rstrip("/")
        self.timeout = timeout
        self.broadcasting_auth_url = broadcasting_auth_url
        self.token: str | None = None
        self.on_unauthorized: Callable[[], None] | None = None
        self._session_factory = session_factory
        self._local = threading.local()

    # ------------------------------------------------------------------ dasar
    def _session(self) -> requests.Session:
        session = getattr(self._local, "session", None)
        if session is None:
            session = self._session_factory()
            self._local.session = session
        return session

    def _headers(self) -> dict[str, str]:
        headers = {"Accept": "application/json"}
        if self.token:
            headers["Authorization"] = f"Bearer {self.token}"
        return headers

    def request(self, method: str, path: str, *, json: JSON | None = None, params: JSON | None = None,
                url: str | None = None, data: JSON | None = None) -> JSON | None:
        target = url or f"{self.base_url}{path}"
        sent_token = self.token
        try:
            response = self._session().request(
                method, target, headers=self._headers(), json=json, params=params, data=data, timeout=self.timeout,
            )
        except (requests.ConnectionError, requests.Timeout) as exc:
            raise ApiError(0, "Tidak dapat terhubung ke server. Periksa koneksi dan pastikan backend berjalan.") from exc

        if response.status_code == 204 or not response.content:
            if response.ok:
                return None
            payload: JSON = {}
        else:
            try:
                payload = response.json()
            except ValueError:
                payload = {}

        if not response.ok:
            if response.status_code == 401 and sent_token and self.on_unauthorized:
                self.on_unauthorized()
            if response.status_code == 429:
                message = "Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi."
            else:
                message = payload.get("message") or f"Terjadi kesalahan ({response.status_code})."
            raise ApiError(response.status_code, message, payload.get("errors"))

        return payload

    def get(self, path: str, **params: Any) -> JSON:
        clean = {k: v for k, v in params.items() if v not in (None, "")}
        return self.request("GET", path, params=clean or None) or {}

    def post(self, path: str, body: JSON | None = None) -> JSON | None:
        return self.request("POST", path, json=body or {})

    def patch(self, path: str, body: JSON) -> JSON | None:
        return self.request("PATCH", path, json=body)

    def delete(self, path: str) -> None:
        self.request("DELETE", path)

    # ------------------------------------------------------------- autentikasi
    def login(self, username: str, password: str) -> JSON:
        result = self.post("/auth/login", {"username": username, "password": password, "device_name": "desktop-tkinter"}) or {}
        self.token = result.get("token")
        return result

    def me(self) -> JSON:
        return self.get("/auth/me")["data"]

    def logout(self) -> None:
        try:
            self.post("/auth/logout")
        finally:
            self.token = None

    # ------------------------------------------------------- data operasional
    def public_config(self) -> JSON:
        return self.get("/public/config")["data"]

    def tenants(self) -> list[JSON]:
        return self.get("/admin/tenants")["data"]

    def create_tenant(self, data: JSON) -> JSON:
        return self.post("/admin/tenants", data)["data"]

    def update_tenant(self, tenant_id: int, data: JSON) -> JSON:
        return self.patch(f"/admin/tenants/{tenant_id}", data)["data"]

    def tenant_menus(self, tenant_id: int) -> list[JSON]:
        return self.get(f"/admin/tenants/{tenant_id}/menus")["data"]

    def create_menu(self, tenant_id: int, data: JSON) -> JSON:
        return self.post(f"/admin/tenants/{tenant_id}/menus", data)["data"]

    def update_menu(self, menu_id: int, data: JSON) -> JSON:
        return self.patch(f"/admin/menus/{menu_id}", data)["data"]

    def set_menu_availability(self, menu_id: int, available: bool) -> JSON:
        return self.patch(f"/admin/menus/{menu_id}/availability", {"is_available": available})["data"]

    def delete_menu(self, menu_id: int) -> None:
        self.delete(f"/admin/menus/{menu_id}")

    def users(self) -> list[JSON]:
        return self.get("/admin/users")["data"]

    def create_user(self, data: JSON) -> JSON:
        return self.post("/admin/users", data)["data"]

    def update_user(self, user_id: int, data: JSON) -> JSON:
        return self.patch(f"/admin/users/{user_id}", data)["data"]

    def orders(self, scope: str = "active", tenant_id: int | None = None) -> list[JSON]:
        return self.get("/admin/orders", scope=scope, tenant_id=tenant_id)["data"]

    def set_order_status(self, order_id: int, status: str) -> JSON:
        return self.patch(f"/admin/orders/{order_id}/status", {"status": status})["data"]

    def tables(self) -> JSON:
        return self.get("/admin/tables")

    def create_table(self, data: JSON) -> JSON:
        return self.post("/admin/tables", data)["data"]

    def update_table(self, table_id: int, data: JSON) -> JSON:
        return self.patch(f"/admin/tables/{table_id}", data)["data"]

    def regenerate_table_qr(self, table_id: int) -> JSON:
        return self.post(f"/admin/tables/{table_id}/regenerate-qr")["data"]

    def payments(self, *, status: str | None = None, tenant_id: int | None = None, date: str | None = None) -> list[JSON]:
        return self.get("/admin/payments", status=status, tenant_id=tenant_id, date=date)["data"]

    def check_payment(self, payment_id: int) -> JSON:
        return self.post(f"/admin/payments/{payment_id}/check")["data"]

    # ------------------------------------------------------------ laporan
    def reports(self, date_from: str, date_to: str, tenant_id: int | None = None) -> JSON:
        return self.get("/admin/reports", **{"from": date_from, "to": date_to, "tenant_id": tenant_id})["data"]

    def export_report(self, date_from: str, date_to: str, tenant_id: int | None = None, kind: str = "tenant") -> bytes:
        """Unduh CSV laporan (byte apa adanya, sudah UTF-8 dengan BOM untuk Excel)."""
        params = {"from": date_from, "to": date_to, "tenant_id": tenant_id, "type": kind}
        params = {key: value for key, value in params.items() if value is not None}
        sent_token = self.token
        try:
            response = self._session().get(f"{self.base_url}/admin/reports/export", headers=self._headers(),
                                           params=params, timeout=max(self.timeout, 30))
        except (requests.ConnectionError, requests.Timeout) as exc:
            raise ApiError(0, "Tidak dapat terhubung ke server. Periksa koneksi dan pastikan backend berjalan.") from exc
        if not response.ok:
            try:
                payload = response.json()
            except ValueError:
                payload = {}
            if response.status_code == 401 and sent_token and self.on_unauthorized:
                self.on_unauthorized()
            raise ApiError(response.status_code, payload.get("message") or f"Terjadi kesalahan ({response.status_code}).",
                           payload.get("errors"))
        return response.content

    # ----------------------------------------------------------- WebSocket
    def broadcasting_auth(self, socket_id: str, channel_name: str) -> str:
        """Tanda tangan langganan kanal privat dari POST /api/broadcasting/auth."""
        if not self.broadcasting_auth_url:
            raise ApiError(0, "URL otorisasi WebSocket belum diatur.")
        result = self.request(
            "POST", "", url=self.broadcasting_auth_url, data={"socket_id": socket_id, "channel_name": channel_name},
        ) or {}
        auth = result.get("auth")
        if not auth:
            raise ApiError(403, "Otorisasi kanal ditolak.")
        return auth
