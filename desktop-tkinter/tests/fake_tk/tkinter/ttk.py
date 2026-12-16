from . import COMMON, Misc, TclError, check_options

TTK = {
    "Button": {"text", "command", "style", "state", "width", "image", "compound", "padding"},
    "Entry": {"textvariable", "width", "show", "state", "font", "style", "justify"},
    "Combobox": {"textvariable", "values", "state", "width", "style", "font", "height"},
    "Checkbutton": {"text", "variable", "style", "command", "state", "onvalue", "offvalue"},
    "Scrollbar": {"orient", "command", "style"},
    "Separator": {"orient", "style"},
    "Treeview": {"columns", "show", "height", "selectmode", "yscrollcommand", "xscrollcommand", "style",
                 "displaycolumns"},
}
STYLE_KEYS = {"font", "background", "foreground", "padding", "fieldbackground", "rowheight", "bordercolor",
              "relief", "borderwidth"}
KNOWN_STYLES = {"TButton", "Primary.TButton", "Danger.TButton"}


class _Ttk(Misc):
    def __init__(self, master=None, **options):
        self.kind = type(self).__name__
        self.options = TTK[self.kind]
        style = options.get("style")
        if style is not None and style not in KNOWN_STYLES:
            raise TclError(f"Layout {style} not found")
        super().__init__(master, **options)


class Button(_Ttk):
    def invoke(self):
        if self._options.get("state") == "disabled":
            return None
        return self._options["command"]()


class Entry(_Ttk):
    pass


class Checkbutton(_Ttk):
    pass


class Scrollbar(_Ttk):
    def set(self, *args):
        pass


class Separator(_Ttk):
    pass


class Combobox(_Ttk):
    def current(self, index=None):
        values = list(self._options.get("values", []))
        var = self._options.get("textvariable")
        if index is None:
            text = var.get() if var is not None else self._options.get("_text", "")
            return values.index(text) if text in values else -1
        if not 0 <= index < len(values):
            raise TclError(f'index "{index}" out of range')
        if var is not None:
            var.set(values[index])
        else:
            self._options["_text"] = values[index]

    def configure(self, cnf=None, **options):
        super().configure(cnf, **options)

    config = configure

    def select_label(self, label):
        """Bantuan uji: pilih item lalu picu <<ComboboxSelected>>."""
        self.current(list(self._options["values"]).index(label))
        handler = self._bindings.get("<<ComboboxSelected>>")
        if handler:
            handler(None)



class Treeview(_Ttk):
    def __init__(self, master=None, **options):
        super().__init__(master, **options)
        self._items = {}
        self._selection = ()
        self._columns = list(options.get("columns", []))
        self._tags = {}

    def heading(self, column, text=None, anchor=None):
        if column not in self._columns:
            raise TclError(f'Invalid column index "{column}"')

    def column(self, column, width=None, anchor=None, stretch=None, minwidth=None):
        if column not in self._columns:
            raise TclError(f'Invalid column index "{column}"')

    def tag_configure(self, tag, **options):
        check_options("Treeview.tag", {"foreground", "background", "font"}, options)
        self._tags[tag] = options

    def insert(self, parent, index, iid=None, values=(), tags=()):
        if iid in self._items:
            raise TclError(f'Item {iid} already exists')
        if len(values) != len(self._columns):
            raise AssertionError(f"jumlah nilai {len(values)} != kolom {len(self._columns)}: {values}")
        self._items[iid] = {"values": tuple(values), "tags": tuple(tags)}
        return iid

    def delete(self, *items):
        for item in items:
            self._items.pop(item)
        self._selection = tuple(i for i in self._selection if i in self._items)

    def get_children(self, item=""):
        return tuple(self._items)

    def item(self, iid):
        return self._items[iid]

    def selection(self):
        return self._selection

    def selection_set(self, items):
        items = (items,) if isinstance(items, str) else tuple(items)
        for item in items:
            if item not in self._items:
                raise TclError(f'Item {item} not found')
        self._selection = items
        handler = self._bindings.get("<<TreeviewSelect>>")
        if handler:
            handler(None)

    def yview(self, *args):
        return (0.0, 1.0)


class Style:
    def __init__(self, master=None):
        pass

    def theme_use(self, name=None):
        if name not in (None, "clam", "default", "alt", "classic", "vista", "xpnative", "winnative"):
            raise TclError(f"theme {name} doesn't exist")

    def configure(self, style, **options):
        check_options(f"Style {style}", STYLE_KEYS | COMMON, options)

    def map(self, style, **options):
        for key, states in options.items():
            for _state, value in states:
                check_options(f"Style.map {style}", STYLE_KEYS, {key: value})
