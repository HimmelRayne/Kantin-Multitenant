"""Tiruan ketat modul tkinter untuk uji asap UI tanpa layar.

Tujuannya menangkap kesalahan yang hanya muncul saat UI dijalankan: nama opsi
widget yang salah, opsi geometri (pack/grid/place) yang tidak valid, warna/huruf
yang salah format, callback yang melempar error, dan `before=` ke widget yang
tidak di-pack pada master yang sama. Bukan pengganti uji manual di Windows.
"""

from __future__ import annotations

import itertools
import re

TkVersion = 8.6
_ids = itertools.count(1)

COMMON = {"cursor", "takefocus", "name", "class_"}
WIDGET_OPTIONS = {
    "Tk": {"bg", "background", "padx", "pady", "width", "height", "menu", "relief", "borderwidth", "bd",
           "highlightthickness"},
    "Toplevel": {"bg", "background", "padx", "pady", "width", "height", "relief", "borderwidth", "bd",
                 "highlightthickness", "highlightbackground"},
    "Frame": {"bg", "background", "width", "height", "padx", "pady", "highlightthickness", "highlightbackground",
              "highlightcolor", "relief", "borderwidth", "bd"},
    "Label": {"text", "bg", "background", "fg", "foreground", "font", "padx", "pady", "anchor", "justify",
              "wraplength", "image", "textvariable", "width", "height", "relief", "borderwidth", "bd", "compound"},
    "Button": {"text", "bg", "background", "fg", "foreground", "font", "command", "relief", "padx", "pady", "state",
               "activebackground", "activeforeground", "disabledforeground", "anchor", "width", "height",
               "borderwidth", "bd", "image", "justify", "highlightthickness", "overrelief"},
    "Canvas": {"bg", "background", "highlightthickness", "borderwidth", "bd", "width", "height", "yscrollcommand",
               "xscrollcommand", "scrollregion", "relief"},
}
PACK = {"side", "fill", "expand", "padx", "pady", "ipadx", "ipady", "anchor", "before", "after", "in_"}
GRID = {"row", "column", "sticky", "padx", "pady", "ipadx", "ipady", "rowspan", "columnspan", "in_"}
PLACE = {"relx", "rely", "x", "y", "anchor", "relwidth", "relheight", "width", "height", "in_"}
ENUMS = {
    "side": {"left", "right", "top", "bottom"}, "fill": {"x", "y", "both", "none"},
    "anchor": {"n", "ne", "e", "se", "s", "sw", "w", "nw", "center"},
    "justify": {"left", "right", "center"}, "relief": {"flat", "raised", "sunken", "groove", "ridge", "solid"},
    "state": {"normal", "disabled", "readonly", "active"}, "orient": {"vertical", "horizontal"},
    "selectmode": {"browse", "extended", "none"},
}
COLOR_KEYS = {"bg", "background", "fg", "foreground", "activebackground", "activeforeground", "disabledforeground",
              "highlightbackground", "highlightcolor", "fieldbackground", "bordercolor"}
NAMED_COLORS = {"white", "black", "red", "green", "blue", "gray", "grey", "SystemButtonFace"}


class TclError(Exception):
    pass


def _check_color(key, value):
    if value in NAMED_COLORS or (isinstance(value, str) and re.fullmatch(r"#[0-9a-fA-F]{6}", value)):
        return
    raise TclError(f'unknown color name "{value}" for option {key}')


def _check_font(value):
    if not (isinstance(value, tuple) and len(value) == 3 and isinstance(value[0], str)
            and isinstance(value[1], int) and value[2] in ("normal", "bold", "italic")):
        raise TclError(f"invalid font {value!r}")


def check_options(kind, allowed, options):
    for key, value in options.items():
        if key not in allowed and key not in COMMON:
            raise TclError(f'{kind}: unknown option "-{key}"')
        if key in COLOR_KEYS:
            _check_color(key, value)
        elif key == "font":
            _check_font(value)
        elif key in ENUMS and value not in ENUMS[key]:
            raise TclError(f'{kind}: bad {key} "{value}"')
        elif key in ("padx", "pady") and not (isinstance(value, int) or
                                             (isinstance(value, tuple) and all(isinstance(v, int) for v in value))):
            raise TclError(f"{kind}: bad screen distance {value!r}")
        elif key in ("command", "yscrollcommand", "xscrollcommand") and value is not None and not callable(value):
            raise TclError(f"{kind}: {key} must be callable")


class Event:
    def __init__(self, widget=None, **kwargs):
        self.widget = widget
        self.width = kwargs.get("width", 400)
        self.height = kwargs.get("height", 300)
        self.delta = kwargs.get("delta", -120)
        for key, value in kwargs.items():
            setattr(self, key, value)


class Variable:
    _default = ""

    def __init__(self, master=None, value=None, name=None):
        self._value = self._default if value is None else value

    def get(self):
        return self._value

    def set(self, value):
        self._value = value


class StringVar(Variable):
    def get(self):
        return str(self._value)


class BooleanVar(Variable):
    _default = False

    def get(self):
        return bool(self._value)


class IntVar(Variable):
    _default = 0


class PhotoImage:
    def __init__(self, master=None, data=None, file=None, **kwargs):
        import base64

        raw = base64.b64decode(data) if isinstance(data, str) else data
        if not raw or not raw.startswith(b"\x89PNG"):
            raise TclError("couldn't recognize image data")
        self.name = f"pyimage{next(_ids)}"

    def __str__(self):
        return self.name


class Misc:
    _root_ref = None
    kind = "Misc"
    options: set = set()

    def __init__(self, master=None, **options):
        self.master = master
        self.children_list = []
        self._destroyed = False
        self._bindings = {}
        self._manager = None
        self._manager_options = {}
        self._options = {}
        self._name = f".{self.kind.lower()}{next(_ids)}"
        if master is not None:
            if getattr(master, "_destroyed", False):
                raise TclError(f"can't create child of destroyed widget {master._name}")
            master.children_list.append(self)
        self.configure(**options)

    # --- opsi
    def configure(self, cnf=None, **options):
        check_options(self.kind, self.options, options)
        self._check_alive()
        self._options.update(options)

    config = configure

    def cget(self, key):
        if key not in self.options and key not in COMMON:
            raise TclError(f'unknown option "-{key}"')
        return self._options.get(key, "")

    def __getitem__(self, key):
        return self.cget(key)

    def _check_alive(self):
        if self._destroyed:
            raise TclError(f'invalid command name "{self._name}"')

    # --- root
    def _root(self):
        widget = self
        while widget.master is not None:
            widget = widget.master
        return widget

    # --- geometri
    def _manage(self, manager, allowed, options):
        self._check_alive()
        check_options(f"{self.kind}.{manager}", allowed, options)
        siblings = [c for c in self.master.children_list if c._manager and c._manager != manager and c is not self]
        if siblings:
            raise TclError(f"cannot use geometry manager {manager} inside {self.master._name} which already has "
                           f"slaves managed by {siblings[0]._manager}")
        for ref in ("before", "after"):
            other = options.get(ref)
            if other is not None and (other._manager != "pack" or other.master is not self.master):
                raise TclError(f"can't pack {self._name} {ref} {other._name}: not packed in same master")
        self._manager, self._manager_options = manager, options

    def pack(self, **options):
        self._manage("pack", PACK, options)

    def grid(self, **options):
        self._manage("grid", GRID, options)

    def place(self, **options):
        self._manage("place", PLACE, options)

    def pack_forget(self):
        if self._manager == "pack":
            self._manager = None

    def grid_columnconfigure(self, index, weight=0, uniform=None, minsize=None):
        pass

    def grid_rowconfigure(self, index, weight=0, uniform=None, minsize=None):
        pass

    def pack_propagate(self, flag):
        pass

    # --- event
    def bind(self, sequence, func=None, add=None):
        self._check_alive()
        if not sequence.startswith("<") or not sequence.endswith(">"):
            raise TclError(f'bad event sequence "{sequence}"')
        self._bindings[sequence] = func
        return f"bind{next(_ids)}"

    def bind_all(self, sequence, func=None, add=None):
        self._root()._global_bindings[sequence] = func

    def unbind_all(self, sequence):
        self._root()._global_bindings.pop(sequence, None)

    def fire(self, sequence, **event):
        handler = self._bindings.get(sequence)
        if handler is None:
            raise AssertionError(f"{self.kind} tidak punya binding {sequence}")
        return handler(Event(self, **event))

    def after(self, ms, func=None, *args):
        self._check_alive()
        if not isinstance(ms, int) or ms < 0:
            raise TclError(f"bad ms {ms!r}")
        return self._root()._schedule(ms, func, args, self)

    def after_cancel(self, ident):
        if not ident:
            raise ValueError("id must be a valid identifier returned from after or after_idle")
        self._root()._timers.pop(ident, None)

    # --- winfo & lainnya
    def winfo_exists(self):
        return 0 if self._destroyed else 1

    def winfo_children(self):
        return [c for c in self.children_list if not c._destroyed]

    def winfo_id(self):
        return 1

    def winfo_rootx(self):
        return 0

    winfo_rooty = winfo_rootx

    def winfo_width(self):
        return 1200

    def winfo_height(self):
        return 800

    def winfo_reqwidth(self):
        return 200

    def winfo_reqheight(self):
        return 60

    def winfo_screenwidth(self):
        return 1920

    def winfo_screenheight(self):
        return 1080

    def update_idletasks(self):
        self._check_alive()

    def focus_set(self):
        self._check_alive()

    focus_force = focus_set

    def bell(self):
        pass

    def destroy(self):
        for child in list(self.children_list):
            child.destroy()
        self._destroyed = True
        root = self._root()
        for ident, timer in list(root._timers.items()):
            if timer[3] is self:
                del root._timers[ident]
        if self.master is not None and self in self.master.children_list:
            self.master.children_list.remove(self)

    def __str__(self):
        return self._name


class Wm:
    def title(self, text=None):
        self._title = text

    def geometry(self, spec=None):
        if spec is not None and not re.fullmatch(r"(\d+x\d+)?([+-]-?\d+[+-]-?\d+)?", spec):
            raise TclError(f'bad geometry specifier "{spec}"')

    def minsize(self, width=None, height=None):
        pass

    def protocol(self, name, func):
        self._protocols = getattr(self, "_protocols", {})
        self._protocols[name] = func

    def transient(self, master=None):
        pass

    def resizable(self, width=None, height=None):
        pass

    def overrideredirect(self, flag=None):
        pass

    def attributes(self, *args):
        if len(args) % 2 or any(not str(a).startswith("-") for a in args[::2]):
            raise TclError(f"bad attributes {args}")

    def grab_set(self):
        pass

    def grab_release(self):
        pass

    def lift(self):
        pass

    def deiconify(self):
        pass

    def iconbitmap(self, bitmap=None, default=None):
        pass


class Tk(Misc, Wm):
    kind = "Tk"
    options = WIDGET_OPTIONS["Tk"]

    def __init__(self, *args, **kwargs):
        self._timers = {}
        self._global_bindings = {}
        self.now = 0
        super().__init__(None, **kwargs)

    def _schedule(self, ms, func, args, owner):
        ident = f"after#{next(_ids)}"
        self._timers[ident] = (self.now + ms, func, args, owner)
        return ident

    def advance(self, ms):
        """Majukan jam tiruan dan jalankan timer yang jatuh tempo (berurutan)."""
        target = self.now + ms
        while True:
            due = sorted((t[0], ident) for ident, t in self._timers.items() if t[0] <= target)
            if not due:
                break
            when, ident = due[0]
            timer = self._timers.pop(ident)
            self.now = max(self.now, when)
            timer[1](*timer[2])
        self.now = target

    def mainloop(self, n=0):
        raise RuntimeError("mainloop tidak dipakai dalam uji")


class Toplevel(Misc, Wm):
    kind = "Toplevel"
    options = WIDGET_OPTIONS["Toplevel"]


class Frame(Misc):
    kind = "Frame"
    options = WIDGET_OPTIONS["Frame"]


class Label(Misc):
    kind = "Label"
    options = WIDGET_OPTIONS["Label"]


class Button(Misc):
    kind = "Button"
    options = WIDGET_OPTIONS["Button"]

    def invoke(self):
        if self._options.get("state") == "disabled":
            return None
        return self._options["command"]()


class Canvas(Misc):
    kind = "Canvas"
    options = WIDGET_OPTIONS["Canvas"]

    def create_window(self, coords, window=None, anchor="center"):
        if window is None or window.master is not self:
            raise TclError("window must be a child of the canvas")
        return next(_ids)

    def itemconfigure(self, item, **options):
        pass

    def bbox(self, *args):
        return (0, 0, 100, 100)

    def yview(self, *args):
        return (0.0, 1.0)

    def _item(self, kind, coords, options, allowed):
        if not all(isinstance(c, (int, float)) for c in coords):
            raise TclError(f"bad coordinates {coords}")
        check_options(f"Canvas.{kind}", allowed, {k: v for k, v in options.items() if k not in ("fill", "outline")})
        for key in ("fill", "outline"):
            if options.get(key):
                _check_color(key, options[key])
        self._items_drawn = getattr(self, "_items_drawn", 0) + 1
        return next(_ids)

    def create_rectangle(self, *coords, **options):
        assert len(coords) == 4
        return self._item("rectangle", coords, options, {"width", "tags"})

    def create_line(self, *coords, **options):
        return self._item("line", coords, options, {"width", "tags", "dash"})

    def create_text(self, *coords, **options):
        assert len(coords) == 2
        return self._item("text", coords, options, {"text", "font", "anchor", "tags", "width", "justify"})

    def delete(self, *items):
        if items == ("all",):
            self._items_drawn = 0

    def yview_scroll(self, number, what):
        if not isinstance(number, int) or what not in ("units", "pages"):
            raise TclError("bad yview scroll")


class Widget(Misc):
    pass
