"""Klien WebSocket untuk Laravel Reverb (protokol Pusher v7).

Berjalan di thread latar. Semua callback (on_event, on_state) dipanggil dari thread
itu; aplikasi Tkinter meneruskannya ke thread UI lewat antrean.

Ringkasan protokol yang dipakai:
- sambung  : ws(s)://host:port/app/{key}?protocol=7&client=...&version=...
- server   : pusher:connection_established {socket_id, activity_timeout}
- langganan: pusher:subscribe {channel[, auth]}; kanal "private-*" butuh auth dari
             POST /api/broadcasting/auth (Bearer token)
- jaga koneksi: balas pusher:ping dengan pusher:pong; kirim pusher:ping saat sepi
"""

from __future__ import annotations

import json
import logging
import threading
import time
from typing import Any, Callable, Protocol
from urllib.parse import urlencode

from . import __version__

log = logging.getLogger(__name__)

EventHandler = Callable[[str, str, dict[str, Any]], None]
StateHandler = Callable[[str], None]
Authorizer = Callable[[str, str], str]

# Status koneksi untuk ditampilkan di aplikasi
CONNECTING = "connecting"
CONNECTED = "connected"
DISCONNECTED = "disconnected"
UNAVAILABLE = "unavailable"


class Connection(Protocol):
    def recv(self) -> str: ...
    def send(self, data: str) -> Any: ...
    def settimeout(self, timeout: float) -> None: ...
    def close(self) -> None: ...


def build_url(host: str, port: int, key: str, scheme: str = "http") -> str:
    ws_scheme = "wss" if scheme == "https" else "ws"
    query = urlencode({"protocol": 7, "client": "kantin-desktop", "version": __version__, "flash": "false"})
    return f"{ws_scheme}://{host}:{port}/app/{key}?{query}"


def _default_connect(url: str) -> Connection:
    import websocket  # websocket-client

    return websocket.create_connection(url, timeout=10)


def _is_timeout(exc: BaseException) -> bool:
    if isinstance(exc, (TimeoutError,)):
        return True
    try:
        import websocket

        return isinstance(exc, websocket.WebSocketTimeoutException)
    except ImportError:  # pragma: no cover
        return False


class RealtimeClient:
    def __init__(self, url: str, *, on_event: EventHandler, on_state: StateHandler | None = None,
                 authorize: Authorizer | None = None, connect: Callable[[str], Connection] | None = None,
                 ping_interval: float = 25.0, max_backoff: float = 30.0):
        self.url = url
        self.on_event = on_event
        self.on_state = on_state or (lambda state: None)
        self.authorize = authorize
        self._connect = connect or _default_connect
        self.ping_interval = ping_interval
        self.max_backoff = max_backoff

        self.socket_id: str | None = None
        self.state = DISCONNECTED
        self._channels: set[str] = set()
        self._conn: Connection | None = None
        self._send_lock = threading.Lock()
        self._stop = threading.Event()
        self._thread: threading.Thread | None = None
        self._last_activity = time.monotonic()

    # --------------------------------------------------------------- publik
    def start(self) -> None:
        if self._thread and self._thread.is_alive():
            return
        self._stop.clear()
        self._thread = threading.Thread(target=self._run, name="realtime", daemon=True)
        self._thread.start()

    def stop(self) -> None:
        self._stop.set()
        conn = self._conn
        if conn is not None:
            try:
                conn.close()
            except Exception:
                pass

    def subscribe(self, channel: str) -> None:
        self._channels.add(channel)
        if self.state == CONNECTED:
            self._subscribe(channel)

    def unsubscribe(self, channel: str) -> None:
        self._channels.discard(channel)
        if self.state == CONNECTED:
            self._send({"event": "pusher:unsubscribe", "data": {"channel": channel}})

    # ------------------------------------------------------- proses pesan
    def handle_message(self, raw: str) -> None:
        """Memproses satu pesan dari server (dipisah agar mudah diuji)."""
        self._last_activity = time.monotonic()
        try:
            message = json.loads(raw)
        except ValueError:
            log.warning("Pesan WebSocket bukan JSON: %r", raw[:200])
            return

        event = message.get("event", "")
        data = message.get("data")
        if isinstance(data, str):
            try:
                data = json.loads(data) if data else {}
            except ValueError:
                data = {"raw": data}
        data = data or {}

        if event == "pusher:connection_established":
            self.socket_id = data.get("socket_id")
            self._set_state(CONNECTED)
            for channel in sorted(self._channels):
                self._subscribe(channel)
        elif event == "pusher:ping":
            self._send({"event": "pusher:pong", "data": {}})
        elif event in ("pusher:pong", "pusher_internal:subscription_succeeded"):
            pass
        elif event == "pusher:error":
            log.warning("Galat dari server WebSocket: %s", data)
        else:
            self.on_event(message.get("channel", ""), event, data)

    # ------------------------------------------------------------ internal
    def _set_state(self, state: str) -> None:
        if state != self.state:
            self.state = state
            self.on_state(state)

    def _send(self, payload: dict[str, Any]) -> bool:
        conn = self._conn
        if conn is None:
            return False
        try:
            with self._send_lock:
                conn.send(json.dumps(payload))
            self._last_activity = time.monotonic()
            return True
        except Exception as exc:
            log.warning("Gagal mengirim pesan WebSocket: %s", exc)
            return False

    def _subscribe(self, channel: str) -> None:
        data: dict[str, Any] = {"channel": channel}
        if channel.startswith("private-"):
            if not self.authorize or not self.socket_id:
                log.warning("Kanal privat %s dilewati: belum ada otorisasi.", channel)
                return
            try:
                data["auth"] = self.authorize(self.socket_id, channel)
            except Exception as exc:
                log.warning("Otorisasi kanal %s gagal: %s", channel, exc)
                return
        self._send({"event": "pusher:subscribe", "data": data})

    def _run(self) -> None:
        delay = 1.0
        while not self._stop.is_set():
            self._set_state(CONNECTING)
            try:
                self._conn = self._connect(self.url)
                delay = 1.0
                self._listen(self._conn)
            except ImportError:
                log.warning("Paket websocket-client belum dipasang; real-time nonaktif (memakai polling).")
                self._set_state(UNAVAILABLE)
                return
            except Exception as exc:
                if not self._stop.is_set():
                    log.info("Koneksi WebSocket terputus: %s", exc)
            finally:
                conn, self._conn, self.socket_id = self._conn, None, None
                if conn is not None:
                    try:
                        conn.close()
                    except Exception:
                        pass

            if self._stop.is_set():
                break
            self._set_state(DISCONNECTED)
            self._stop.wait(delay)
            delay = min(self.max_backoff, delay * 2)

        self._set_state(DISCONNECTED)

    def _listen(self, conn: Connection) -> None:
        conn.settimeout(1.0)
        self._last_activity = time.monotonic()
        while not self._stop.is_set():
            try:
                raw = conn.recv()
            except Exception as exc:
                if _is_timeout(exc):
                    if time.monotonic() - self._last_activity > self.ping_interval:
                        self._send({"event": "pusher:ping", "data": {}})
                    continue
                raise
            if raw in (None, ""):
                raise ConnectionError("Server menutup koneksi")
            self.handle_message(raw)
