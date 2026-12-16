"""Kelola menu & ketersediaan (staf: tenant sendiri; pengelola: pilih tenant)."""

from __future__ import annotations

import tkinter as tk
from tkinter import ttk
from typing import Any

from ...api import ApiError
from ...formatting import rupiah
from .. import theme
from ..widgets import DataTable, FormDialog, confirm
from .base import Page

MENU_FIELDS = [
    {"name": "name", "label": "Nama menu"},
    {"name": "description", "label": "Deskripsi (opsional)"},
    {"name": "price", "label": "Harga (Rp)", "kind": "number", "hint": "Tanpa titik, mis. 15000"},
    {"name": "is_available", "label": "Tersedia (tampil dapat dipesan di katalog)", "kind": "check"},
]


class MenuPage(Page):
    title = "Menu & Ketersediaan"
    description = "Ubah harga dan tandai menu habis. Perubahan langsung terlihat di katalog pelanggan."

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.tenant_id: int | None = (user.get("tenant") or {}).get("id")
        self.tenants: list[dict[str, Any]] = []
        self.menus: list[dict[str, Any]] = []

        self.action("Tambah menu", self.add, "Primary.TButton")

        if self.is_pengelola:
            bar = tk.Frame(self.body, bg=theme.BG)
            bar.pack(fill="x", pady=(0, 12))
            tk.Label(bar, text="Tenant", bg=theme.BG, fg=theme.TEXT, font=theme.font(10, "bold")).pack(side="left")
            self.tenant_var = tk.StringVar()
            self.tenant_combo = ttk.Combobox(bar, textvariable=self.tenant_var, state="readonly", width=40)
            self.tenant_combo.pack(side="left", padx=8)
            self.tenant_combo.bind("<<ComboboxSelected>>", lambda e: self._select_tenant())

        toolbar = tk.Frame(self.body, bg=theme.BG)
        toolbar.pack(fill="x", pady=(0, 8))
        self.edit_button = ttk.Button(toolbar, text="Ubah", command=self.edit, state="disabled")
        self.toggle_button = ttk.Button(toolbar, text="Tandai habis", command=self.toggle, state="disabled")
        self.delete_button = ttk.Button(toolbar, text="Hapus", command=self.remove, state="disabled")
        for button in (self.edit_button, self.toggle_button, self.delete_button):
            button.pack(side="left", padx=(0, 8))
        tk.Label(toolbar, text="Pilih baris lalu gunakan tombol di atas · klik ganda untuk mengubah", bg=theme.BG,
                 fg=theme.MUTED, font=theme.font(9)).pack(side="left", padx=8)

        self.table = DataTable(self.body, [
            ("name", "Menu", 220, "w"), ("description", "Deskripsi", 320, "w"),
            ("price", "Harga", 110, "e"), ("status", "Status", 110, "w"),
        ])
        self.table.pack(fill="both", expand=True)
        self.table.tree.tag_configure("habis", foreground=theme.DANGER)
        self.table.on_select(self._update_buttons)
        self.table.on_double_click(self.edit)

        if self.is_pengelola:
            self.app.run_async(self.app.api.tenants, self._tenants_loaded)
        else:
            self.reload()

    # ---------------------------------------------------------------- data
    def _tenants_loaded(self, tenants: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.tenants = tenants
        self.tenant_combo.configure(values=[f"{t['code']} · {t['name']}" for t in tenants])
        if tenants:
            self.tenant_combo.current(0)
            self._select_tenant()

    def _select_tenant(self) -> None:
        index = self.tenant_combo.current()
        if 0 <= index < len(self.tenants):
            self.tenant_id = self.tenants[index]["id"]
            self.reload()

    def reload(self) -> None:
        if self.tenant_id is None:
            return
        tenant_id = self.tenant_id
        self.app.run_async(lambda: self.app.api.tenant_menus(tenant_id), self._loaded)

    def _loaded(self, menus: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.menus = menus
        self.table.set_rows(
            menus,
            lambda m: (m["name"], m.get("description") or "–", rupiah(m["price"]), "Tersedia" if m["is_available"] else "Habis"),
            lambda m: () if m["is_available"] else ("habis",),
        )
        self._update_buttons()

    def _update_buttons(self) -> None:
        menu = self.table.selected()
        state = "normal" if menu else "disabled"
        for button in (self.edit_button, self.toggle_button, self.delete_button):
            button.configure(state=state)
        if menu:
            self.toggle_button.configure(text="Tandai habis" if menu["is_available"] else "Tandai tersedia")

    # ---------------------------------------------------------------- aksi
    @staticmethod
    def _body(values: dict[str, Any]) -> dict[str, Any]:
        return {
            "name": values["name"],
            "description": values["description"] or None,
            "price": values["price"],
            "is_available": values["is_available"],
        }

    def add(self) -> None:
        if self.tenant_id is None:
            return
        tenant_id = self.tenant_id
        FormDialog(self.app, "Tambah menu", MENU_FIELDS, {"is_available": True},
                   lambda v: self.app.api.create_menu(tenant_id, self._body(v)),
                   lambda menu: (self.toast(f"Menu {menu['name']} ditambahkan.", "success"), self.reload()))

    def edit(self) -> None:
        menu = self.table.selected()
        if not menu:
            return
        FormDialog(self.app, f"Ubah menu: {menu['name']}", MENU_FIELDS, menu,
                   lambda v: self.app.api.update_menu(menu["id"], self._body(v)),
                   lambda saved: (self.toast(f"Menu {saved['name']} disimpan.", "success"), self.reload()))

    def toggle(self) -> None:
        menu = self.table.selected()
        if not menu:
            return
        target = not menu["is_available"]

        def done(saved: dict[str, Any]) -> None:
            self.toast(f"{saved['name']}: {'tersedia' if saved['is_available'] else 'habis'}.", "success")
            self.reload()

        self.app.run_async(lambda: self.app.api.set_menu_availability(menu["id"], target), done)

    def remove(self) -> None:
        menu = self.table.selected()
        if not menu or not confirm(self, "Hapus menu", f"Hapus menu {menu['name']}? Riwayat pesanan lama tetap tersimpan."):
            return

        def done(_: Any) -> None:
            self.toast(f"Menu {menu['name']} dihapus.", "success")
            self.reload()

        def failed(error: Exception) -> None:
            self.toast(error.first_message() if isinstance(error, ApiError) else str(error), "error")

        self.app.run_async(lambda: self.app.api.delete_menu(menu["id"]), done, failed)
