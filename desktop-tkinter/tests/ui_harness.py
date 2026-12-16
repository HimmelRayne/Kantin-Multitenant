"""Uji asap UI Tkinter dengan tkinter tiruan (tests/fake_tk). Dijalankan oleh test_ui_smoke.py.

Menelusuri alur utama kedua peran: login, semua halaman, form tambah/ubah, validasi 422,
aksi antrean, event real-time, logout, dan sesi kedaluwarsa. Gagal bila ada exception
yang tercatat di log atau opsi widget yang tidak valid.
"""

from __future__ import annotations

import copy
import logging
import sys
import threading
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent / "fake_tk"))
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import tkinter as tk  # noqa: E402  (tiruan)
from tkinter import filedialog, messagebox  # noqa: E402

assert hasattr(tk.Tk, "advance"), "harus memakai tkinter tiruan"

import json  # noqa: E402

from kantin_desktop import realtime as realtime_module  # noqa: E402
from kantin_desktop.api import ApiError  # noqa: E402
from kantin_desktop.config import AppConfig  # noqa: E402
from kantin_desktop.token_store import TokenStore  # noqa: E402
from kantin_desktop.ui import app as app_module  # noqa: E402
from kantin_desktop.ui.pages import tables as tables_page  # noqa: E402

PNG = b"\x89PNG\r\n\x1a\nfake"
NOW = "2026-12-07T03:00:00+00:00"


class Errors(logging.Handler):
    def __init__(self):
        super().__init__(logging.WARNING)
        self.records = []

    def emit(self, record):
        if record.levelno >= logging.ERROR:
            self.records.append(self.format(record))


def tenant(i, **extra):
    return {"id": i, "code": f"T0{i}", "name": f"Tenant {i}", "slug": f"tenant-{i}", "description": None,
            "is_active": True, "busy_threshold": 5, "full_threshold": 10, "default_estimate_minutes": 10,
            "menus_count": 3, "load": {"status": "LANCAR", "active_orders": 1, "estimated_minutes": 10},
            "payment": {"provider": None, "merchant_id": None, "has_credentials": False}, **extra}


def order(i, status, **extra):
    return {"id": i, "order_number": f"A-{i:03d}", "tenant": {"id": 1, "code": "T01", "name": "Tenant 1"},
            "type": "DINE_IN", "effective_type": "DINE_IN", "table": {"id": 1, "number": "A01"}, "status": status,
            "total_amount": 30000, "estimated_minutes": 10,
            "items": [{"id": i * 10, "menu_id": 1, "menu_name": "Nasi Goreng", "unit_price": 15000, "quantity": 2,
                       "note": "Pedas" if i % 2 else None, "subtotal": 30000}],
            "created_at": NOW, "paid_at": NOW, "cooking_started_at": None, "ready_at": None, "completed_at": None,
            "late_at": None, "is_late": False, **extra}


class FakeApi:
    def __init__(self):
        self.token = None
        self.on_unauthorized = None
        self.calls = []
        self.fail_next: dict[str, ApiError] = {}
        self.role = "PENGELOLA"
        self.tenant_list = [tenant(1), tenant(2, is_active=False, payment={"provider": "sandbox", "merchant_id": "M1",
                                                                            "has_credentials": True})]
        self.menu_list = [{"id": 1, "tenant_id": 1, "name": "Nasi Goreng", "description": "Telur", "price": 15000,
                           "is_available": True},
                          {"id": 2, "tenant_id": 1, "name": "Es Teh", "description": None, "price": 5000,
                           "is_available": False}]
        self.order_list = [order(1, "DIBAYAR"), order(2, "DIMASAK", type="TAKEAWAY", table=None, is_late=True),
                           order(3, "SIAP_DIAMBIL", table=None)]

    def _call(self, name, *args):
        self.calls.append((name, args))
        if name in self.fail_next:
            raise self.fail_next.pop(name)

    def user(self):
        if self.role == "PENGELOLA":
            return {"id": 1, "name": "Pengelola", "username": "pengelola", "role": "PENGELOLA",
                    "role_label": "Pengelola Kantin", "is_active": True, "tenant": None}
        return {"id": 2, "name": "Staf T01", "username": "staf.t01", "role": "STAF_TENANT",
                "role_label": "Staf Tenant", "is_active": True, "tenant": {"id": 1, "code": "T01", "name": "Tenant 1"}}

    def login(self, username, password):
        self._call("login", username)
        if password != "benar":
            raise ApiError(422, "Login gagal.", {"username": ["Username atau kata sandi salah."]})
        self.token = "tok"
        return {"token": "tok", "user": self.user()}

    def me(self):
        self._call("me")
        return self.user()

    def logout(self):
        self._call("logout")
        self.token = None

    def public_config(self):
        self._call("public_config")
        return {"payment": {"provider": "sandbox", "sandbox": True},
                "realtime": {"key": "k", "host": "localhost", "port": 8080, "scheme": "http"},
                "push": {"vapid_public_key": None}, "customer_url": "http://localhost:5174"}

    def tenants(self):
        self._call("tenants")
        return copy.deepcopy(self.tenant_list if self.role == "PENGELOLA" else self.tenant_list[:1])

    def create_tenant(self, data):
        self._call("create_tenant", data)
        return tenant(9, **{k: v for k, v in data.items() if k in ("code", "name")})

    def update_tenant(self, tenant_id, data):
        self._call("update_tenant", tenant_id, data)
        return tenant(tenant_id, **{k: v for k, v in data.items() if k in ("name", "is_active")})

    def tenant_menus(self, tenant_id):
        self._call("tenant_menus", tenant_id)
        return copy.deepcopy(self.menu_list)

    def create_menu(self, tenant_id, data):
        self._call("create_menu", tenant_id, data)
        return {"id": 3, "tenant_id": tenant_id, **data}

    def update_menu(self, menu_id, data):
        self._call("update_menu", menu_id, data)
        return {"id": menu_id, "tenant_id": 1, **data}

    def set_menu_availability(self, menu_id, available):
        self._call("set_menu_availability", menu_id, available)
        return {**self.menu_list[0], "is_available": available}

    def delete_menu(self, menu_id):
        self._call("delete_menu", menu_id)

    def users(self):
        self._call("users")
        return [{"id": 5, "name": "Staf", "username": "staf.t01", "role": "STAF_TENANT", "role_label": "Staf Tenant",
                 "is_active": True, "tenant": {"id": 1, "code": "T01", "name": "Tenant 1"}, "last_login_at": NOW},
                {"id": 6, "name": "Staf 2", "username": "staf.t02", "role": "STAF_TENANT", "role_label": "Staf Tenant",
                 "is_active": False, "tenant": None, "last_login_at": None}]

    def create_user(self, data):
        self._call("create_user", data)
        return {"id": 7, "username": data["username"], "is_active": True}

    def update_user(self, user_id, data):
        self._call("update_user", user_id, data)
        return {"id": user_id, "username": "staf.t01", "is_active": data.get("is_active", True)}

    def orders(self, scope="active", tenant_id=None):
        self._call("orders", scope)
        return copy.deepcopy(self.order_list)

    def set_order_status(self, order_id, status):
        self._call("set_order_status", order_id, status)
        return order(order_id, status)

    def tables(self):
        self._call("tables")
        return {"data": [{"id": 1, "number": "A01", "is_active": True, "qr_token": "aaa",
                          "qr_url": "http://localhost:5174/meja/aaa"},
                         {"id": 2, "number": "A02", "is_active": False, "qr_token": "bbb",
                          "qr_url": "http://localhost:5174/meja/bbb"}],
                "meta": {"catalog_url": "http://localhost:5174"}}

    def create_table(self, data):
        self._call("create_table", data)
        return {"id": 3, "qr_url": "x", **data}

    def update_table(self, table_id, data):
        self._call("update_table", table_id, data)
        return {"id": table_id, "qr_url": "x", **data}

    def regenerate_table_qr(self, table_id):
        self._call("regenerate_table_qr", table_id)
        return {"id": table_id, "number": "A01", "is_active": True, "qr_url": "x"}

    def payments(self, status=None, tenant_id=None, date=None):
        self._call("payments", status, tenant_id, date)
        base = {"provider": "sandbox", "provider_reference": "SBX-1", "failure_reason": None,
                "tenant": {"id": 1, "code": "T01", "name": "Tenant 1"}, "created_at": NOW, "expires_at": NOW}
        return [{**base, "id": 1, "reference": "KNT-A-001-20261207-ABC123", "amount": 30000, "status": "BERHASIL",
                 "order": {"id": 1, "order_number": "A-001", "status": "DIBAYAR"}, "needs_refund": False, "paid_at": NOW},
                {**base, "id": 2, "reference": "KNT-A-002-20261207-DEF456", "amount": 15000, "status": "PENDING",
                 "order": {"id": 2, "order_number": "A-002", "status": "MENUNGGU_BAYAR"}, "needs_refund": False,
                 "paid_at": None},
                {**base, "id": 3, "reference": "KNT-A-003-20261207-GHI789", "amount": 15000, "status": "BERHASIL",
                 "order": {"id": 3, "order_number": "A-003", "status": "KEDALUWARSA"}, "needs_refund": True,
                 "paid_at": NOW}]

    def check_payment(self, payment_id):
        self._call("check_payment", payment_id)
        return {"id": payment_id, "reference": "KNT-A-002", "status": "KEDALUWARSA"}

    def reports(self, date_from, date_to, tenant_id=None):
        self._call("reports", date_from, date_to, tenant_id)
        hourly = [0] * 24
        hourly[10], hourly[12] = 4, 1
        metrics = {"total_orders": 7, "paid_orders": 5, "completed_orders": 3, "cancelled_orders": 0,
                   "expired_orders": 2, "total_revenue": 87000, "average_order_value": 17400, "processed_orders": 4,
                   "avg_processing_seconds": 700, "median_processing_seconds": 600, "busiest_hour": 10,
                   "hourly_orders": hourly}
        empty = {**metrics, "total_orders": 0, "paid_orders": 0, "total_revenue": 0, "avg_processing_seconds": None,
                 "median_processing_seconds": None, "busiest_hour": None, "hourly_orders": [0] * 24}
        return {"period": {"from": date_from, "to": date_to, "days": 2, "timezone": "Asia/Jakarta"},
                "totals": metrics,
                "tenants": [{"tenant": {"id": 1, "code": "T01", "name": "Tenant 1", "is_active": True}, **metrics},
                            {"tenant": {"id": 2, "code": "T02", "name": "Tenant 2", "is_active": False}, **empty}],
                "daily": [{"date": date_from, **empty}] + ([{"date": date_to, **metrics}] if date_to != date_from else []),
                "tenant_daily": []}

    def export_report(self, date_from, date_to, tenant_id=None, kind="tenant"):
        self._call("export_report", date_from, date_to, tenant_id, kind)
        return "\ufeffKode;Tenant\n".encode()

    def broadcasting_auth(self, socket_id, channel):
        return "k:sig"


class FakeKeyring:
    def __init__(self):
        self.value = None

    def get_password(self, *a):
        return self.value

    def set_password(self, *a):
        self.value = a[-1]

    def delete_password(self, *a):
        self.value = None


class FakeSocket:
    """Server Reverb tiruan: kirim connection_established lalu diam."""

    opened: list = []

    def __init__(self):
        self.incoming = [json.dumps({"event": "pusher:connection_established",
                                     "data": json.dumps({"socket_id": "1.1", "activity_timeout": 30})})]
        self.sent = []
        self.closed = False
        FakeSocket.opened.append(self)

    def recv(self):
        if self.closed:
            raise ConnectionError("ditutup")
        if self.incoming:
            return self.incoming.pop(0)
        time.sleep(0.01)
        raise TimeoutError()

    def send(self, data):
        self.sent.append(json.loads(data))

    def settimeout(self, timeout):
        pass

    def close(self):
        self.closed = True


def wait_state(app, state):
    for _ in range(100):
        pump(app, 50)
        if app.realtime_state == state:
            return
        time.sleep(0.01)
    raise AssertionError(f"status real-time {app.realtime_state!r}, diharapkan {state!r}")


def pump(app, ms=300):
    for _ in range(max(1, ms // 50)):
        for thread in threading.enumerate():
            if thread is not threading.main_thread() and thread.name != "realtime":
                thread.join(2)
        app.advance(50)


def find(widget, kind, predicate=lambda w: True):
    result = []
    stack = [widget]
    while stack:
        current = stack.pop()
        for child in current.winfo_children():
            if type(child).__name__ == kind and predicate(child):
                result.append(child)
            stack.append(child)
    return result


def button(widget, text):
    matches = find(widget, "Button", lambda b: b._options.get("text") == text)
    assert matches, f"tombol {text!r} tidak ditemukan"
    return matches[0]


def dialog(app):
    from kantin_desktop.ui.widgets import FormDialog

    dialogs = [w for w in app.winfo_children() if isinstance(w, FormDialog)]
    assert len(dialogs) == 1, f"harus ada tepat satu dialog, ada {len(dialogs)}"
    return dialogs[0]


def fill_and_submit(app, values, expect_close=True):
    form = dialog(app)
    for name, value in values.items():
        form.vars[name].set(value)
    form._submit()
    pump(app)
    assert (not form.winfo_exists()) == expect_close, "status dialog setelah simpan tidak sesuai"
    return form


def labels_text(widget):
    return " | ".join(str(label._options.get("text", "")) for label in find(widget, "Label"))


def main():
    import os
    import tempfile

    appdata = Path(tempfile.mkdtemp(prefix="kantin-appdata-"))
    os.environ["APPDATA"] = str(appdata)  # config.ini pengguna & log uji tidak menyentuh profil asli
    errors = Errors()
    logging.getLogger().addHandler(errors)
    logging.getLogger().setLevel(logging.INFO)

    tables_page.qr_available = lambda: True
    tables_page.make_qr_png = lambda data, box_size=8, border=2: PNG
    tables_page.build_print_html = lambda catalog, tables: "<html></html>"
    opened = []
    tables_page.webbrowser.open = opened.append

    realtime_module._default_connect = lambda url: FakeSocket()
    api = FakeApi()
    keyring = FakeKeyring()
    app = app_module.App(AppConfig(), api=api, token_store=TokenStore(backend=keyring))
    pump(app)

    # ---------------- login pengelola (gagal lalu berhasil)
    from kantin_desktop.ui.login import LoginView
    from kantin_desktop.ui.shell import Shell

    login = app._view
    assert isinstance(login, LoginView)

    # Pengaturan server (installer: alamat backend diubah dari halaman login)
    from kantin_desktop import api as api_module

    button(login, "Pengaturan server").invoke()
    form = fill_and_submit(app, {"api_url": "ftp://server"}, expect_close=False)
    assert "http://" in form.form_error._options["text"]
    real_get = api_module.ApiClient.get
    health_calls = []

    def fake_health(self, path, **params):
        health_calls.append((self.base_url, path))
        if "10.9.9.9" in self.base_url:
            raise ApiError(0, "Tidak dapat terhubung ke server.")
        return {"status": "ok"}

    api_module.ApiClient.get = fake_health
    try:
        fill_and_submit(app, {"api_url": "10.9.9.9:8000"}, expect_close=False)
        assert "tidak menjawab" in form.form_error._options["text"]
        fill_and_submit(app, {"api_url": "192.168.1.50:8000"})
    finally:
        api_module.ApiClient.get = real_get
    assert health_calls[-1] == ("http://192.168.1.50:8000/api/v1", "/health")
    assert app.config_data.api_url == "http://192.168.1.50:8000/api/v1"
    assert api.base_url == "http://192.168.1.50:8000/api/v1"
    assert api.broadcasting_auth_url == "http://192.168.1.50:8000/api/broadcasting/auth"
    assert "192.168.1.50" in (appdata / "KantinAdmin" / "config.ini").read_text(encoding="utf-8")
    assert "192.168.1.50" in login.server_label._options["text"]

    login.submit()
    assert "wajib diisi" in login.error._options["text"]
    login.username.set("pengelola")
    login.password.set("salah")
    app._global_bindings["<Return>"](None)
    pump(app)
    assert "salah" in login.error._options["text"], login.error._options
    login.password.set("benar")
    login.submit()
    pump(app)
    shell = app._view
    assert isinstance(shell, Shell), type(shell)
    assert keyring.value == "tok"
    wait_state(app, "connected")
    assert "tersambung" in shell.realtime_label._options["text"]
    socket = FakeSocket.opened[-1]
    assert socket.sent == [{"event": "pusher:subscribe", "data": {"channel": "tenant-load"}}], socket.sent
    assert [i[0] for i in shell.items] == ["dashboard", "menus", "tenants", "users", "tables", "payments", "reports"]
    assert all(item[3] is not None for item in shell.items), "semua halaman harus sudah dibangun"

    # ---------------- dashboard
    page = shell.page
    assert page.card_tenants.value_label._options["text"] == "1 / 2"
    app._dispatch("tenant.load", {"tenant_id": 1, "load": {"status": "PENUH", "active_orders": 12, "estimated_minutes": 25}})
    assert page.card_full.value_label._options["text"] == "1"
    assert page.table.tree.item("1")["tags"] == ("PENUH",)
    app.advance(16000)  # timer pertama dijadwalkan saat masih menyambung (15 dtk)
    pump(app)
    before = sum(1 for c in api.calls if c[0] == "tenants")
    app.advance(16000)
    pump(app)
    assert sum(1 for c in api.calls if c[0] == "tenants") == before  # tersambung: tidak polling tiap 15 dtk
    app.advance(45000)
    pump(app)
    assert sum(1 for c in api.calls if c[0] == "tenants") == before + 1

    # ---------------- menu
    shell.navigate("menus")
    pump(app)
    page = shell.page
    assert page.tenant_combo.current() == 0 and len(page.table.tree.get_children()) == 2
    page.tenant_combo.select_label("T02 · Tenant 2")
    pump(app)
    assert ("tenant_menus", (2,)) in api.calls
    page.table.tree.selection_set("2")
    assert page.toggle_button._options["text"] == "Tandai tersedia"
    page.table.tree.fire("<Double-1>")
    form = dialog(app)
    assert form.vars["price"].get() == "5000" and form.vars["is_available"].get() is False
    api.fail_next["update_menu"] = ApiError(422, "Data tidak valid.", {"price": ["Harga minimal Rp 100."]})
    fill_and_submit(app, {"price": "50"}, expect_close=False)
    assert form.errors["price"]._options["text"] == "Harga minimal Rp 100."
    assert form.submit_button._options["state"] == "normal"
    fill_and_submit(app, {"price": "6000", "description": ""})
    assert api.calls[-2][0] == "update_menu" and api.calls[-2][1][1] == {
        "name": "Es Teh", "description": None, "price": 6000, "is_available": False}
    button(page, "Tambah menu").invoke()
    fill_and_submit(app, {"name": "Mie Ayam", "price": "12000"})
    assert ("create_menu", (2, {"name": "Mie Ayam", "description": None, "price": 12000, "is_available": True})) in api.calls
    page.table.tree.selection_set("1")
    page.toggle_button.invoke()
    pump(app)
    assert ("set_menu_availability", (1, False)) in api.calls
    page.table.tree.selection_set("1")
    messagebox.answers.append(True)
    page.delete_button.invoke()
    pump(app)
    assert ("delete_menu", (1,)) in api.calls

    # ---------------- tenant + pengaturan pembayaran
    shell.navigate("tenants")
    pump(app)
    page = shell.page
    assert page.table.tree.item("2")["values"][-1] == "sandbox · kunci tersimpan"
    button(page, "Tambah tenant").invoke()
    fill_and_submit(app, {"code": "T09", "name": "Tenant Baru"})
    assert api.calls[-2] == ("create_tenant", ({"code": "T09", "name": "Tenant Baru", "description": None,
                                                "busy_threshold": 5, "full_threshold": 10,
                                                "default_estimate_minutes": 10},))
    page.table.tree.selection_set("2")
    page.payment_button.invoke()
    form = dialog(app)
    assert form.vars["payment_provider"].get().startswith("Sandbox lokal")
    fill_and_submit(app, {"payment_provider": "Midtrans – QRIS", "payment_server_key": "SB-Mid-server-xyz"})
    assert api.calls[-2] == ("update_tenant", (2, {"payment_provider": "midtrans", "payment_merchant_id": "M1",
                                                   "payment_server_key": "SB-Mid-server-xyz"}))
    page.table.tree.selection_set("2")
    page.payment_button.invoke()
    fill_and_submit(app, {"payment_provider": "Ikuti pengaturan server (PAYMENT_PROVIDER)", "remove_key": True})
    assert api.calls[-2] == ("update_tenant", (2, {"payment_provider": None, "payment_merchant_id": "M1",
                                                   "payment_server_key": None}))
    page.table.tree.selection_set("1")
    page.edit_button.invoke()
    fill_and_submit(app, {"name": "Tenant Satu"})
    page.table.tree.selection_set("1")
    messagebox.answers.append(False)
    page.toggle_button.invoke()
    pump(app)
    assert not any(c[0] == "update_tenant" and c[1][1] == {"is_active": False} for c in api.calls)
    messagebox.answers.append(True)
    page.toggle_button.invoke()
    pump(app)
    assert ("update_tenant", (1, {"is_active": False})) in api.calls

    # ---------------- akun staf
    shell.navigate("users")
    pump(app)
    page = shell.page
    page.add_button.invoke()
    form = dialog(app)
    assert form.vars["tenant_id"].get() == "T01 · Tenant 1"
    fill_and_submit(app, {"name": "Budi", "username": "staf.t09", "password": "rahasia123",
                          "tenant_id": "T02 · Tenant 2 (nonaktif)"})
    assert ("create_user", ({"name": "Budi", "username": "staf.t09", "tenant_id": 2, "password": "rahasia123"},)) in api.calls
    page.table.tree.selection_set("6")
    page.edit_button.invoke()
    assert dialog(app).vars["tenant_id"].get() == ""
    fill_and_submit(app, {"tenant_id": "T01 · Tenant 1"})
    assert ("update_user", (6, {"name": "Staf 2", "username": "staf.t02", "tenant_id": 1})) in api.calls
    page.table.tree.selection_set("5")
    messagebox.answers.append(True)
    page.toggle_button.invoke()
    pump(app)
    assert ("update_user", (5, {"is_active": False})) in api.calls

    # ---------------- meja & QR
    shell.navigate("tables")
    pump(app)
    page = shell.page
    page.table.tree.selection_set("1")
    assert page.preview_title._options["text"] == "Meja A01"
    assert str(page.preview_image._options["image"]).startswith("pyimage")
    messagebox.answers.append(True)
    page.regen_button.invoke()
    pump(app)
    assert ("regenerate_table_qr", (1,)) in api.calls
    filedialog.next_path.append(str(Path(__file__).resolve().parent / "_qr_test.png"))
    page.table.tree.selection_set("1")
    page.save_button.invoke()
    saved = Path(__file__).resolve().parent / "_qr_test.png"
    assert saved.read_bytes() == PNG
    saved.unlink()
    button(page, "Cetak semua QR").invoke()
    assert opened and opened[0].startswith("file:")
    from urllib.parse import unquote, urlparse

    printed = Path(unquote(urlparse(opened[0]).path.lstrip("/") if sys.platform == "win32" else unquote(urlparse(opened[0]).path)))
    printed.unlink(missing_ok=True)
    button(page, "Tambah meja").invoke()
    fill_and_submit(app, {"number": "B01"})
    assert ("create_table", ({"number": "B01", "is_active": True},)) in api.calls

    # ---------------- pembayaran
    shell.navigate("payments")
    pump(app)
    page = shell.page
    assert page.card_paid.value_label._options["text"] == "2"
    assert page.card_total.value_label._options["text"] == "Rp 45.000"
    assert page.card_refund.value_label._options["text"] == "1"
    assert page.table.tree.item("3")["tags"] == ("refund",)
    assert "SANDBOX" in page.sandbox_note._options["text"]
    page.status_combo.select_label("Berhasil")
    pump(app)
    assert api.calls[-1][0] == "payments" and api.calls[-1][1][0] == "BERHASIL"
    page.tenant_combo.select_label("T01 · Tenant 1")
    pump(app)
    assert api.calls[-1][1][1] == 1
    page._shift_day(-1)
    pump(app)
    assert api.calls[-1][1][2] < api.calls[-2][1][2]
    page.table.tree.selection_set("2")
    page.check_button.invoke()
    pump(app)
    assert ("check_payment", (2,)) in api.calls
    api.fail_next["payments"] = ApiError(0, "Tidak dapat terhubung ke server.")
    page.reload()
    pump(app)
    assert page.error._manager == "pack"

    # ---------------- laporan
    shell.navigate("reports")
    pump(app)
    page = shell.page
    assert api.calls[-1][0] == "reports" and api.calls[-1][1][0] == api.calls[-1][1][1]  # bawaan: hari ini
    assert page.card_revenue.value_label._options["text"] == "Rp 87.000"
    assert page.card_process.value_label._options["text"] == "11,7 mnt"
    assert page.card_busy.value_label._options["text"] == "10.00–10.59"
    assert page.tenant_table.tree.item("2")["tags"] == ("muted",)
    assert page.chart._items_drawn > 10
    page.chart.fire("<Configure>", width=900)
    page.tenant_combo.select_label("T01 · Tenant 1")
    button(page, "7 hari").invoke()
    pump(app)
    assert api.calls[-1][1][2] == 1 and api.calls[-1][1][0] < api.calls[-1][1][1]
    page.from_var.set("2026-12-10")
    page.to_var.set("2026-12-01")
    button(page, "Tampilkan").invoke()
    assert "setelah tanggal awal" in page.error._options["text"]
    page.to_var.set("2026-12-11")
    button(page, "Ekspor CSV…").invoke()
    export_dialog = [w for w in app.winfo_children() if type(w).__name__ == "Toplevel"][-1]
    find(export_dialog, "Combobox")[0].select_label("Jumlah pesanan per jam")
    csv_path = Path(__file__).resolve().parent / "_laporan_test.csv"
    filedialog.next_path.append(str(csv_path))
    button(export_dialog, "Simpan…").invoke()
    pump(app)
    assert ("export_report", ("2026-12-10", "2026-12-11", 1, "hourly")) in api.calls
    assert csv_path.read_bytes().startswith("\ufeffKode".encode())
    csv_path.unlink()
    api.fail_next["reports"] = ApiError(422, "Rentang laporan maksimal 92 hari.", {"to": ["Rentang laporan maksimal 92 hari."]})
    page.reload()
    pump(app)
    assert "92 hari" in page.error._options["text"]

    # ---------------- logout
    messagebox.answers.append(True)
    shell._logout()
    pump(app)
    assert isinstance(app._view, LoginView) and keyring.value is None and app.user is None
    assert socket.closed and app.realtime is None

    # ---------------- staf tenant: antrean
    api.role = "STAF_TENANT"
    login = app._view
    login.username.set("staf.t01")
    login.password.set("benar")
    login.submit()
    pump(app)
    shell = app._view
    wait_state(app, "connected")
    assert {"event": "pusher:subscribe", "data": {"channel": "private-tenant.1", "auth": "k:sig"}} in FakeSocket.opened[-1].sent
    assert [i[0] for i in shell.items] == ["dashboard", "queue", "menus", "reports"]
    assert "Tenant 1" in labels_text(shell.page)
    button(shell.page, "Buka antrean pesanan").invoke()
    pump(app)
    page = shell.page
    counts = {status: int(widgets[0]._options["text"]) for status, widgets in page.columns.items()}
    assert counts == {"DIBAYAR": 1, "DIMASAK": 1, "SIAP_DIAMBIL": 1}, counts
    assert "1 terlambat" == page.late_badge._options["text"]
    text = labels_text(page)
    assert "Catatan: Pedas" in text and "Bawa pulang" in text and "Terlambat" in text

    notified = []
    app.notifier.notify = lambda title, body, danger=False: notified.append((title, body, danger))
    api.order_list.append(order(4, "DIBAYAR"))
    app._dispatch("order.changed", {"order_id": 4, "status": "DIBAYAR"})
    app._dispatch("order.changed", {"order_id": 4, "status": "DIBAYAR"})  # digabung (debounce)
    pump(app, 600)
    assert notified == [("Pesanan baru", "A-004", False)], notified
    assert sum(1 for c in api.calls if c[0] == "orders") >= 2

    button(page.columns["DIBAYAR"][1], "Mulai Masak").invoke()
    pump(app)
    assert any(c[0] == "set_order_status" and c[1][1] == "DIMASAK" for c in api.calls)
    messagebox.answers.append(False)
    button(page.columns["SIAP_DIAMBIL"][1], "Sudah Diambil").invoke()
    pump(app)
    assert ("set_order_status", (3, "SELESAI")) not in api.calls
    messagebox.answers.append(True)
    button(page.columns["SIAP_DIAMBIL"][1], "Sudah Diambil").invoke()
    pump(app)
    assert ("set_order_status", (3, "SELESAI")) in api.calls

    api.fail_next["set_order_status"] = ApiError(409, "Status pesanan sudah berubah.")
    button(page.columns["DIMASAK"][1], "Siap Diambil").invoke()
    pump(app)
    api.fail_next["orders"] = ApiError(0, "Tidak dapat terhubung ke server.")
    app.advance(30000)
    pump(app)
    assert "Data di bawah mungkin belum terbaru" in page.warning._options["text"]
    page.columns["DIBAYAR"][1].canvas.fire("<Configure>", width=380)
    page.columns["DIBAYAR"][1].canvas.fire("<Enter>")
    app._global_bindings["<MouseWheel>"](tk.Event(delta=-120))

    shell.navigate("menus")
    pump(app)
    assert ("tenant_menus", (1,)) in api.calls
    shell.navigate("reports")
    pump(app)
    assert not hasattr(shell.page, "tenant_combo")  # staf: tanpa pilihan tenant
    assert api.calls[-1][0] == "reports" and api.calls[-1][1][2] is None

    # ---------------- sesi kedaluwarsa & pulih dari token tersimpan
    api.on_unauthorized()
    pump(app)
    assert isinstance(app._view, LoginView)
    assert "Sesi berakhir" in app._view.error._options["text"]

    keyring.value = "tok"
    app2 = app_module.App(AppConfig(), api=api, token_store=TokenStore(backend=keyring))
    pump(app2)
    assert isinstance(app2._view, Shell), "sesi tersimpan harus dipulihkan"
    api.fail_next["me"] = ApiError(401, "Unauthenticated.")
    app3 = app_module.App(AppConfig(), api=api, token_store=TokenStore(backend=keyring))
    pump(app3)
    assert isinstance(app3._view, LoginView) and keyring.value is None

    # Toast & notifikasi sistem asli tidak error, lalu tutup aplikasi
    from kantin_desktop.ui.widgets import SystemNotifier

    SystemNotifier(app).notify("Uji", "Isi", danger=True)
    app.advance(10000)
    for instance in (app, app2, app3):
        instance._protocols["WM_DELETE_WINDOW"]()

    if errors.records:
        print("\n\n".join(errors.records))
        raise SystemExit("Ada error yang tercatat di log UI")
    print("UI OK")


if __name__ == "__main__":
    main()
