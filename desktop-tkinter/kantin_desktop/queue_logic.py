"""Logika antrean staf yang tidak bergantung pada Tkinter (mudah diuji)."""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any

Order = dict[str, Any]


@dataclass(frozen=True)
class Column:
    status: str
    title: str
    hint: str
    action_label: str
    next_status: str
    color: str
    confirm: bool = False


COLUMNS: tuple[Column, ...] = (
    Column("DIBAYAR", "Baru", "Sudah dibayar, belum dimasak", "Mulai Masak", "DIMASAK", "#2563eb"),
    Column("DIMASAK", "Dimasak", "Sedang disiapkan", "Siap Diambil", "SIAP_DIAMBIL", "#059669"),
    Column("SIAP_DIAMBIL", "Siap Diambil", "Menunggu pelanggan mengambil", "Sudah Diambil", "SELESAI", "#334155", confirm=True),
)


def group_by_status(orders: list[Order]) -> dict[str, list[Order]]:
    groups: dict[str, list[Order]] = {column.status: [] for column in COLUMNS}
    for order in orders:
        if order.get("status") in groups:
            groups[order["status"]].append(order)
    return groups


def type_label(order: Order) -> str:
    if order.get("type") == "TAKEAWAY":
        return "Bawa pulang"
    table = order.get("table") or {}
    return f"Makan di tempat · Meja {table['number']}" if table.get("number") else "Makan di tempat · Meja belum ditautkan"


class QueueWatcher:
    """Mendeteksi pesanan baru dan pesanan yang baru terlambat sejak pembaruan sebelumnya.

    Pembaruan pertama hanya menjadi acuan (tidak dianggap pesanan baru), tetapi pesanan
    yang sudah terlambat tetap dilaporkan agar staf diingatkan.
    """

    def __init__(self) -> None:
        self._known: set[int] | None = None
        self._late_notified: set[int] = set()

    def update(self, orders: list[Order]) -> tuple[list[Order], list[Order]]:
        ids = {order["id"] for order in orders}
        if self._known is None:
            new: list[Order] = []
            self._known = set(ids)
        else:
            new = [order for order in orders if order["id"] not in self._known]
            self._known |= ids

        late = [o for o in orders if o.get("is_late") and o["id"] not in self._late_notified]
        self._late_notified |= {o["id"] for o in late}
        return new, late
