"""Komponen tampilan yang dipakai bersama."""

from __future__ import annotations

import sys
import tkinter as tk
from tkinter import messagebox, ttk
from typing import Any, Callable

from . import theme


class ScrollableFrame(tk.Frame):
    """Frame dengan scroll vertikal. Isi diletakkan di `self.inner`."""

    def __init__(self, master: tk.Misc, bg: str = theme.BG, **kwargs: Any):
        super().__init__(master, bg=bg, **kwargs)
        self.canvas = tk.Canvas(self, bg=bg, highlightthickness=0, borderwidth=0)
        self.scrollbar = ttk.Scrollbar(self, orient="vertical", command=self.canvas.yview)
        self.inner = tk.Frame(self.canvas, bg=bg)
        self._window = self.canvas.create_window((0, 0), window=self.inner, anchor="nw")
        self.canvas.configure(yscrollcommand=self.scrollbar.set)
        self.canvas.pack(side="left", fill="both", expand=True)
        self.scrollbar.pack(side="right", fill="y")
        self.inner.bind("<Configure>", lambda e: self.canvas.configure(scrollregion=self.canvas.bbox("all")))
        self.canvas.bind("<Configure>", lambda e: self.canvas.itemconfigure(self._window, width=e.width))
        self.canvas.bind("<Enter>", lambda e: self.canvas.bind_all("<MouseWheel>", self._on_wheel))
        self.canvas.bind("<Leave>", lambda e: self.canvas.unbind_all("<MouseWheel>"))

    def _on_wheel(self, event: tk.Event) -> None:
        self.canvas.yview_scroll(int(-event.delta / 120), "units")


class DataTable(tk.Frame):
    """Treeview dengan scrollbar. columns: [(key, judul, lebar, anchor)]."""

    def __init__(self, master: tk.Misc, columns: list[tuple[str, str, int, str]], height: int = 15):
        super().__init__(master, bg=theme.BORDER, padx=1, pady=1)
        self.columns = columns
        self.tree = ttk.Treeview(self, columns=[c[0] for c in columns], show="headings", height=height, selectmode="browse")
        for key, heading, width, anchor in columns:
            self.tree.heading(key, text=heading, anchor=anchor)
            self.tree.column(key, width=width, anchor=anchor, stretch=True)
        scroll = ttk.Scrollbar(self, orient="vertical", command=self.tree.yview)
        self.tree.configure(yscrollcommand=scroll.set)
        self.tree.pack(side="left", fill="both", expand=True)
        scroll.pack(side="right", fill="y")
        self.tree.tag_configure("muted", foreground=theme.MUTED)
        self.tree.tag_configure("danger", foreground=theme.DANGER)
        self._rows: dict[str, dict[str, Any]] = {}

    def set_rows(self, rows: list[dict[str, Any]], values: Callable[[dict[str, Any]], tuple],
                 tags: Callable[[dict[str, Any]], tuple] | None = None) -> None:
        selected = self.tree.selection()
        self.tree.delete(*self.tree.get_children())
        self._rows.clear()
        for row in rows:
            iid = str(row["id"])
            self._rows[iid] = row
            self.tree.insert("", "end", iid=iid, values=values(row), tags=tags(row) if tags else ())
        keep = [iid for iid in selected if iid in self._rows]
        if keep:
            self.tree.selection_set(keep)

    def selected(self) -> dict[str, Any] | None:
        selection = self.tree.selection()
        return self._rows.get(selection[0]) if selection else None

    def on_select(self, callback: Callable[[], None]) -> None:
        self.tree.bind("<<TreeviewSelect>>", lambda e: callback())

    def on_double_click(self, callback: Callable[[], None]) -> None:
        self.tree.bind("<Double-1>", lambda e: callback())


def badge(master: tk.Misc, text: str, colors: tuple[str, str], size: int = 9) -> tk.Label:
    bg, fg = colors
    return tk.Label(master, text=text, bg=bg, fg=fg, font=theme.font(size, "bold"), padx=8, pady=2)


def confirm(parent: tk.Misc, title: str, message: str) -> bool:
    return bool(messagebox.askyesno(title, message, parent=parent))


def show_error(parent: tk.Misc, message: str) -> None:
    messagebox.showerror("Gagal", message, parent=parent)


class Toasts:
    """Notifikasi singkat di pojok kanan bawah jendela aplikasi."""

    COLORS = {"success": theme.SUCCESS, "error": theme.DANGER, "info": "#1e293b"}

    def __init__(self, root: tk.Tk):
        self.root = root
        self._windows: list[tk.Toplevel] = []

    def show(self, message: str, kind: str = "info", duration_ms: int = 4500) -> None:
        window = tk.Toplevel(self.root)
        window.overrideredirect(True)
        window.attributes("-topmost", True)
        tk.Label(window, text=message, bg=self.COLORS.get(kind, "#1e293b"), fg="white",
                 font=theme.font(10, "bold"), padx=16, pady=10, wraplength=320, justify="left").pack()
        self._windows.append(window)
        self._relayout()
        self.root.after(duration_ms, lambda: self._close(window))

    def _close(self, window: tk.Toplevel) -> None:
        if window in self._windows:
            self._windows.remove(window)
        try:
            window.destroy()
        except tk.TclError:
            pass
        self._relayout()

    def _relayout(self) -> None:
        self.root.update_idletasks()
        x_right = self.root.winfo_rootx() + self.root.winfo_width() - 16
        y = self.root.winfo_rooty() + self.root.winfo_height() - 16
        for window in reversed(self._windows):
            window.update_idletasks()
            y -= window.winfo_reqheight()
            window.geometry(f"+{x_right - window.winfo_reqwidth()}+{y}")
            y -= 8


class SystemNotifier:
    """Notifikasi yang tetap terlihat walau aplikasi tidak sedang aktif:
    jendela kecil selalu-di-atas di pojok layar, bunyi, dan kedipan taskbar (Windows)."""

    def __init__(self, root: tk.Tk):
        self.root = root

    def notify(self, title: str, body: str, danger: bool = False) -> None:
        window = tk.Toplevel(self.root)
        window.overrideredirect(True)
        window.attributes("-topmost", True)
        frame = tk.Frame(window, bg=theme.DANGER if danger else theme.BRAND, padx=2, pady=2)
        frame.pack()
        inner = tk.Frame(frame, bg=theme.SURFACE, padx=16, pady=12)
        inner.pack()
        tk.Label(inner, text=title, bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(11, "bold"), anchor="w").pack(fill="x")
        tk.Label(inner, text=body, bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(10), wraplength=300,
                 justify="left", anchor="w").pack(fill="x")
        window.update_idletasks()
        x = window.winfo_screenwidth() - window.winfo_reqwidth() - 24
        y = window.winfo_screenheight() - window.winfo_reqheight() - 64
        window.geometry(f"+{x}+{y}")
        window.bind("<Button-1>", lambda e: (self._focus_app(), window.destroy()))
        window.after(8000, lambda: window.winfo_exists() and window.destroy())
        self.root.bell()
        self._flash_taskbar()

    def _focus_app(self) -> None:
        self.root.deiconify()
        self.root.lift()
        self.root.focus_force()

    def _flash_taskbar(self) -> None:
        if sys.platform != "win32":
            return
        try:
            import ctypes

            hwnd = ctypes.windll.user32.GetParent(self.root.winfo_id())
            ctypes.windll.user32.FlashWindow(hwnd, True)
        except Exception:
            pass


class FormDialog(tk.Toplevel):
    """Form modal. fields: daftar dict {name, label, kind, options, hint, show_if_edit}.

    kind: entry | password | number | combo | check
    on_submit(values) dijalankan di thread latar; bila melempar ApiError 422, pesan
    ditampilkan di bawah field yang bersangkutan.
    """

    def __init__(self, app: Any, title: str, fields: list[dict[str, Any]], initial: dict[str, Any],
                 on_submit: Callable[[dict[str, Any]], Any], on_done: Callable[[Any], None],
                 submit_label: str = "Simpan", note: str | None = None):
        super().__init__(app)
        self.app = app
        self.fields = fields
        self.on_submit = on_submit
        self.on_done = on_done
        self.submit_label = submit_label
        self.title(title)
        self.configure(bg=theme.SURFACE)
        self.resizable(False, False)
        self.transient(app)

        body = tk.Frame(self, bg=theme.SURFACE, padx=24, pady=20)
        body.pack(fill="both", expand=True)
        tk.Label(body, text=title, bg=theme.SURFACE, fg=theme.TEXT, font=theme.font(14, "bold")).pack(anchor="w")
        if note:
            tk.Label(body, text=note, bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(9), wraplength=420,
                     justify="left").pack(anchor="w", pady=(4, 0))

        self.form_error = tk.Label(body, text="", bg=theme.DANGER_LIGHT, fg=theme.DANGER, font=theme.font(9),
                                   wraplength=420, justify="left")
        self.vars: dict[str, tk.Variable] = {}
        self.errors: dict[str, tk.Label] = {}

        for field in fields:
            name, kind = field["name"], field.get("kind", "entry")
            wrapper = tk.Frame(body, bg=theme.SURFACE)
            wrapper.pack(fill="x", pady=(12, 0))
            if kind == "check":
                var: tk.Variable = tk.BooleanVar(value=bool(initial.get(name)))
                ttk.Checkbutton(wrapper, text=field["label"], variable=var).pack(anchor="w")
            else:
                tk.Label(wrapper, text=field["label"], bg=theme.SURFACE, fg=theme.TEXT,
                         font=theme.font(10, "bold")).pack(anchor="w")
                raw = initial.get(name)
                if kind == "combo":
                    # Nilai awal boleh berupa nilai (mis. id) atau labelnya.
                    lookup = {value: label for value, label in field["options"]}
                    raw = lookup.get(raw, raw if raw in lookup.values() else "")
                var = tk.StringVar(value="" if raw is None else str(raw))
                if kind == "combo":
                    labels = [label for _, label in field["options"]]
                    widget: tk.Widget = ttk.Combobox(wrapper, textvariable=var, values=labels, state="readonly", width=46)
                else:
                    widget = ttk.Entry(wrapper, textvariable=var, width=48, show="•" if kind == "password" else "")
                widget.pack(fill="x", pady=(4, 0))
            self.vars[name] = var
            if field.get("hint"):
                tk.Label(wrapper, text=field["hint"], bg=theme.SURFACE, fg=theme.MUTED, font=theme.font(8),
                         wraplength=420, justify="left").pack(anchor="w")
            error = tk.Label(wrapper, text="", bg=theme.SURFACE, fg=theme.DANGER, font=theme.font(9))
            error.pack(anchor="w")
            self.errors[name] = error

        buttons = tk.Frame(self, bg=theme.BG, padx=24, pady=12)
        buttons.pack(fill="x")
        self.submit_button = ttk.Button(buttons, text=submit_label, style="Primary.TButton", command=self._submit)
        self.submit_button.pack(side="right")
        ttk.Button(buttons, text="Batal", command=self.destroy).pack(side="right", padx=(0, 8))

        self.bind("<Return>", lambda e: self._submit())
        self.bind("<Escape>", lambda e: self.destroy())
        try:
            self.grab_set()  # modal: jendela utama tidak bisa diklik selama form terbuka
        except tk.TclError:
            pass  # jendela belum tampil; form tetap dapat dipakai
        self.focus_set()

    def values(self) -> dict[str, Any]:
        result: dict[str, Any] = {}
        for field in self.fields:
            name, kind = field["name"], field.get("kind", "entry")
            raw = self.vars[name].get()
            if kind == "check":
                result[name] = bool(raw)
            elif kind == "combo":
                lookup = {label: value for value, label in field["options"]}
                result[name] = lookup.get(raw)
            elif kind == "number":
                text = str(raw).strip()
                result[name] = int(text) if text.lstrip("-").isdigit() else text
            else:
                result[name] = str(raw).strip()
        return result

    def _submit(self) -> None:
        for label in self.errors.values():
            label.configure(text="")
        self.form_error.pack_forget()
        self.submit_button.configure(state="disabled", text="Menyimpan…")
        values = self.values()
        self.app.run_async(lambda: self.on_submit(values), self._success, self._failure)

    def _success(self, result: Any) -> None:
        self.grab_release()
        self.destroy()
        self.on_done(result)

    def _failure(self, error: Exception) -> None:
        if not self.winfo_exists():
            return
        self.submit_button.configure(state="normal", text=self.submit_label)
        field_errors = getattr(error, "field_errors", lambda: {})()
        shown = False
        for name, message in field_errors.items():
            if name in self.errors:
                self.errors[name].configure(text=message)
                shown = True
        if not shown:
            self.form_error.configure(text=getattr(error, "first_message", lambda: str(error))())
            self.form_error.pack(fill="x", pady=(10, 0))
