"""Antrean pesanan staf tenant: tiga kolom dengan tombol besar (≥ 60 px).

Pembaruan: event `order.changed` dari kanal privat tenant (WebSocket) memicu muat
ulang seketika. Polling tetap berjalan sebagai cadangan: 30 detik bila WebSocket
tersambung (juga memperbarui tanda "terlambat"), 10 detik bila terputus.
"""

from __future__ import annotations

import tkinter as tk
from typing import Any

from ...api import ApiError
from ...formatting import ago, clock
from ...queue_logic import COLUMNS, Column, QueueWatcher, group_by_status, type_label
from .. import theme
from ..widgets import ScrollableFrame, confirm
from .base import Page

COLUMN_BG = "#f1f5f9"


class QueuePage(Page):
    title = "Antrean Pesanan"
    description = "Pesanan yang sudah dibayar, urut dari yang paling lama. Pesanan baru muncul otomatis."

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.orders: list[dict[str, Any]] | None = None
        self.pending: set[int] = set()
        self.watcher = QueueWatcher()

        self.late_badge = tk.Label(self.actions, text="", bg="#fee2e2", fg="#b91c1c", font=theme.font(10, "bold"), padx=10, pady=3)
        self.action("Muat ulang", self.reload)

        self.warning = tk.Label(self.body, text="", bg=theme.WARNING_LIGHT, fg=theme.WARNING_TEXT, font=theme.font(9),
                                anchor="w", padx=12, pady=6)
        self.board = tk.Frame(self.body, bg=theme.BG)
        self.board.pack(fill="both", expand=True)

        self.columns: dict[str, tuple[tk.Label, ScrollableFrame]] = {}
        for index, column in enumerate(COLUMNS):
            frame = tk.Frame(self.board, bg=COLUMN_BG, padx=10, pady=10)
            frame.grid(row=0, column=index, sticky="nsew", padx=(0 if index == 0 else 12, 0))
            self.board.grid_columnconfigure(index, weight=1, uniform="queue")
            header = tk.Frame(frame, bg=COLUMN_BG)
            header.pack(fill="x", pady=(0, 8))
            titles = tk.Frame(header, bg=COLUMN_BG)
            titles.pack(side="left")
            tk.Label(titles, text=column.title, bg=COLUMN_BG, fg=theme.TEXT, font=theme.font(13, "bold"), anchor="w").pack(fill="x")
            tk.Label(titles, text=column.hint, bg=COLUMN_BG, fg=theme.MUTED, font=theme.font(9), anchor="w").pack(fill="x")
            count = tk.Label(header, text="0", bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(11, "bold"), padx=10, pady=2)
            count.pack(side="right")
            scroll = ScrollableFrame(frame, bg=COLUMN_BG)
            scroll.pack(fill="both", expand=True)
            self.columns[column.status] = (count, scroll)
        self.board.grid_rowconfigure(0, weight=1)

        self.listen("order.changed", lambda data: self.debounce("reload", 250, self.reload))
        self.every(lambda: 30000 if app.realtime_connected else 10000, self.reload)
        self.reload()

    # ---------------------------------------------------------------- data
    def reload(self) -> None:
        self.app.run_async(lambda: self.app.api.orders("active"), self._loaded, self._failed)

    def _loaded(self, orders: list[dict[str, Any]]) -> None:
        if not self.winfo_exists():
            return
        self.warning.pack_forget()
        self.orders = orders
        self._notify(orders)
        self._render()

    def _failed(self, error: Exception) -> None:
        if not self.winfo_exists():
            return
        message = error.first_message() if isinstance(error, ApiError) else str(error)
        if self.orders is None:
            self.warning.configure(text=message, bg=theme.DANGER_LIGHT, fg=theme.DANGER)
        else:
            self.warning.configure(text=f"Gagal memperbarui antrean ({message}). Data di bawah mungkin belum terbaru.",
                                   bg=theme.WARNING_LIGHT, fg=theme.WARNING_TEXT)
        self.warning.pack(fill="x", before=self.board, pady=(0, 10))

    def _notify(self, orders: list[dict[str, Any]]) -> None:
        new, late = self.watcher.update(orders)
        if new:
            numbers = ", ".join(order["order_number"] for order in new)
            self.app.notifier.notify("Pesanan baru", numbers)
            self.toast(f"Pesanan baru: {numbers}")
        for order in late:
            self.app.notifier.notify(
                "Pengingat pesanan",
                f"{order['order_number']} sudah melewati 1,5× estimasi ({order['estimated_minutes']} mnt).",
                danger=True,
            )

    # ------------------------------------------------------------ tampilan
    def _render(self) -> None:
        orders = self.orders or []
        late_count = sum(1 for order in orders if order.get("is_late"))
        if late_count:
            self.late_badge.configure(text=f"{late_count} terlambat")
            self.late_badge.pack(side="left", padx=(0, 4), before=self.actions.winfo_children()[-1])
        else:
            self.late_badge.pack_forget()

        groups = group_by_status(orders)
        for column in COLUMNS:
            count, scroll = self.columns[column.status]
            items = groups[column.status]
            count.configure(text=str(len(items)))
            for child in scroll.inner.winfo_children():
                child.destroy()
            if not items:
                tk.Label(scroll.inner, text="Kosong", bg=COLUMN_BG, fg="#94a3b8", font=theme.font(10), pady=24).pack(fill="x")
            for order in items:
                self._card(scroll.inner, order, column).pack(fill="x", pady=(0, 10), padx=2)

    def _card(self, parent: tk.Misc, order: dict[str, Any], column: Column) -> tk.Frame:
        late = bool(order.get("is_late"))
        outer = tk.Frame(parent, bg=theme.DANGER if late else theme.BORDER, padx=2 if late else 1, pady=2 if late else 1)
        card = tk.Frame(outer, bg=theme.SURFACE, padx=14, pady=12)
        card.pack(fill="both", expand=True)

        top = tk.Frame(card, bg=theme.SURFACE)
        top.pack(fill="x")
        left = tk.Frame(top, bg=theme.SURFACE)
        left.pack(side="left")
        tk.Label(left, text=order["order_number"], bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(24, "bold", theme.MONO),
                 anchor="w").pack(fill="x")
        tk.Label(left, text=f"Dibayar {clock(order.get('paid_at'))} · {ago(order.get('paid_at'))}", bg=theme.SURFACE,
                 fg=theme.MUTED, font=theme.font(9), anchor="w").pack(fill="x")
        takeaway = order.get("type") == "TAKEAWAY"
        tk.Label(top, text=type_label(order).replace(" · ", "\n"), bg="#e0f2fe" if takeaway else "#ede9fe",
                 fg="#075985" if takeaway else "#5b21b6", font=theme.font(9, "bold"), padx=8, pady=4,
                 justify="right").pack(side="right", anchor="n")

        if late:
            tk.Label(card, text=f"Terlambat: lewat 1,5× estimasi ({order['estimated_minutes']} mnt)", bg=theme.DANGER_LIGHT,
                     fg="#b91c1c", font=theme.font(9, "bold"), anchor="w", padx=8, pady=4).pack(fill="x", pady=(8, 0))

        items = tk.Frame(card, bg=theme.SURFACE)
        items.pack(fill="x", pady=(10, 0))
        tk.Frame(items, bg=theme.BORDER, height=1).pack(fill="x", pady=(0, 8))
        for item in order.get("items", []):
            tk.Label(items, text=f"{item['quantity']}×  {item['menu_name']}", bg=theme.SURFACE, fg=theme.TEXT,
                     font=theme.font(11, "bold"), anchor="w", justify="left", wraplength=320).pack(fill="x")
            if item.get("note"):
                tk.Label(items, text=f"Catatan: {item['note']}", bg="#fffbeb", fg="#78350f", font=theme.font(10),
                         anchor="w", justify="left", wraplength=320, padx=6, pady=2).pack(fill="x", pady=(2, 4))

        busy = order["id"] in self.pending
        tk.Button(card, text="Memproses…" if busy else column.action_label, state="disabled" if busy else "normal",
                  bg=column.color, fg="white", activebackground=column.color, activeforeground="white",
                  disabledforeground="#e2e8f0", relief="flat", font=theme.font(15, "bold"), pady=14, cursor="hand2",
                  command=lambda: self._act(order, column)).pack(fill="x", pady=(12, 0))
        return outer

    # ---------------------------------------------------------------- aksi
    def _act(self, order: dict[str, Any], column: Column) -> None:
        if order["id"] in self.pending:
            return
        if column.confirm and not confirm(
            self, f"Pesanan {order['order_number']} sudah diambil?",
            "Pastikan nomor pada layar pelanggan sama. Pesanan akan ditutup (SELESAI) dan hilang dari antrean.",
        ):
            return

        self.pending.add(order["id"])
        self._render()

        def done(_: Any) -> None:
            self.pending.discard(order["id"])
            if column.next_status == "SELESAI":
                self.toast(f"{order['order_number']} sudah diambil.", "success")
            self.reload()

        def failed(error: Exception) -> None:
            self.pending.discard(order["id"])
            self.toast(error.first_message() if isinstance(error, ApiError) else str(error), "error")
            self.reload()

        self.app.run_async(lambda: self.app.api.set_order_status(order["id"], column.next_status), done, failed)
