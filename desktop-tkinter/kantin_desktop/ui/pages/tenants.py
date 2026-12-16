"""Kelola tenant: data, ambang status beban, aktif/nonaktif, dan merchant pembayaran."""

from __future__ import annotations

import tkinter as tk
from tkinter import ttk
from typing import Any

from ...formatting import load_label
from .. import theme
from ..widgets import DataTable, FormDialog, confirm
from .base import Page

TENANT_FIELDS = [
    {"name": "code", "label": "Kode", "hint": "Huruf besar/angka, mis. T09"},
    {"name": "name", "label": "Nama tenant"},
    {"name": "description", "label": "Deskripsi (tampil di katalog)"},
    {"name": "busy_threshold", "label": "Mulai RAMAI pada (pesanan aktif)", "kind": "number"},
    {"name": "full_threshold", "label": "Mulai PENUH pada (pesanan aktif)", "kind": "number",
     "hint": "Status beban hanya informasi bagi pelanggan; tidak membatasi pesanan."},
    {"name": "default_estimate_minutes", "label": "Estimasi bawaan (menit)", "kind": "number",
     "hint": "Dipakai sampai ada riwayat; setelah itu estimasi = median 10 pesanan terakhir."},
]

PROVIDER_LABELS = {
    "": "Ikuti pengaturan server (PAYMENT_PROVIDER)",
    "sandbox": "Sandbox lokal (simulasi, bukan uang nyata)",
    "midtrans": "Midtrans – QRIS",
}

PAYMENT_FIELDS = [
    {"name": "payment_provider", "label": "Penyedia pembayaran", "kind": "combo",
     "options": [(key, label) for key, label in PROVIDER_LABELS.items()]},
    {"name": "payment_merchant_id", "label": "Merchant ID (opsional, sebagai catatan)"},
    {"name": "payment_server_key", "label": "Server key Midtrans", "kind": "password",
     "hint": "Kosongkan bila tidak diganti. Kunci disimpan terenkripsi di server dan tidak pernah ditampilkan lagi. "
             "Bila tenant tidak punya kunci sendiri, server memakai MIDTRANS_SERVER_KEY."},
    {"name": "remove_key", "label": "Hapus server key yang tersimpan", "kind": "check"},
]


def payment_summary(tenant: dict[str, Any]) -> str:
    payment = tenant.get("payment") or {}
    provider = payment.get("provider") or "bawaan server"
    return f"{provider}{' · kunci tersimpan' if payment.get('has_credentials') else ''}"


class TenantsPage(Page):
    title = "Tenant"
    description = "Tambah, ubah, dan nonaktifkan tenant; atur ambang status beban dan merchant pembayaran QRIS."

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.action("Tambah tenant", self.add, "Primary.TButton")

        toolbar = tk.Frame(self.body, bg=theme.BG)
        toolbar.pack(fill="x", pady=(0, 8))
        self.edit_button = ttk.Button(toolbar, text="Ubah", command=self.edit, state="disabled")
        self.payment_button = ttk.Button(toolbar, text="Pembayaran", command=self.payment, state="disabled")
        self.toggle_button = ttk.Button(toolbar, text="Nonaktifkan", command=self.toggle, state="disabled")
        for button in (self.edit_button, self.payment_button, self.toggle_button):
            button.pack(side="left", padx=(0, 8))

        self.table = DataTable(self.body, [
            ("code", "Kode", 70, "w"), ("name", "Tenant", 200, "w"), ("status", "Status", 90, "w"),
            ("load", "Beban", 80, "w"), ("thresholds", "Ramai/Penuh", 100, "e"), ("estimate", "Estimasi bawaan", 120, "e"),
            ("menus", "Menu", 60, "e"), ("payment", "Pembayaran", 200, "w"),
        ])
        self.table.pack(fill="both", expand=True)
        self.table.on_select(self._update_buttons)
        self.table.on_double_click(self.edit)
        self.reload()

    def reload(self) -> None:
        self.app.run_async(self.app.api.tenants, self._loaded)

    def _loaded(self, tenants: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.table.set_rows(
            tenants,
            lambda t: (
                t["code"], t["name"], "Aktif" if t["is_active"] else "Nonaktif", load_label(t["load"]["status"]),
                f"{t['busy_threshold']} / {t['full_threshold']}", f"{t['default_estimate_minutes']} mnt",
                t.get("menus_count", "–"), payment_summary(t),
            ),
            lambda t: () if t["is_active"] else ("muted",),
        )
        self._update_buttons()

    def _update_buttons(self) -> None:
        tenant = self.table.selected()
        for button in (self.edit_button, self.payment_button, self.toggle_button):
            button.configure(state="normal" if tenant else "disabled")
        if tenant:
            self.toggle_button.configure(text="Nonaktifkan" if tenant["is_active"] else "Aktifkan")

    @staticmethod
    def _body(values: dict[str, Any]) -> dict[str, Any]:
        return {**values, "description": values["description"] or None}

    def add(self) -> None:
        FormDialog(self.app, "Tambah tenant", TENANT_FIELDS,
                   {"busy_threshold": 5, "full_threshold": 10, "default_estimate_minutes": 10},
                   lambda v: self.app.api.create_tenant(self._body(v)),
                   lambda t: (self.toast(f"Tenant {t['name']} ditambahkan.", "success"), self.reload()))

    def edit(self) -> None:
        tenant = self.table.selected()
        if not tenant:
            return
        FormDialog(self.app, f"Ubah tenant {tenant['code']}", TENANT_FIELDS, tenant,
                   lambda v: self.app.api.update_tenant(tenant["id"], self._body(v)),
                   lambda t: (self.toast(f"Tenant {t['name']} disimpan.", "success"), self.reload()))

    def payment(self) -> None:
        tenant = self.table.selected()
        if not tenant:
            return
        current = tenant.get("payment") or {}
        initial = {
            "payment_provider": current.get("provider") or "",
            "payment_merchant_id": current.get("merchant_id") or "",
        }

        def submit(values: dict[str, Any]) -> dict[str, Any]:
            body: dict[str, Any] = {
                "payment_provider": values["payment_provider"] or None,
                "payment_merchant_id": values["payment_merchant_id"] or None,
            }
            if values["remove_key"]:
                body["payment_server_key"] = None
            elif values["payment_server_key"]:
                body["payment_server_key"] = values["payment_server_key"]
            return self.app.api.update_tenant(tenant["id"], body)

        note = ("Status kunci: " + ("tersimpan." if current.get("has_credentials") else "belum ada.")
                + " Pembayaran hanya dianggap lunas setelah notifikasi webhook terverifikasi atau cek status ke "
                  "penyedia, bukan dari halaman redirect.")
        FormDialog(self.app, f"Pembayaran {tenant['code']} · {tenant['name']}", PAYMENT_FIELDS, initial, submit,
                   lambda t: (self.toast("Pengaturan pembayaran disimpan.", "success"), self.reload()), note=note)

    def toggle(self) -> None:
        tenant = self.table.selected()
        if not tenant:
            return
        activate = not tenant["is_active"]
        message = (f"Aktifkan kembali {tenant['name']}? Tenant tampil lagi di katalog pelanggan." if activate else
                   f"Nonaktifkan {tenant['name']}? Tenant disembunyikan dari katalog dan tidak menerima pesanan baru. "
                   "Pesanan yang sudah dibayar tetap dapat diselesaikan.")
        if not confirm(self, "Aktifkan tenant" if activate else "Nonaktifkan tenant", message):
            return
        self.app.run_async(
            lambda: self.app.api.update_tenant(tenant["id"], {"is_active": activate}),
            lambda t: (self.toast(f"{t['name']} {'diaktifkan' if t['is_active'] else 'dinonaktifkan'}.", "success"),
                       self.reload()),
        )
