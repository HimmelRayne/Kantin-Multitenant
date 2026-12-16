"""Halaman login pengelola & staf tenant."""

from __future__ import annotations

import tkinter as tk
from tkinter import ttk
from typing import Any

from ..api import ApiError
from . import theme


class LoginView(tk.Frame):
    def __init__(self, app: Any, message: str | None = None):
        super().__init__(app, bg="#f1f5f9")
        self.app = app

        card = tk.Frame(self, bg=theme.SURFACE, padx=36, pady=32, highlightthickness=1, highlightbackground=theme.BORDER)
        card.place(relx=0.5, rely=0.5, anchor="center")

        tk.Label(card, text="KANTIN KAMPUS", bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(9, "bold")).pack(anchor="w")
        tk.Label(card, text="Masuk Admin", bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(20, "bold")).pack(anchor="w")
        tk.Label(card, text="Untuk pengelola kantin dan staf tenant.", bg=theme.SURFACE, fg=theme.MUTED,
                 font=theme.font(10)).pack(anchor="w", pady=(0, 16))

        self.username = tk.StringVar()
        self.password = tk.StringVar()
        tk.Label(card, text="Username", bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(10, "bold")).pack(anchor="w")
        user_entry = ttk.Entry(card, textvariable=self.username, width=36)
        user_entry.pack(fill="x", pady=(4, 12))
        tk.Label(card, text="Kata sandi", bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(10, "bold")).pack(anchor="w")
        ttk.Entry(card, textvariable=self.password, show="•", width=36).pack(fill="x", pady=(4, 12))

        self.error = tk.Label(card, text=message or "", bg=theme.DANGER_LIGHT if message else theme.SURFACE,
                              fg=theme.DANGER, font=theme.font(9), wraplength=300, justify="left")
        self.error.pack(fill="x")

        self.button = tk.Button(card, text="Masuk", bg=theme.BRAND, fg="white", activebackground=theme.BRAND_DARK,
                                activeforeground="white", relief="flat", font=theme.font(11, "bold"), pady=10,
                                cursor="hand2", command=self.submit)
        self.button.pack(fill="x", pady=(16, 0))

        server = tk.Frame(self, bg="#f1f5f9")
        server.place(relx=0.5, rely=1.0, anchor="s", y=-16)
        self.server_label = tk.Label(server, text=f"Server: {app.config_data.api_url}", bg="#f1f5f9", fg=theme.MUTED,
                                     font=theme.font(9))
        self.server_label.pack(side="left")
        tk.Button(server, text="Pengaturan server", relief="flat", bg="#f1f5f9", fg=theme.BRAND, cursor="hand2",
                  activebackground="#e2e8f0", font=theme.font(9, "bold"), command=self.open_server_settings
                  ).pack(side="left", padx=(8, 0))

        self.bind_all("<Return>", lambda e: self.submit())
        user_entry.focus_set()

    def open_server_settings(self) -> None:
        from ..api import ApiClient
        from ..config import normalize_api_url
        from .widgets import FormDialog

        def check(values: dict[str, Any]) -> str:
            url = normalize_api_url(values["api_url"])
            try:
                ApiClient(url, timeout=5).get("/health")
            except ApiError as error:
                raise ValueError(f"Server di {url} tidak menjawab ({error.message}). Periksa alamat, "
                                 "pastikan backend berjalan dan port 8000 diizinkan firewall.") from None
            return url

        def done(url: str) -> None:
            self.app.change_server(url)
            if self.winfo_exists():
                self.server_label.configure(text=f"Server: {url}")
            self.app.toast.show("Alamat server disimpan.", "success")

        FormDialog(self.app, "Pengaturan server", [
            {"name": "api_url", "label": "Alamat API backend",
             "hint": "Contoh: http://192.168.1.10:8000/api/v1 (komputer server di jaringan kantin) atau "
                     "https://kantin.kampus.ac.id/api/v1. Alamat WebSocket diambil otomatis dari server."},
        ], {"api_url": self.app.config_data.api_url}, check, done, submit_label="Uji & simpan",
            note="Pengaturan disimpan untuk akun Windows ini.")

    def submit(self) -> None:
        if str(self.button.cget("state")) == "disabled":
            return
        username, password = self.username.get().strip(), self.password.get()
        if not username or not password:
            self._show_error("Username dan kata sandi wajib diisi.")
            return
        self.button.configure(state="disabled", text="Memproses…")
        self.app.login(username, password, self._failed)

    def _failed(self, error: Exception) -> None:
        if not self.winfo_exists():
            return
        self.button.configure(state="normal", text="Masuk")
        self._show_error(error.first_message() if isinstance(error, ApiError) else str(error))

    def _show_error(self, message: str) -> None:
        self.error.configure(text=message, bg=theme.DANGER_LIGHT)

    def destroy(self) -> None:
        self.unbind_all("<Return>")
        super().destroy()
