"""Uji ApiClient terhadap server HTTP lokal sungguhan (tanpa mock pustaka requests)."""

import json
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

import pytest

from kantin_desktop.api import ApiClient, ApiError


class Handler(BaseHTTPRequestHandler):
    calls: list = []

    def log_message(self, *args):  # senyapkan log
        pass

    def _send(self, status, payload=None):
        body = b"" if payload is None else json.dumps(payload).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _record(self):
        length = int(self.headers.get("Content-Length") or 0)
        raw = self.rfile.read(length).decode() if length else ""
        Handler.calls.append({
            "method": self.command, "path": urlparse(self.path).path, "query": parse_qs(urlparse(self.path).query),
            "auth": self.headers.get("Authorization"), "type": self.headers.get("Content-Type"), "body": raw,
        })
        return raw

    def do_GET(self):
        self._record()
        path = urlparse(self.path).path
        if path == "/api/v1/auth/me":
            if self.headers.get("Authorization") != "Bearer rahasia":
                return self._send(401, {"message": "Unauthenticated."})
            return self._send(200, {"data": {"id": 1, "name": "Pengelola"}})
        if path == "/api/v1/admin/orders":
            return self._send(200, {"data": [{"id": 5}]})
        if path == "/api/v1/limit":
            return self._send(429, {"message": "Too Many Attempts."})
        return self._send(404, {"message": "Tidak ditemukan."})

    def do_POST(self):
        raw = self._record()
        path = urlparse(self.path).path
        if path == "/api/v1/auth/login":
            body = json.loads(raw)
            if body["password"] != "benar":
                return self._send(422, {"message": "Login gagal.", "errors": {"username": ["Username atau kata sandi salah."]}})
            return self._send(200, {"token": "rahasia", "user": {"id": 1}})
        if path == "/api/v1/auth/logout":
            return self._send(204)
        if path == "/api/broadcasting/auth":
            fields = parse_qs(raw)
            if fields.get("channel_name") == ["private-tenant.1"]:
                return self._send(200, {"auth": "kunci:tanda-tangan"})
            return self._send(403, {"message": "Forbidden"})
        return self._send(404, {"message": "Tidak ditemukan."})

    def do_PATCH(self):
        raw = self._record()
        return self._send(200, {"data": {"id": 9, **json.loads(raw)}})


@pytest.fixture()
def server():
    Handler.calls = []
    httpd = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
    thread = threading.Thread(target=httpd.serve_forever, daemon=True)
    thread.start()
    yield f"http://127.0.0.1:{httpd.server_address[1]}"
    httpd.shutdown()


def client(base):
    return ApiClient(f"{base}/api/v1", timeout=3, broadcasting_auth_url=f"{base}/api/broadcasting/auth")


def test_login_stores_token_and_sends_bearer(server):
    api = client(server)
    result = api.login("pengelola", "benar")
    assert result["token"] == "rahasia"
    assert api.me()["name"] == "Pengelola"
    assert Handler.calls[-1]["auth"] == "Bearer rahasia"
    assert json.loads(Handler.calls[0]["body"])["device_name"] == "desktop-tkinter"


def test_validation_error_exposes_field_errors(server):
    with pytest.raises(ApiError) as caught:
        client(server).login("pengelola", "salah")
    assert caught.value.status == 422
    assert caught.value.field_errors() == {"username": "Username atau kata sandi salah."}
    assert caught.value.first_message() == "Username atau kata sandi salah."


def test_unauthorized_triggers_callback_only_with_token(server):
    api = client(server)
    hits = []
    api.on_unauthorized = lambda: hits.append(1)
    with pytest.raises(ApiError):
        api.me()  # tanpa token: bukan sesi kedaluwarsa
    assert hits == []
    api.token = "kedaluwarsa"
    with pytest.raises(ApiError) as caught:
        api.me()
    assert caught.value.status == 401
    assert hits == [1]


def test_query_params_skip_empty_values(server):
    assert client(server).orders("active", None) == [{"id": 5}]
    assert Handler.calls[-1]["query"] == {"scope": ["active"]}


def test_rate_limit_message(server):
    with pytest.raises(ApiError) as caught:
        client(server).get("/limit")
    assert caught.value.status == 429
    assert "Terlalu banyak" in caught.value.message


def test_patch_and_logout(server):
    api = client(server)
    api.token = "rahasia"
    assert api.set_menu_availability(9, False) == {"id": 9, "is_available": False}
    api.logout()
    assert api.token is None
    assert Handler.calls[-1]["path"] == "/api/v1/auth/logout"


def test_broadcasting_auth_posts_form(server):
    api = client(server)
    api.token = "rahasia"
    assert api.broadcasting_auth("123.456", "private-tenant.1") == "kunci:tanda-tangan"
    call = Handler.calls[-1]
    assert call["type"].startswith("application/x-www-form-urlencoded")
    assert call["auth"] == "Bearer rahasia"
    with pytest.raises(ApiError) as caught:
        api.broadcasting_auth("123.456", "private-tenant.2")
    assert caught.value.status == 403


def test_connection_error_is_status_zero():
    api = ApiClient("http://127.0.0.1:9/api/v1", timeout=1)
    with pytest.raises(ApiError) as caught:
        api.tenants()
    assert caught.value.status == 0
