"""Kelola meja & QR (khusus pengelola).

Setiap meja punya QR berisi tautan acak `/meja/{qr_token}`. Pelanggan memindai QR
meja setelah membayar untuk menautkan pesanan makan di tempat ke meja tersebut.
"""

from __future__ import annotations

import os
import tempfile
from pathlib import Path
import tkinter as tk
import webbrowser
from tkinter import filedialog, ttk
from typing import Any

from ...api import ApiError
from ...qr import build_print_html, make_qr_png, png_base64, qr_available
from .. import theme
from ..widgets import DataTable, FormDialog, confirm
from .base import Page

TABLE_FIELDS = [
    {"name": "number", "label": "Nomor meja", "hint": "Huruf besar/angka/tanda hubung, maks. 10 karakter. Mis. A01"},
    {"name": "is_active", "label": "Aktif (QR dapat dipakai)", "kind": "check"},
]


class TablesPage(Page):
    title = "Meja & QR"
    description = ("QR katalog ditempel di area kantin; QR meja ditempel di tiap meja. Pelanggan makan di tempat "
                   "memindai QR meja setelah membayar agar staf tahu letak mejanya.")

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, app, user, shell)
        self.tables: list[dict[str, Any]] = []
        self.catalog_url = ""
        self._image: tk.PhotoImage | None = None

        self.action("Cetak semua QR", self.print_all)
        self.action("Tambah meja", self.add, "Primary.TButton")

        if not qr_available():
            tk.Label(self.body, text="Paket 'qrcode' belum terpasang (pip install -r requirements.txt); gambar QR tidak "
                                     "dapat dibuat, tetapi data meja tetap bisa dikelola.", bg=theme.WARNING_LIGHT,
                     fg=theme.WARNING_TEXT, font=theme.font(9), anchor="w", padx=12, pady=6).pack(fill="x", pady=(0, 10))

        toolbar = tk.Frame(self.body, bg=theme.BG)
        toolbar.pack(fill="x", pady=(0, 8))
        self.edit_button = ttk.Button(toolbar, text="Ubah", command=self.edit, state="disabled")
        self.regen_button = ttk.Button(toolbar, text="Buat ulang QR", command=self.regenerate, state="disabled")
        self.save_button = ttk.Button(toolbar, text="Simpan QR (PNG)", command=self.save_png, state="disabled")
        for button in (self.edit_button, self.regen_button, self.save_button):
            button.pack(side="left", padx=(0, 8))

        split = tk.Frame(self.body, bg=theme.BG)
        split.pack(fill="both", expand=True)
        self.table = DataTable(split, [
            ("number", "Meja", 90, "w"), ("status", "Status", 90, "w"), ("url", "Tautan QR", 420, "w"),
        ])
        self.table.pack(side="left", fill="both", expand=True)
        self.table.on_select(self._selected)
        self.table.on_double_click(self.edit)

        preview = tk.Frame(split, bg=theme.SURFACE, width=300, padx=16, pady=16, highlightthickness=1,
                           highlightbackground=theme.BORDER)
        preview.pack(side="right", fill="y", padx=(16, 0))
        preview.pack_propagate(False)
        self.preview_title = tk.Label(preview, text="Pilih meja", bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(14, "bold"))
        self.preview_title.pack()
        self.preview_image = tk.Label(preview, bg=theme.SURFACE)
        self.preview_image.pack(pady=12)
        self.preview_url = tk.Label(preview, text="", bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(8), wraplength=260)
        self.preview_url.pack()
        self.catalog_label = tk.Label(preview, text="", bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(8), wraplength=260,
                                      justify="left")
        self.catalog_label.pack(side="bottom", fill="x")

        self.reload()

    # ---------------------------------------------------------------- data
    def reload(self) -> None:
        self.app.run_async(self.app.api.tables, self._loaded)

    def _loaded(self, result: dict[str, Any]) -> None:
        if not self.winfo_exists():
            return
        self.tables = result.get("data", [])
        self.catalog_url = (result.get("meta") or {}).get("catalog_url", "")
        self.catalog_label.configure(text=f"QR katalog: {self.catalog_url}")
        self.table.set_rows(
            self.tables,
            lambda t: (t["number"], "Aktif" if t["is_active"] else "Nonaktif", t["qr_url"]),
            lambda t: () if t["is_active"] else ("muted",),
        )
        self._selected()

    def _selected(self) -> None:
        table = self.table.selected()
        for button in (self.edit_button, self.regen_button):
            button.configure(state="normal" if table else "disabled")
        self.save_button.configure(state="normal" if table and qr_available() else "disabled")
        if not table:
            self.preview_title.configure(text="Pilih meja")
            self.preview_image.configure(image="", text="")
            self.preview_url.configure(text="")
            return
        self.preview_title.configure(text=f"Meja {table['number']}" + ("" if table["is_active"] else " (nonaktif)"))
        self.preview_url.configure(text=table["qr_url"])
        if qr_available():
            self._image = tk.PhotoImage(data=png_base64(make_qr_png(table["qr_url"], box_size=6)))
            self.preview_image.configure(image=self._image, text="")
        else:
            self.preview_image.configure(image="", text="(QR tidak tersedia)")

    # ---------------------------------------------------------------- aksi
    def add(self) -> None:
        FormDialog(self.app, "Tambah meja", TABLE_FIELDS, {"is_active": True},
                   lambda v: self.app.api.create_table(v),
                   lambda t: (self.toast(f"Meja {t['number']} ditambahkan.", "success"), self.reload()))

    def edit(self) -> None:
        table = self.table.selected()
        if not table:
            return
        FormDialog(self.app, f"Ubah meja {table['number']}", TABLE_FIELDS, table,
                   lambda v: self.app.api.update_table(table["id"], v),
                   lambda t: (self.toast(f"Meja {t['number']} disimpan.", "success"), self.reload()))

    def regenerate(self) -> None:
        table = self.table.selected()
        if not table or not confirm(
            self, "Buat ulang QR",
            f"Buat QR baru untuk meja {table['number']}? QR lama langsung tidak berlaku dan harus diganti dengan cetakan baru.",
        ):
            return
        self.app.run_async(lambda: self.app.api.regenerate_table_qr(table["id"]),
                           lambda t: (self.toast(f"QR meja {t['number']} diperbarui. Cetak ulang QR-nya.", "success"),
                                      self.reload()))

    def save_png(self) -> None:
        table = self.table.selected()
        if not table:
            return
        path = filedialog.asksaveasfilename(parent=self, defaultextension=".png", initialfile=f"QR-Meja-{table['number']}.png",
                                            filetypes=[("Gambar PNG", "*.png")])
        if not path:
            return
        try:
            with open(path, "wb") as handle:
                handle.write(make_qr_png(table["qr_url"], box_size=12, border=4))
        except OSError as error:
            self.toast(f"Gagal menyimpan: {error}", "error")
            return
        self.toast(f"QR disimpan ke {path}", "success")

    def print_all(self) -> None:
        if not qr_available():
            self.toast("Paket 'qrcode' belum terpasang.", "error")
            return
        if not self.catalog_url:
            self.toast("Data meja belum dimuat.", "error")
            return
        try:
            page = build_print_html(self.catalog_url, self.tables)
            handle, path = tempfile.mkstemp(prefix="qr-kantin-", suffix=".html")
            with os.fdopen(handle, "w", encoding="utf-8") as file:
                file.write(page)
        except (OSError, ApiError) as error:
            self.toast(f"Gagal membuat lembar cetak: {error}", "error")
            return
        webbrowser.open(Path(path).as_uri())
        self.toast("Lembar QR dibuka di browser. Tekan Ctrl+P untuk mencetak.", "success")
