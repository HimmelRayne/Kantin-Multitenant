"""Dashboard: ringkasan beban semua tenant (pengelola) atau tenant sendiri (staf)."""

from __future__ import annotations

import tkinter as tk
from typing import Any

from ...api import ApiError
from .. import theme
from ..widgets import DataTable
from .base import Page, load_badge, stat_card


class DashboardPage(Page):
    title = "Dashboard"
    description = "Status beban diperbarui seketika lewat WebSocket; bila terputus, dimuat ulang tiap 15 detik."

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.tenants: list[dict[str, Any]] = []
        self.action("Muat ulang", self.reload)

        self.error = tk.Label(self.body, text="", bg=theme.DANGER_LIGHT, fg=theme.DANGER, font=theme.font(9), anchor="w", padx=12, pady=6)
        self.content = tk.Frame(self.body, bg=theme.BG)
        self.content.pack(fill="both", expand=True)

        if self.is_pengelola:
            self._build_pengelola()
        else:
            self._build_staf()

        self.listen("tenant.load", self._on_load)
        self.every(lambda: 60000 if app.realtime_connected else 15000, self.reload)
        self.reload()

    # ---------------------------------------------------------------- data
    def reload(self) -> None:
        self.app.run_async(self.app.api.tenants, self._loaded, self._failed)

    def _loaded(self, tenants: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.error.pack_forget()
        self.tenants = tenants
        self._render()

    def _failed(self, error: Exception) -> None:
        if not self.winfo_exists():
            return
        message = error.first_message() if isinstance(error, ApiError) else str(error)
        self.error.configure(text=message)
        self.error.pack(fill="x", before=self.content, pady=(0, 12))

    def _on_load(self, data: dict[str, Any]) -> None:
        for tenant in self.tenants:
            if tenant["id"] == data.get("tenant_id"):
                tenant["load"] = data.get("load", tenant["load"])
                self._render()
                return

    # ------------------------------------------------------------ pengelola
    def _build_pengelola(self) -> None:
        cards = tk.Frame(self.content, bg=theme.BG)
        cards.pack(fill="x")
        self.card_tenants = stat_card(cards, "Tenant aktif", "–")
        self.card_orders = stat_card(cards, "Pesanan aktif", "–", "Status DIBAYAR + DIMASAK")
        self.card_full = stat_card(cards, "Tenant berstatus Penuh", "–")
        for index, card in enumerate((self.card_tenants, self.card_orders, self.card_full)):
            card.grid(row=0, column=index, sticky="nsew", padx=(0 if index == 0 else 12, 0))
            cards.grid_columnconfigure(index, weight=1, uniform="cards")

        self.table = DataTable(self.content, [
            ("code", "Kode", 70, "w"), ("name", "Tenant", 220, "w"), ("active", "Status", 90, "w"),
            ("load", "Beban", 90, "w"), ("orders", "Pesanan aktif", 110, "e"), ("estimate", "Estimasi", 100, "e"),
            ("menus", "Menu", 70, "e"), ("thresholds", "Ambang Ramai/Penuh", 150, "e"),
        ])
        self.table.pack(fill="both", expand=True, pady=(18, 0))
        self.table.tree.tag_configure("PENUH", foreground="#991b1b")
        self.table.tree.tag_configure("RAMAI", foreground="#92400e")

    def _render_pengelola(self) -> None:
        tenants = self.tenants
        active = [t for t in tenants if t["is_active"]]
        self.card_tenants.value_label.configure(text=f"{len(active)} / {len(tenants)}")
        self.card_orders.value_label.configure(text=str(sum(t["load"]["active_orders"] for t in tenants)))
        self.card_full.value_label.configure(text=str(sum(1 for t in tenants if t["load"]["status"] == "PENUH")))

        from ...formatting import load_label

        self.table.set_rows(
            tenants,
            lambda t: (
                t["code"], t["name"], "Aktif" if t["is_active"] else "Nonaktif", load_label(t["load"]["status"]),
                t["load"]["active_orders"], f"± {t['load']['estimated_minutes']} mnt", t.get("menus_count", "–"),
                f"{t['busy_threshold']} / {t['full_threshold']}",
            ),
            lambda t: ("muted",) if not t["is_active"] else (t["load"]["status"],),
        )

    # ----------------------------------------------------------------- staf
    def _build_staf(self) -> None:
        self.staf_card = tk.Frame(self.content, bg=theme.SURFACE, padx=32, pady=28, highlightthickness=1,
                                  highlightbackground=theme.BORDER)
        self.staf_card.pack(anchor="w")

    def _render_staf(self) -> None:
        for child in self.staf_card.winfo_children():
            child.destroy()
        tenant = self.tenants[0] if self.tenants else None
        if tenant is None:
            tk.Label(self.staf_card, text="Data tenant tidak ditemukan.", bg=theme.SURFACE, fg=theme.MUTED).pack()
            return
        card = self.staf_card
        tk.Label(card, text=tenant["code"], bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(10, "bold"), anchor="w").pack(fill="x")
        tk.Label(card, text=tenant["name"], bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(20, "bold"), anchor="w").pack(fill="x")
        row = tk.Frame(card, bg=theme.SURFACE)
        row.pack(fill="x", pady=(18, 0))
        load_badge(row, tenant["load"]["status"], size=13).pack(side="left")
        tk.Label(row, text=f"{tenant['load']['active_orders']} pesanan aktif", bg=theme.SURFACE, fg=theme.MUTED,
                 font=theme.font(11)).pack(side="left", padx=14)
        tk.Label(card, text=f"Estimasi waktu tunggu saat ini: ± {tenant['load']['estimated_minutes']} menit",
                 bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(11), anchor="w").pack(fill="x", pady=(14, 0))
        tk.Button(card, text="Buka antrean pesanan", bg=theme.BRAND, fg="white", activebackground=theme.BRAND_DARK,
                  activeforeground="white", relief="flat", font=theme.font(14, "bold"), pady=14, cursor="hand2",
                  command=lambda: self.shell.navigate("queue")).pack(fill="x", pady=(22, 0))

    def _render(self) -> None:
        if self.is_pengelola:
            self._render_pengelola()
        else:
            self._render_staf()
