"""Laporan operasional: per tenant, per hari, per jam; waktu proses; jam tersibuk; ekspor CSV."""

from __future__ import annotations

import tkinter as tk
from datetime import date
from tkinter import filedialog, ttk
from typing import Any

from ...api import ApiError
from ...formatting import rupiah
from ...report_logic import (
    EXPORT_KINDS,
    bar_heights,
    chart_hours,
    export_filename,
    hour_label,
    minutes_label,
    parse_range,
    preset_range,
)
from .. import theme
from ..widgets import DataTable
from .base import Page, stat_card

PRESETS = [("today", "Hari ini"), ("yesterday", "Kemarin"), ("7days", "7 hari"), ("month", "Bulan ini"),
           ("last_month", "Bulan lalu")]


class ReportsPage(Page):
    title = "Laporan"
    description = ("Pesanan lunas, pendapatan, waktu proses (dibayar → siap diambil), dan jam tersibuk. "
                   "Pendapatan tidak menghitung pembayaran atas pesanan yang sudah kedaluwarsa/dibatalkan.")

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.tenants: list[dict[str, Any]] = []
        self.report: dict[str, Any] | None = None
        self.range: tuple[date, date] = preset_range("today")

        self.action("Ekspor CSV…", self.export, "Primary.TButton")

        filters = tk.Frame(self.body, bg=theme.BG)
        filters.pack(fill="x", pady=(0, 10))
        tk.Label(filters, text="Dari", bg=theme.BG, font=theme.font(10, "bold")).pack(side="left")
        self.from_var = tk.StringVar(value=self.range[0].isoformat())
        ttk.Entry(filters, textvariable=self.from_var, width=11).pack(side="left", padx=(6, 10))
        tk.Label(filters, text="Sampai", bg=theme.BG, font=theme.font(10, "bold")).pack(side="left")
        self.to_var = tk.StringVar(value=self.range[1].isoformat())
        ttk.Entry(filters, textvariable=self.to_var, width=11).pack(side="left", padx=(6, 10))
        if self.is_pengelola:
            self.tenant_combo = ttk.Combobox(filters, values=["Semua tenant"], state="readonly", width=26)
            self.tenant_combo.current(0)
            self.tenant_combo.pack(side="left", padx=(0, 10))
        ttk.Button(filters, text="Tampilkan", command=self.reload).pack(side="left")
        for key, label in reversed(PRESETS):
            ttk.Button(filters, text=label, command=lambda k=key: self._preset(k)).pack(side="right", padx=(4, 0))

        self.error = tk.Label(self.body, text="", bg=theme.DANGER_LIGHT, fg=theme.DANGER, font=theme.font(9),
                              anchor="w", padx=12, pady=6)

        self.cards = tk.Frame(self.body, bg=theme.BG)
        self.cards.pack(fill="x", pady=(0, 12))
        self.card_paid = stat_card(self.cards, "Pesanan lunas", "–")
        self.card_revenue = stat_card(self.cards, "Pendapatan", "–")
        self.card_process = stat_card(self.cards, "Waktu proses rata-rata", "–")
        self.card_busy = stat_card(self.cards, "Jam tersibuk", "–")
        for index, card in enumerate((self.card_paid, self.card_revenue, self.card_process, self.card_busy)):
            card.grid(row=0, column=index, sticky="nsew", padx=(0 if index == 0 else 12, 0))
            self.cards.grid_columnconfigure(index, weight=1, uniform="cards")

        chart_box = tk.Frame(self.body, bg=theme.SURFACE, padx=14, pady=10, highlightthickness=1,
                             highlightbackground=theme.BORDER)
        chart_box.pack(fill="x", pady=(0, 12))
        tk.Label(chart_box, text="Pesanan lunas per jam", bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(10, "bold"),
                 anchor="w").pack(fill="x")
        self.chart = tk.Canvas(chart_box, height=150, bg=theme.SURFACE, highlightthickness=0)
        self.chart.pack(fill="x", pady=(6, 0))
        self.chart.bind("<Configure>", lambda e: self._draw_chart())

        tables = tk.Frame(self.body, bg=theme.BG)
        tables.pack(fill="both", expand=True)
        left = tk.Frame(tables, bg=theme.BG)
        left.pack(side="left", fill="both", expand=True)
        right = tk.Frame(tables, bg=theme.BG)
        right.pack(side="left", fill="both", expand=True, padx=(12, 0))
        tk.Label(left, text="Per tenant", bg=theme.BG, font=theme.font(10, "bold"), anchor="w").pack(fill="x")
        self.tenant_table = DataTable(left, [
            ("code", "Kode", 55, "w"), ("name", "Tenant", 150, "w"), ("paid", "Lunas", 60, "e"),
            ("done", "Selesai", 60, "e"), ("lost", "Batal/Habis", 80, "e"), ("revenue", "Pendapatan", 110, "e"),
            ("avg", "Rata² proses", 90, "e"), ("median", "Median", 80, "e"), ("busy", "Tersibuk", 70, "e"),
        ], height=8)
        self.tenant_table.pack(fill="both", expand=True)
        tk.Label(right, text="Per hari", bg=theme.BG, font=theme.font(10, "bold"), anchor="w").pack(fill="x")
        self.daily_table = DataTable(right, [
            ("date", "Tanggal", 90, "w"), ("total", "Dibuat", 60, "e"), ("paid", "Lunas", 60, "e"),
            ("revenue", "Pendapatan", 110, "e"), ("avg", "Rata² proses", 90, "e"),
        ], height=8)
        self.daily_table.pack(fill="both", expand=True)

        if self.is_pengelola:
            self.app.run_async(self.app.api.tenants, self._tenants_loaded)
        self.reload()

    # ------------------------------------------------------------- filter
    def _tenants_loaded(self, tenants: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.tenants = tenants
        self.tenant_combo.configure(values=["Semua tenant"] + [f"{t['code']} · {t['name']}" for t in tenants])

    def _tenant_id(self) -> int | None:
        if not self.is_pengelola:
            return None
        index = self.tenant_combo.current()
        return self.tenants[index - 1]["id"] if 0 < index <= len(self.tenants) else None

    def _preset(self, key: str) -> None:
        start, end = preset_range(key)
        self.from_var.set(start.isoformat())
        self.to_var.set(end.isoformat())
        self.reload()

    def _read_range(self) -> tuple[date, date] | None:
        try:
            self.range = parse_range(self.from_var.get(), self.to_var.get())
        except ValueError as error:
            self._show_error(str(error))
            return None
        return self.range

    # ---------------------------------------------------------------- data
    def reload(self) -> None:
        selected = self._read_range()
        if selected is None:
            return
        start, end = selected
        tenant_id = self._tenant_id()
        self.app.run_async(lambda: self.app.api.reports(start.isoformat(), end.isoformat(), tenant_id),
                           self._loaded, self._failed)

    def _show_error(self, message: str) -> None:
        self.error.configure(text=message)
        self.error.pack(fill="x", before=self.cards, pady=(0, 10))

    def _failed(self, error: Exception) -> None:
        if self.winfo_exists():
            self._show_error(error.first_message() if isinstance(error, ApiError) else str(error))

    def _loaded(self, report: dict[str, Any]) -> None:
        if not self.winfo_exists():
            return
        self.error.pack_forget()
        self.report = report
        totals = report["totals"]
        self.card_paid.value_label.configure(text=f"{totals['paid_orders']} / {totals['total_orders']}")
        self.card_revenue.value_label.configure(text=rupiah(totals["total_revenue"]))
        self.card_process.value_label.configure(text=minutes_label(totals["avg_processing_seconds"]))
        self.card_busy.value_label.configure(text=hour_label(totals["busiest_hour"]))

        self.tenant_table.set_rows(
            [{"id": row["tenant"]["id"], **row} for row in report["tenants"]],
            lambda r: (
                r["tenant"]["code"], r["tenant"]["name"], r["paid_orders"], r["completed_orders"],
                r["cancelled_orders"] + r["expired_orders"], rupiah(r["total_revenue"]),
                minutes_label(r["avg_processing_seconds"]), minutes_label(r["median_processing_seconds"]),
                "–" if r["busiest_hour"] is None else f"{r['busiest_hour']:02d}.00",
            ),
            lambda r: () if r["tenant"]["is_active"] else ("muted",),
        )
        self.daily_table.set_rows(
            [{"id": row["date"], **row} for row in report["daily"]],
            lambda r: (r["date"], r["total_orders"], r["paid_orders"], rupiah(r["total_revenue"]),
                       minutes_label(r["avg_processing_seconds"])),
        )
        self._draw_chart()

    def _draw_chart(self) -> None:
        canvas = self.chart
        canvas.delete("all")
        if not self.report:
            return
        hourly = self.report["totals"]["hourly_orders"]
        hours = list(chart_hours(hourly))
        width = max(canvas.winfo_width(), 300)
        height = int(canvas.cget("height") or 150)
        top, bottom, left = 16, 22, 8
        slot = (width - left * 2) / len(hours)
        values = [hourly[h] for h in hours]
        busiest = self.report["totals"]["busiest_hour"]
        for index, (hour, bar) in enumerate(zip(hours, bar_heights(values, height - top - bottom), strict=True)):
            x0 = left + index * slot + slot * 0.18
            x1 = left + (index + 1) * slot - slot * 0.18
            y1 = height - bottom
            color = theme.BRAND if hour == busiest else "#93c5fd"
            if bar > 0:
                canvas.create_rectangle(x0, y1 - bar, x1, y1, fill=color, outline="")
                canvas.create_text((x0 + x1) / 2, y1 - bar - 8, text=str(hourly[hour]), fill=theme.TEXT,
                                   font=theme.font(8))
            canvas.create_text((x0 + x1) / 2, height - 10, text=f"{hour:02d}", fill=theme.MUTED, font=theme.font(8))
        canvas.create_line(left, height - bottom, width - left, height - bottom, fill=theme.BORDER)
        if not any(values):
            canvas.create_text(width / 2, height / 2 - 8, text="Belum ada pesanan lunas pada rentang ini.",
                               fill=theme.MUTED, font=theme.font(10))

    # --------------------------------------------------------------- ekspor
    def export(self) -> None:
        selected = self._read_range()
        if selected is None:
            return
        dialog = tk.Toplevel(self.app)
        dialog.title("Ekspor laporan")
        dialog.configure(bg=theme.SURFACE, padx=20, pady=16)
        dialog.transient(self.app)
        tk.Label(dialog, text="Pilih isi file CSV (dapat dibuka di Excel):", bg=theme.SURFACE,
                 font=theme.font(10, "bold")).pack(anchor="w")
        choice = tk.StringVar(value=EXPORT_KINDS[0][1])
        combo = ttk.Combobox(dialog, textvariable=choice, values=[label for _, label in EXPORT_KINDS], state="readonly",
                             width=32)
        combo.pack(fill="x", pady=(8, 12))

        def save() -> None:
            kind = next(key for key, label in EXPORT_KINDS if label == choice.get())
            dialog.destroy()
            self._export(kind, *selected)

        buttons = tk.Frame(dialog, bg=theme.SURFACE)
        buttons.pack(fill="x")
        ttk.Button(buttons, text="Simpan…", style="Primary.TButton", command=save).pack(side="right")
        ttk.Button(buttons, text="Batal", command=dialog.destroy).pack(side="right", padx=(0, 8))

    def _export(self, kind: str, start: date, end: date) -> None:
        path = filedialog.asksaveasfilename(parent=self, defaultextension=".csv",
                                            initialfile=export_filename(kind, start, end),
                                            filetypes=[("CSV (Excel)", "*.csv")])
        if not path:
            return
        tenant_id = self._tenant_id()

        def work() -> str:
            content = self.app.api.export_report(start.isoformat(), end.isoformat(), tenant_id, kind)
            with open(path, "wb") as handle:
                handle.write(content)
            return path

        self.app.run_async(work, lambda saved: self.toast(f"Laporan disimpan ke {saved}", "success"),
                           lambda error: self.toast(error.first_message() if isinstance(error, ApiError)
                                                    else f"Gagal menyimpan: {error}", "error"))
