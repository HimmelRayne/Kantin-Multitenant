"""Kelas dasar halaman: judul, tombol aksi, pendengar real-time, dan timer."""

from __future__ import annotations

import tkinter as tk
from tkinter import ttk
from typing import Any, Callable

from .. import theme


class Page(tk.Frame):
    title = ""
    description = ""

    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any):
        super().__init__(master, bg=theme.BG)
        self.app = app
        self.user = user
        self.shell = shell
        self._cleanups: list[Callable[[], None]] = []
        self._timers: dict[str, str] = {}

        header = tk.Frame(self, bg=theme.BG)
        header.pack(fill="x", pady=(0, 16))
        titles = tk.Frame(header, bg=theme.BG)
        titles.pack(side="left", fill="x", expand=True)
        tk.Label(titles, text=self.title, bg=theme.BG, fg=theme.TEXT, font=theme.font(16, "bold"), anchor="w").pack(fill="x")
        if self.description:
            tk.Label(titles, text=self.description, bg=theme.BG, fg=theme.MUTED, font=theme.font(10), anchor="w",
                     justify="left", wraplength=760).pack(fill="x")
        self.actions = tk.Frame(header, bg=theme.BG)
        self.actions.pack(side="right")

        self.body = tk.Frame(self, bg=theme.BG)
        self.body.pack(fill="both", expand=True)

    @property
    def is_pengelola(self) -> bool:
        return self.user.get("role") == "PENGELOLA"

    def action(self, text: str, command: Callable[[], None], style: str = "TButton") -> ttk.Button:
        button = ttk.Button(self.actions, text=text, command=command, style=style)
        button.pack(side="left", padx=(8, 0))
        return button

    def listen(self, event: str, callback: Callable[[dict[str, Any]], None]) -> None:
        self._cleanups.append(self.app.on_realtime(event, callback))

    def every(self, milliseconds: Callable[[], int] | int, callback: Callable[[], None]) -> None:
        """Panggil callback berkala selama halaman terbuka (interval boleh berubah)."""
        key = f"every-{len(self._timers)}"
        self._timers[key] = ""

        def tick() -> None:
            if not self.winfo_exists():
                return
            callback()
            schedule()

        def schedule() -> None:
            delay = milliseconds() if callable(milliseconds) else milliseconds
            self._timers[key] = self.after(delay, tick)

        schedule()

    def debounce(self, key: str, delay_ms: int, callback: Callable[[], None]) -> None:
        """Tunda callback; panggilan beruntun dalam `delay_ms` digabung menjadi satu."""
        previous = self._timers.get(f"debounce-{key}")
        if previous:
            self.after_cancel(previous)
        self._timers[f"debounce-{key}"] = self.after(delay_ms, callback)

    def toast(self, message: str, kind: str = "info") -> None:
        self.app.toast.show(message, kind)

    def destroy(self) -> None:
        for cleanup in self._cleanups:
            cleanup()
        for timer in self._timers.values():
            if timer:
                try:
                    self.after_cancel(timer)
                except tk.TclError:
                    pass
        super().destroy()


class ComingSoonPage(Page):
    def __init__(self, master: tk.Misc, app: Any, user: dict[str, Any], shell: Any, label: str, stage: int):
        self.title = label
        super().__init__(master, app, user, shell)
        tk.Label(self.body, text=f"Halaman ini dibangun pada Tahap {stage}.", bg=theme.BG, fg=theme.MUTED,
                 font=theme.font(11), anchor="w").pack(fill="x")


def load_badge(master: tk.Misc, status: str, size: int = 9) -> tk.Label:
    from ...formatting import load_label

    bg, fg = theme.LOAD_COLORS.get(status, ("#e2e8f0", theme.TEXT))
    return tk.Label(master, text=load_label(status), bg=bg, fg=fg, font=theme.font(size, "bold"), padx=10, pady=3)


def stat_card(master: tk.Misc, label: str, value: str, hint: str = "") -> tk.Frame:
    card = tk.Frame(master, bg=theme.SURFACE, padx=18, pady=14, highlightthickness=1, highlightbackground=theme.BORDER)
    tk.Label(card, text=label, bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(9), anchor="w").pack(fill="x")
    value_label = tk.Label(card, text=value, bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(22, "bold"), anchor="w")
    value_label.pack(fill="x")
    if hint:
        tk.Label(card, text=hint, bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(8), anchor="w").pack(fill="x")
    card.value_label = value_label  # type: ignore[attr-defined]
    return card
