import pytest

from kantin_desktop.qr import build_print_html, qr_available
from kantin_desktop.token_store import TokenStore


def test_print_sheet_contains_catalog_and_active_tables_only():
    tables = [
        {"number": "A01", "is_active": True, "qr_url": "http://kantin/meja/aaa"},
        {"number": "A02", "is_active": False, "qr_url": "http://kantin/meja/bbb"},
        {"number": "<B>", "is_active": True, "qr_url": "http://kantin/meja/ccc"},
    ]
    page = build_print_html("http://kantin", tables, make_png=lambda data: data.encode())
    assert "Pesan di sini" in page
    assert "Meja A01" in page and "Meja A02" not in page
    assert "Meja &lt;B&gt;" in page  # di-escape
    assert page.count('<div class="card">') == 3


@pytest.mark.skipif(not qr_available(), reason="paket qrcode belum terpasang")
def test_make_qr_png_produces_png():
    from kantin_desktop.qr import make_qr_png

    assert make_qr_png("http://kantin/meja/aaa").startswith(b"\x89PNG")


class FakeKeyring:
    def __init__(self):
        self.store = {}

    def get_password(self, service, account):
        return self.store.get((service, account))

    def set_password(self, service, account, value):
        self.store[(service, account)] = value

    def delete_password(self, service, account):
        if (service, account) not in self.store:
            raise KeyError("tidak ada")
        del self.store[(service, account)]


def test_token_store_roundtrip():
    store = TokenStore(backend=FakeKeyring())
    assert store.persistent
    assert store.get() is None
    store.set("abc")
    assert store.get() == "abc"
    store.clear()
    assert store.get() is None
    store.clear()  # aman walau sudah kosong
