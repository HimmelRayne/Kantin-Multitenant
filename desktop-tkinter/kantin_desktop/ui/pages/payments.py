"""Pemantauan pembayaran QRIS (khusus pengelola).

Status di sini berasal dari webhook yang tanda tangannya valid atau dari cek status
langsung ke penyedia — bukan dari halaman redirect pelanggan.
"""

from __future__ import annotations

import tkinter as tk
from datetime import date, timedelta
from tkinter import ttk
from typing import Any

from ...api import ApiError
from ...formatting import clock, rupiah, status_label
from .. import theme
from ..widgets import DataTable
from .base import Page, stat_card

STATUSES = [("", "Semua status"), ("PENDING", "Menunggu"), ("BERHASIL", "Berhasil"), ("GAGAL", "Gagal"),
            ("KEDALUWARSA", "Kedaluwarsa"), ("DIBATALKAN", "Dibatalkan")]


def note_for(payment: dict[str, Any]) -> str:
    if payment.get("needs_refund"):
        return "Perlu pengembalian dana manual (dibayar setelah pesanan ditutup)"
    return payment.get("failure_reason") or ""


class PaymentsPage(Page):
    title = "Pembayaran"
    description = ("Transaksi QRIS per hari. Pesanan hanya dianggap lunas setelah notifikasi webhook terverifikasi "
                   "atau cek status ke penyedia. Data dimuat ulang tiap 30 detik.")

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.tenants: list[dict[str, Any]] = []
        self.action("Muat ulang", self.reload)

        filters = tk.Frame(self.body, bg=theme.BG)
        filters.pack(fill="x", pady=(0, 12))
        tk.Label(filters, text="Tanggal", bg=theme.BG, font=theme.font(10, "bold")).pack(side="left")
        self.date_var = tk.StringVar(value=date.today().isoformat())
        ttk.Entry(filters, textvariable=self.date_var, width=12).pack(side="left", padx=(6, 4))
        ttk.Button(filters, text="◀", width=3, command=lambda: self._shift_day(-1)).pack(side="left")
        ttk.Button(filters, text="▶", width=3, command=lambda: self._shift_day(1)).pack(side="left", padx=(2, 16))

        tk.Label(filters, text="Status", bg=theme.BG, font=theme.font(10, "bold")).pack(side="left")
        self.status_combo = ttk.Combobox(filters, values=[label for _, label in STATUSES], state="readonly", width=14)
        self.status_combo.current(0)
        self.status_combo.pack(side="left", padx=(6, 16))
        self.status_combo.bind("<<ComboboxSelected>>", lambda e: self.reload())

        tk.Label(filters, text="Tenant", bg=theme.BG, font=theme.font(10, "bold")).pack(side="left")
        self.tenant_combo = ttk.Combobox(filters, values=["Semua tenant"], state="readonly", width=28)
        self.tenant_combo.current(0)
        self.tenant_combo.pack(side="left", padx=(6, 16))
        self.tenant_combo.bind("<<ComboboxSelected>>", lambda e: self.reload())
        ttk.Button(filters, text="Terapkan", command=self.reload).pack(side="left")

        cards = tk.Frame(self.body, bg=theme.BG)
        cards.pack(fill="x", pady=(0, 12))
        self.card_paid = stat_card(cards, "Berhasil", "–")
        self.card_total = stat_card(cards, "Total diterima", "–")
        self.card_pending = stat_card(cards, "Menunggu", "–")
        self.card_refund = stat_card(cards, "Perlu pengembalian dana", "–")
        for index, card in enumerate((self.card_paid, self.card_total, self.card_pending, self.card_refund)):
            card.grid(row=0, column=index, sticky="nsew", padx=(0 if index == 0 else 12, 0))
            cards.grid_columnconfigure(index, weight=1, uniform="cards")

        toolbar = tk.Frame(self.body, bg=theme.BG)
        toolbar.pack(fill="x", pady=(0, 8))
        self.check_button = ttk.Button(toolbar, text="Cek status ke penyedia", command=self.check, state="disabled")
        self.check_button.pack(side="left")
        self.sandbox_note = tk.Label(toolbar, text="", bg=theme.BG, fg=theme.WARNING_TEXT, font=theme.font(9, "bold"))
        self.sandbox_note.pack(side="left", padx=12)

        self.error = tk.Label(self.body, text="", bg=theme.DANGER_LIGHT, fg=theme.DANGER, font=theme.font(9), anchor="w",
                              padx=12, pady=6)
        self.table = DataTable(self.body, [
            ("time", "Dibuat", 70, "w"), ("reference", "Referensi", 230, "w"), ("tenant", "Tenant", 70, "w"),
            ("order", "Pesanan", 90, "w"), ("amount", "Nominal", 100, "e"), ("status", "Status", 100, "w"),
            ("paid", "Lunas", 70, "w"), ("provider", "Penyedia", 80, "w"), ("note", "Catatan", 300, "w"),
        ])
        self.table.pack(fill="both", expand=True)
        for status, (_bg, fg) in theme.STATUS_COLORS.items():
            self.table.tree.tag_configure(status, foreground=fg)
        self.table.tree.tag_configure("refund", foreground=theme.DANGER, background=theme.DANGER_LIGHT)
        self.table.on_select(self._update_buttons)

        self.app.run_async(self.app.api.tenants, self._tenants_loaded)
        self.every(30000, self.reload)
        self.reload()

    # ------------------------------------------------------------- filter
    def _tenants_loaded(self, tenants: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.tenants = tenants
        self.tenant_combo.configure(values=["Semua tenant"] + [f"{t['code']} · {t['name']}" for t in tenants])
        sandbox = [t["code"] for t in tenants if (t.get("payment") or {}).get("provider") == "sandbox"]
        provider = (self.app.public_config.get("payment") or {})
        if provider.get("sandbox") and not any((t.get("payment") or {}).get("provider") for t in tenants):
            self.sandbox_note.configure(text="Mode SANDBOX lokal aktif — transaksi bukan uang nyata.")
        elif sandbox:
            self.sandbox_note.configure(text=f"Tenant memakai SANDBOX lokal (bukan uang nyata): {', '.join(sandbox)}")

    def _shift_day(self, days: int) -> None:
        try:
            current = date.fromisoformat(self.date_var.get().strip())
        except ValueError:
            current = date.today()
        self.date_var.set((current + timedelta(days=days)).isoformat())
        self.reload()

    def _filters(self) -> dict[str, Any]:
        status = STATUSES[max(0, self.status_combo.current())][0] or None
        tenant_index = self.tenant_combo.current()
        tenant_id = self.tenants[tenant_index - 1]["id"] if tenant_index > 0 and tenant_index - 1 < len(self.tenants) else None
        return {"status": status, "tenant_id": tenant_id, "date": self.date_var.get().strip() or None}

    # ---------------------------------------------------------------- data
    def reload(self) -> None:
        filters = self._filters()
        self.app.run_async(lambda: self.app.api.payments(**filters), self._loaded, self._failed)

    def _failed(self, error: Exception) -> None:
        if not self.winfo_exists():
            return
        self.error.configure(text=error.first_message() if isinstance(error, ApiError) else str(error))
        self.error.pack(fill="x", before=self.table, pady=(0, 8))

    def _loaded(self, payments: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.error.pack_forget()
        paid = [p for p in payments if p["status"] == "BERHASIL"]
        self.card_paid.value_label.configure(text=str(len(paid)))
        self.card_total.value_label.configure(text=rupiah(sum(p["amount"] for p in paid)))
        self.card_pending.value_label.configure(text=str(sum(1 for p in payments if p["status"] == "PENDING")))
        refunds = sum(1 for p in payments if p.get("needs_refund"))
        self.card_refund.value_label.configure(text=str(refunds), fg=theme.DANGER if refunds else theme.TEXT)

        self.table.set_rows(
            payments,
            lambda p: (
                clock(p.get("created_at")), p["reference"], (p.get("tenant") or {}).get("code", "–"),
                (p.get("order") or {}).get("order_number", "–"), rupiah(p["amount"]), status_label(p["status"]),
                clock(p.get("paid_at")) if p.get("paid_at") else "–", p["provider"], note_for(p),
            ),
            lambda p: ("refund",) if p.get("needs_refund") else (p["status"],),
        )
        self._update_buttons()

    def _update_buttons(self) -> None:
        self.check_button.configure(state="normal" if self.table.selected() else "disabled")

    def check(self) -> None:
        payment = self.table.selected()
        if not payment:
            return
        self.check_button.configure(state="disabled", text="Mengecek…")

        def done(result: dict[str, Any]) -> None:
            if not self.winfo_exists():
                return
            self.check_button.configure(text="Cek status ke penyedia")
            self.toast(f"{result['reference']}: {status_label(result['status'])}.", "success")
            self.reload()

        def failed(error: Exception) -> None:
            if not self.winfo_exists():
                return
            self.check_button.configure(state="normal", text="Cek status ke penyedia")
            self.toast(error.first_message() if isinstance(error, ApiError) else str(error), "error")

        self.app.run_async(lambda: self.app.api.check_payment(payment["id"]), done, failed)
