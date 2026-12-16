"""Kelola akun staf tenant (khusus pengelola)."""

from __future__ import annotations

import tkinter as tk
from tkinter import ttk
from typing import Any

from ...formatting import date_time
from .. import theme
from ..widgets import DataTable, FormDialog, confirm
from .base import Page


class UsersPage(Page):
    title = "Akun Staf"
    description = "Setiap staf hanya dapat mengakses data tenant tempatnya bertugas."

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.tenants: list[dict[str, Any]] = []
        self.add_button = self.action("Tambah staf", self.add, "Primary.TButton")

        toolbar = tk.Frame(self.body, bg=theme.BG)
        toolbar.pack(fill="x", pady=(0, 8))
        self.edit_button = ttk.Button(toolbar, text="Ubah", command=self.edit, state="disabled")
        self.toggle_button = ttk.Button(toolbar, text="Nonaktifkan", command=self.toggle, state="disabled")
        for button in (self.edit_button, self.toggle_button):
            button.pack(side="left", padx=(0, 8))

        self.table = DataTable(self.body, [
            ("name", "Nama", 200, "w"), ("username", "Username", 150, "w"), ("tenant", "Tenant", 220, "w"),
            ("status", "Status", 90, "w"), ("last_login", "Login terakhir", 150, "w"),
        ])
        self.table.pack(fill="both", expand=True)
        self.table.on_select(self._update_buttons)
        self.table.on_double_click(self.edit)

        self.app.run_async(self.app.api.tenants, self._tenants_loaded)
        self.reload()

    def _tenants_loaded(self, tenants: list[dict[str, Any]]) -> None:
        self.tenants = tenants

    def reload(self) -> None:
        self.app.run_async(self.app.api.users, self._loaded)

    def _loaded(self, users: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.table.set_rows(
            users,
            lambda u: (
                u["name"], u["username"],
                f"{u['tenant']['code']} · {u['tenant']['name']}" if u.get("tenant") else "–",
                "Aktif" if u["is_active"] else "Nonaktif", date_time(u.get("last_login_at")),
            ),
            lambda u: () if u["is_active"] else ("muted",),
        )
        self._update_buttons()

    def _update_buttons(self) -> None:
        staff = self.table.selected()
        for button in (self.edit_button, self.toggle_button):
            button.configure(state="normal" if staff else "disabled")
        if staff:
            self.toggle_button.configure(text="Nonaktifkan" if staff["is_active"] else "Aktifkan")

    def _fields(self, editing: bool) -> list[dict[str, Any]]:
        options = [(t["id"], f"{t['code']} · {t['name']}{'' if t['is_active'] else ' (nonaktif)'}") for t in self.tenants]
        return [
            {"name": "name", "label": "Nama"},
            {"name": "username", "label": "Username", "hint": "Huruf kecil, angka, titik. Mis. staf.t09"},
            {"name": "tenant_id", "label": "Tenant", "kind": "combo", "options": options},
            {"name": "password", "label": "Kata sandi baru" if editing else "Kata sandi", "kind": "password",
             "hint": ("Kosongkan bila tidak diganti. Mengganti kata sandi akan mengeluarkan staf dari aplikasi."
                      if editing else "Minimal 8 karakter.")},
        ]

    @staticmethod
    def _body(values: dict[str, Any]) -> dict[str, Any]:
        body = {"name": values["name"], "username": values["username"], "tenant_id": values["tenant_id"]}
        if values["password"]:
            body["password"] = values["password"]
        return body

    def add(self) -> None:
        if not self.tenants:
            self.toast("Data tenant belum dimuat.", "error")
            return
        FormDialog(self.app, "Tambah akun staf", self._fields(False), {"tenant_id": self.tenants[0]["id"]},
                   lambda v: self.app.api.create_user(self._body(v)),
                   lambda u: (self.toast(f"Akun {u['username']} dibuat.", "success"), self.reload()))

    def edit(self) -> None:
        staff = self.table.selected()
        if not staff:
            return
        initial = {**staff, "tenant_id": (staff.get("tenant") or {}).get("id"), "password": ""}
        FormDialog(self.app, f"Ubah akun {staff['username']}", self._fields(True), initial,
                   lambda v: self.app.api.update_user(staff["id"], self._body(v)),
                   lambda u: (self.toast(f"Akun {u['username']} disimpan.", "success"), self.reload()))

    def toggle(self) -> None:
        staff = self.table.selected()
        if not staff:
            return
        activate = not staff["is_active"]
        message = (f"Aktifkan kembali akun {staff['username']}?" if activate else
                   f"Nonaktifkan akun {staff['username']}? Staf langsung keluar dari aplikasi dan tidak bisa login.")
        if not confirm(self, "Aktifkan akun" if activate else "Nonaktifkan akun", message):
            return
        self.app.run_async(
            lambda: self.app.api.update_user(staff["id"], {"is_active": activate}),
            lambda u: (self.toast(f"Akun {u['username']} {'diaktifkan' if u['is_active'] else 'dinonaktifkan'}.", "success"),
                       self.reload()),
        )
