import json
import threading
import time

from kantin_desktop.realtime import CONNECTED, DISCONNECTED, RealtimeClient, build_url


class FakeConnection:
    def __init__(self, incoming):
        self.incoming = list(incoming)
        self.sent = []
        self.closed = False

    def recv(self):
        if self.incoming:
            return self.incoming.pop(0)
        time.sleep(0.02)
        raise TimeoutError()

    def send(self, data):
        self.sent.append(json.loads(data))

    def settimeout(self, timeout):
        pass

    def close(self):
        self.closed = True


def established(socket_id="1.2"):
    return json.dumps({"event": "pusher:connection_established",
                       "data": json.dumps({"socket_id": socket_id, "activity_timeout": 30})})


def make_client(**kwargs):
    events, states = [], []
    client = RealtimeClient("ws://test", on_event=lambda c, e, d: events.append((c, e, d)),
                            on_state=states.append, **kwargs)
    return client, events, states


def test_build_url():
    assert build_url("localhost", 8080, "abc").startswith("ws://localhost:8080/app/abc?protocol=7&client=kantin-desktop")
    assert build_url("kantin.id", 443, "abc", "https").startswith("wss://kantin.id:443/app/abc?")


def test_subscribes_public_and_private_channels_after_connect():
    conn = FakeConnection([])
    auth_calls = []

    def authorize(socket_id, channel):
        auth_calls.append((socket_id, channel))
        return "key:signature"

    client, _, states = make_client(authorize=authorize)
    client._conn = conn
    client.subscribe("tenant-load")
    client.subscribe("private-tenant.3")
    assert conn.sent == []  # belum tersambung

    client.handle_message(established("9.9"))
    assert client.socket_id == "9.9"
    assert states == [CONNECTED]
    assert {"event": "pusher:subscribe", "data": {"channel": "tenant-load"}} in conn.sent
    assert {"event": "pusher:subscribe", "data": {"channel": "private-tenant.3", "auth": "key:signature"}} in conn.sent
    assert auth_calls == [("9.9", "private-tenant.3")]


def test_private_channel_skipped_when_auth_fails():
    conn = FakeConnection([])

    def authorize(socket_id, channel):
        raise RuntimeError("403")

    client, _, _ = make_client(authorize=authorize)
    client._conn = conn
    client.subscribe("private-tenant.1")
    client.handle_message(established())
    assert conn.sent == []


def test_ping_is_answered_and_events_forwarded():
    conn = FakeConnection([])
    client, events, _ = make_client()
    client._conn = conn
    client.handle_message(json.dumps({"event": "pusher:ping", "data": {}}))
    assert conn.sent == [{"event": "pusher:pong", "data": {}}]

    payload = {"order_id": 1, "status": "DIBAYAR"}
    client.handle_message(json.dumps({"event": "order.changed", "channel": "private-tenant.1", "data": json.dumps(payload)}))
    client.handle_message(json.dumps({"event": "pusher_internal:subscription_succeeded", "channel": "x", "data": "{}"}))
    client.handle_message("bukan json")
    assert events == [("private-tenant.1", "order.changed", payload)]


def test_run_loop_connects_subscribes_and_reconnects():
    connections = []
    connected = threading.Event()

    def connect(url):
        if len(connections) == 0:
            connections.append(None)
            raise OSError("server mati")  # percobaan pertama gagal -> coba lagi
        conn = FakeConnection([established()])
        connections.append(conn)
        connected.set()
        return conn

    client, _, states = make_client(connect=connect, max_backoff=0.05)
    client.subscribe("tenant-load")
    client.start()
    assert connected.wait(5)
    deadline = time.time() + 5
    while client.state != CONNECTED and time.time() < deadline:
        time.sleep(0.01)
    assert client.state == CONNECTED
    client.stop()
    client._thread.join(5)
    assert not client._thread.is_alive()
    assert DISCONNECTED in states
    assert {"event": "pusher:subscribe", "data": {"channel": "tenant-load"}} in connections[-1].sent
    assert connections[-1].closed
