"""Kerangka setelah login: sidebar menu per peran, header, dan area halaman."""

from __future__ import annotations

import tkinter as tk
from tkinter import ttk
from typing import Any

from .. import __version__
from ..realtime import CONNECTED, CONNECTING
from . import theme
from .pages.base import ComingSoonPage
from .pages.dashboard import DashboardPage
from .pages.menus import MenuPage
from .pages.payments import PaymentsPage
from .pages.queue import QueuePage
from .pages.reports import ReportsPage
from .pages.tables import TablesPage
from .pages.tenants import TenantsPage
from .pages.users import UsersPage
from .widgets import confirm

BOTH = ("PENGELOLA", "STAF_TENANT")

# (kunci, label, peran, kelas halaman, tahap bila belum dibangun)
NAV = [
    ("dashboard", "Dashboard", BOTH, DashboardPage, None),
    ("queue", "Antrean Pesanan", ("STAF_TENANT",), QueuePage, None),
    ("menus", "Menu & Ketersediaan", BOTH, MenuPage, None),
    ("tenants", "Tenant", ("PENGELOLA",), TenantsPage, None),
    ("users", "Akun Staf", ("PENGELOLA",), UsersPage, None),
    ("tables", "Meja & QR", ("PENGELOLA",), TablesPage, None),
    ("payments", "Pembayaran", ("PENGELOLA",), PaymentsPage, None),
    ("reports", "Laporan", BOTH, ReportsPage, None),
]

REALTIME_TEXT = {
    CONNECTED: ("● Real-time tersambung", theme.SUCCESS),
    CONNECTING: ("● Menyambung real-time…", "#d97706"),
}


class Shell(tk.Frame):
    def __init__(self, app: Any, user: dict[str, Any]):
        super().__init__(app, bg=theme.BG)
        self.app = app
        self.user = user
        self.items = [item for item in NAV if user.get("role") in item[2]]
        self.buttons: dict[str, tk.Button] = {}
        self.page: tk.Widget | None = None

        self._build_sidebar()
        main = tk.Frame(self, bg=theme.BG)
        main.pack(side="left", fill="both", expand=True)
        self._build_header(main)
        self.content = tk.Frame(main, bg=theme.BG, padx=24, pady=20)
        self.content.pack(fill="both", expand=True)

        self._unsubscribe_state = app.on_realtime_state(self._show_realtime_state)
        self.navigate("dashboard")

    def _build_sidebar(self) -> None:
        sidebar = tk.Frame(self, bg=theme.SURFACE, width=230, highlightthickness=1, highlightbackground=theme.BORDER)
        sidebar.pack(side="left", fill="y")
        sidebar.pack_propagate(False)

        tk.Label(sidebar, text="SISTEM INFORMASI", bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(8, "bold"),
                 anchor="w", padx=20).pack(fill="x", pady=(18, 0))
        tk.Label(sidebar, text="Kantin Kampus", bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(15, "bold"),
                 anchor="w", padx=20).pack(fill="x", pady=(0, 14))
        ttk.Separator(sidebar).pack(fill="x")

        nav = tk.Frame(sidebar, bg=theme.SURFACE, padx=10, pady=10)
        nav.pack(fill="both", expand=True)
        for key, label, _roles, _page, stage in self.items:
            text = f"{label}   (T{stage})" if stage else label
            button = tk.Button(nav, text=text, anchor="w", relief="flat", bg=theme.SURFACE, fg=theme.TEXT,
                               activebackground=theme.BRAND_LIGHT, font=theme.font(10), padx=12, pady=8,
                               cursor="hand2", command=lambda k=key: self.navigate(k))
            button.pack(fill="x", pady=1)
            self.buttons[key] = button

        tk.Label(sidebar, text=f"v{__version__}", bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(8),
                 anchor="w", padx=20, pady=10).pack(fill="x", side="bottom")

    def _build_header(self, parent: tk.Frame) -> None:
        header = tk.Frame(parent, bg=theme.SURFACE, padx=24, pady=10, highlightthickness=1, highlightbackground=theme.BORDER)
        header.pack(fill="x")
        info = tk.Frame(header, bg=theme.SURFACE)
        info.pack(side="left")
        tk.Label(info, text=self.user.get("name", ""), bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(10, "bold"),
                 anchor="w").pack(fill="x")
        tenant = self.user.get("tenant")
        subtitle = self.user.get("role_label", "") + (f" · {tenant['code']} {tenant['name']}" if tenant else "")
        tk.Label(info, text=subtitle, bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(9), anchor="w").pack(fill="x")

        ttk.Button(header, text="Keluar", command=self._logout).pack(side="right")
        self.realtime_label = tk.Label(header, text="", bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(9))
        self.realtime_label.pack(side="right", padx=16)

    def _show_realtime_state(self, state: str) -> None:
        text, color = REALTIME_TEXT.get(state, ("● Pembaruan berkala (polling)", theme.MUTED))
        self.realtime_label.configure(text=text, fg=color)

    def navigate(self, key: str) -> None:
        item = next((i for i in self.items if i[0] == key), None)
        if item is None:
            return
        if self.page is not None:
            self.page.destroy()
        _key, label, _roles, page_class, stage = item
        self.page = (page_class(self.content, self.app, self.user, self) if page_class
                     else ComingSoonPage(self.content, self.app, self.user, self, label, stage))
        self.page.pack(fill="both", expand=True)
        for button_key, button in self.buttons.items():
            active = button_key == key
            button.configure(bg=theme.BRAND_LIGHT if active else theme.SURFACE,
                             fg=theme.BRAND_DARK if active else theme.TEXT,
                             font=theme.font(10, "bold" if active else "normal"))

    def _logout(self) -> None:
        if confirm(self, "Keluar", "Keluar dari aplikasi? Anda perlu login kembali."):
            self.app.logout()

    def destroy(self) -> None:
        self._unsubscribe_state()
        super().destroy()
