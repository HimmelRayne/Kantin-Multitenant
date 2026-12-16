"""Jendela utama: sesi login, eksekusi latar, dan koneksi real-time."""

from __future__ import annotations

import logging
import queue
import sys
import threading
import tkinter as tk
from collections import defaultdict
from pathlib import Path
from typing import Any, Callable

from .. import APP_NAME, __version__
from ..api import ApiClient, ApiError
from ..config import AppConfig
from ..realtime import CONNECTED, UNAVAILABLE, RealtimeClient, build_url
from ..token_store import TokenStore
from . import theme
from .widgets import SystemNotifier, Toasts

log = logging.getLogger(__name__)


class App(tk.Tk):
    def __init__(self, config: AppConfig, api: ApiClient | None = None, token_store: TokenStore | None = None):
        super().__init__()
        self.config_data = config
        self.title(f"{APP_NAME} {__version__}")
        self.geometry("1320x820")
        self.minsize(1100, 680)
        self._set_icon()
        theme.apply(self)

        self.api = api or ApiClient(config.api_url, config.timeout, config.broadcasting_auth_url)
        self.api.on_unauthorized = lambda: self.call_soon(self._session_expired)
        self.tokens = token_store or TokenStore()
        self.toast = Toasts(self)
        self.notifier = SystemNotifier(self)

        self.user: dict[str, Any] | None = None
        self.public_config: dict[str, Any] = {}
        self.realtime: RealtimeClient | None = None
        self.realtime_state = UNAVAILABLE
        self._listeners: dict[str, list[Callable[[dict[str, Any]], None]]] = defaultdict(list)
        self._state_listeners: list[Callable[[str], None]] = []
        self._ui_queue: queue.Queue[Callable[[], None]] = queue.Queue()
        self._view: tk.Widget | None = None
        self._logging_out = False

        self.protocol("WM_DELETE_WINDOW", self._on_close)
        self.after(50, self._drain_queue)
        self._show_message("Memuat sesi…")
        self.run_async(self._restore_session, self._on_restored, lambda error: self.show_login())

    def _set_icon(self) -> None:
        icon = Path(__file__).resolve().parent.parent / "assets" / "kantin.ico"
        if sys.platform == "win32" and icon.is_file():
            try:
                self.iconbitmap(default=str(icon))
            except tk.TclError:
                pass

    # ------------------------------------------------------ eksekusi latar
    def run_async(self, work: Callable[[], Any], on_success: Callable[[Any], None] | None = None,
                  on_error: Callable[[Exception], None] | None = None) -> None:
        """Jalankan pekerjaan (mis. request HTTP) di thread latar; callback di thread UI."""

        def runner() -> None:
            try:
                result = work()
            except Exception as exc:  # noqa: BLE001 - diteruskan ke UI
                if not isinstance(exc, (ApiError, ValueError)):  # ValueError = pesan validasi untuk pengguna
                    log.exception("Pekerjaan latar gagal")
                # `exc` dihapus Python di akhir blok except, jadi diikat sebagai argumen bawaan.
                self.call_soon(lambda error=exc: (on_error or self._default_error)(error))
            else:
                if on_success:
                    self.call_soon(lambda: on_success(result))

        threading.Thread(target=runner, daemon=True).start()

    def call_soon(self, callback: Callable[[], None]) -> None:
        """Aman dipanggil dari thread mana pun."""
        self._ui_queue.put(callback)

    def _drain_queue(self) -> None:
        try:
            while True:
                callback = self._ui_queue.get_nowait()
                try:
                    callback()
                except tk.TclError as error:
                    # Widget tujuan sudah ditutup (halaman berganti) itu wajar; galat Tk lain dicatat.
                    if "invalid command name" not in str(error) and "bad window path" not in str(error):
                        log.exception("Callback UI gagal")
                except Exception:
                    log.exception("Callback UI gagal")
        except queue.Empty:
            pass
        self.after(50, self._drain_queue)

    def _default_error(self, error: Exception) -> None:
        message = error.first_message() if isinstance(error, ApiError) else str(error)
        self.toast.show(message, "error")

    # ----------------------------------------------------------- tampilan
    def _set_view(self, view: tk.Widget) -> None:
        if self._view is not None:
            self._view.destroy()
        self._view = view
        view.pack(fill="both", expand=True)

    def _show_message(self, text: str) -> None:
        self._set_view(tk.Label(self, text=text, bg=theme.BG, fg=theme.MUTED, font=theme.font(11)))

    def show_login(self, message: str | None = None) -> None:
        from .login import LoginView

        self._set_view(LoginView(self, message))

    def show_main(self) -> None:
        from .shell import Shell

        self._set_view(Shell(self, self.user or {}))
        self._start_realtime()

    # -------------------------------------------------------------- sesi
    def _restore_session(self) -> dict[str, Any] | None:
        token = self.tokens.get()
        if not token:
            return None
        self.api.token = token
        try:
            return self.api.me()
        except ApiError as error:
            if error.status in (401, 403):
                self.tokens.clear()
                self.api.token = None
                return None
            raise

    def _on_restored(self, user: dict[str, Any] | None) -> None:
        if user is None:
            self.show_login()
        else:
            self.user = user
            self.show_main()

    def login(self, username: str, password: str, on_error: Callable[[Exception], None]) -> None:
        def work() -> dict[str, Any]:
            result = self.api.login(username, password)
            self.tokens.set(result["token"])
            return result["user"]

        def done(user: dict[str, Any]) -> None:
            self.user = user
            self.show_main()

        self.run_async(work, done, on_error)

    def change_server(self, api_url: str) -> None:
        """Ganti alamat backend (dari halaman login) dan simpan ke %APPDATA%\\KantinAdmin\\config.ini."""
        from ..config import AppConfig, save_user_config

        self.config_data = AppConfig(api_url=api_url, timeout=self.config_data.timeout)
        self.api.base_url = self.config_data.api_url
        self.api.broadcasting_auth_url = self.config_data.broadcasting_auth_url
        try:
            save_user_config(self.config_data)
        except OSError as error:
            log.warning("Gagal menyimpan config.ini pengguna: %s", error)
            self.toast.show(f"Alamat dipakai sementara; gagal menyimpan pengaturan: {error}", "error")

    def logout(self) -> None:
        self._logging_out = True
        self.run_async(self.api.logout, lambda _: self._end_session(), lambda _: self._end_session())

    def _session_expired(self) -> None:
        if self.user is not None and not self._logging_out:
            self._end_session("Sesi berakhir atau akun dinonaktifkan. Silakan login kembali.")

    def _end_session(self, message: str | None = None) -> None:
        self._logging_out = False
        self._stop_realtime()
        self.api.token = None
        self.tokens.clear()
        self.user = None
        self.show_login(message)

    # ---------------------------------------------------------- real-time
    def on_realtime(self, event: str, callback: Callable[[dict[str, Any]], None]) -> Callable[[], None]:
        """Daftarkan pendengar event WebSocket; kembalikan fungsi untuk berhenti mendengar."""
        self._listeners[event].append(callback)
        return lambda: callback in self._listeners[event] and self._listeners[event].remove(callback)

    def on_realtime_state(self, callback: Callable[[str], None]) -> Callable[[], None]:
        self._state_listeners.append(callback)
        callback(self.realtime_state)
        return lambda: callback in self._state_listeners and self._state_listeners.remove(callback)

    @property
    def realtime_connected(self) -> bool:
        return self.realtime_state == CONNECTED

    def _start_realtime(self) -> None:
        self.run_async(self.api.public_config, self._connect_realtime, lambda error: self._set_realtime_state(UNAVAILABLE))

    def _connect_realtime(self, public_config: dict[str, Any]) -> None:
        self.public_config = public_config
        settings = public_config.get("realtime")
        if not settings or self.user is None:
            self._set_realtime_state(UNAVAILABLE)
            return

        self._stop_realtime()
        url = build_url(settings["host"], int(settings["port"]), settings["key"], settings.get("scheme", "http"))
        self.realtime = RealtimeClient(
            url,
            on_event=lambda channel, event, data: self.call_soon(lambda: self._dispatch(event, data)),
            on_state=lambda state: self.call_soon(lambda: self._set_realtime_state(state)),
            authorize=self.api.broadcasting_auth,
        )
        self.realtime.subscribe("tenant-load")
        tenant = (self.user or {}).get("tenant")
        if tenant:
            self.realtime.subscribe(f"private-tenant.{tenant['id']}")
        self.realtime.start()

    def _stop_realtime(self) -> None:
        if self.realtime is not None:
            self.realtime.stop()
            self.realtime = None
        self._set_realtime_state(UNAVAILABLE)

    def _set_realtime_state(self, state: str) -> None:
        self.realtime_state = state
        for callback in list(self._state_listeners):
            try:
                callback(state)
            except tk.TclError:
                pass

    def _dispatch(self, event: str, data: dict[str, Any]) -> None:
        for callback in list(self._listeners.get(event, [])):
            try:
                callback(data)
            except tk.TclError:
                pass

    def _on_close(self) -> None:
        self._stop_realtime()
        self.destroy()
