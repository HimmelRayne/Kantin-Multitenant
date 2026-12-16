"""Warna, huruf, dan gaya ttk aplikasi."""

from __future__ import annotations

import tkinter as tk
from tkinter import ttk

FONT = "Segoe UI"
MONO = "Consolas"

BG = "#f8fafc"
SURFACE = "#ffffff"
BORDER = "#e2e8f0"
TEXT = "#0f172a"
MUTED = "#64748b"
BRAND = "#2563eb"
BRAND_DARK = "#1d4ed8"
BRAND_LIGHT = "#eff6ff"
DANGER = "#dc2626"
DANGER_LIGHT = "#fef2f2"
SUCCESS = "#059669"
WARNING_LIGHT = "#fffbeb"
WARNING_TEXT = "#92400e"

LOAD_COLORS = {
    "LANCAR": ("#d1fae5", "#065f46"),
    "RAMAI": ("#fef3c7", "#92400e"),
    "PENUH": ("#fee2e2", "#991b1b"),
}

STATUS_COLORS = {
    "BERHASIL": ("#d1fae5", "#065f46"),
    "PENDING": ("#fef3c7", "#92400e"),
    "GAGAL": ("#fee2e2", "#991b1b"),
    "KEDALUWARSA": ("#e2e8f0", "#334155"),
    "DIBATALKAN": ("#e2e8f0", "#334155"),
}


def font(size: int = 10, weight: str = "normal", family: str = FONT) -> tuple[str, int, str]:
    return (family, size, weight)


def apply(root: tk.Tk) -> None:
    root.configure(bg=BG)
    style = ttk.Style(root)
    try:
        style.theme_use("clam")
    except tk.TclError:
        pass

    style.configure(".", font=font(10), background=BG, foreground=TEXT)
    style.configure("TFrame", background=BG)
    style.configure("Surface.TFrame", background=SURFACE)
    style.configure("TLabel", background=BG, foreground=TEXT)
    style.configure("Surface.TLabel", background=SURFACE)
    style.configure("Muted.TLabel", foreground=MUTED)
    style.configure("Title.TLabel", font=font(16, "bold"))
    style.configure("TEntry", padding=6)
    style.configure("TCombobox", padding=4)
    style.configure("TCheckbutton", background=SURFACE)

    style.configure("TButton", padding=(14, 7), font=font(10, "bold"))
    style.configure("Primary.TButton", background=BRAND, foreground="white", bordercolor=BRAND)
    style.map("Primary.TButton", background=[("active", BRAND_DARK), ("disabled", "#93c5fd")])
    style.configure("Danger.TButton", background=DANGER, foreground="white", bordercolor=DANGER)
    style.map("Danger.TButton", background=[("active", "#b91c1c")])

    style.configure("Treeview", rowheight=30, font=font(10), fieldbackground=SURFACE, background=SURFACE)
    style.configure("Treeview.Heading", font=font(9, "bold"), foreground=MUTED, padding=(6, 6))
    style.map("Treeview", background=[("selected", BRAND_LIGHT)], foreground=[("selected", TEXT)])
