/**
 * Klien WebSocket minimal untuk Laravel Reverb (protokol Pusher v7), khusus kanal PUBLIK:
 *   order.{public_token}  -> event "order.changed"  (status pesanan pelanggan)
 *   tenant-load           -> event "tenant.load"    (status beban tenant di katalog)
 *   queue-board           -> event "order.changed"  (layar antrean)
 *
 * Isi event sengaja ringkas; halaman tetap memuat ulang data lewat REST API, dan tetap
 * melakukan polling sebagai cadangan bila WebSocket tidak tersedia.
 */
import { getPublicConfig } from './config';

const channels = new Map(); // nama kanal -> Map(nama event -> Set(handler))
const stateListeners = new Set();

let socket = null;
let state = 'idle'; // idle | connecting | connected | disconnected | unavailable
let connecting = false;
let retryDelay = 1000;
let retryTimer = null;
let pingTimer = null;
let idleTimer = null;

function setState(next) {
  if (state === next) return;
  state = next;
  stateListeners.forEach((listener) => listener(next));
}

function send(ws, event, data) {
  if (ws && ws.readyState === 1) ws.send(JSON.stringify({ event, data }));
}

function scheduleReconnect() {
  if (retryTimer || channels.size === 0) return;
  retryTimer = setTimeout(() => {
    retryTimer = null;
    connect();
  }, retryDelay);
  retryDelay = Math.min(30000, retryDelay * 2);
}

function handleMessage(ws, raw) {
  let message;
  try {
    message = JSON.parse(raw);
  } catch {
    return;
  }
  let data = message.data;
  if (typeof data === 'string') {
    try {
      data = JSON.parse(data);
    } catch {
      // biarkan sebagai teks
    }
  }

  switch (message.event) {
    case 'pusher:connection_established': {
      retryDelay = 1000;
      setState('connected');
      channels.forEach((_events, channel) => send(ws, 'pusher:subscribe', { channel }));
      const seconds = Number(data?.activity_timeout) || 30;
      clearInterval(pingTimer);
      pingTimer = setInterval(() => send(ws, 'pusher:ping', {}), seconds * 1000);
      break;
    }
    case 'pusher:ping':
      send(ws, 'pusher:pong', {});
      break;
    case 'pusher:pong':
    case 'pusher_internal:subscription_succeeded':
      break;
    case 'pusher:error':
      console.warn('[realtime] galat server:', data);
      break;
    default:
      channels
        .get(message.channel)
        ?.get(message.event)
        ?.forEach((handler) => handler(data));
  }
}

async function connect() {
  if (socket || connecting || channels.size === 0) return;
  connecting = true;
  let settings;
  try {
    settings = (await getPublicConfig()).realtime;
  } catch {
    connecting = false;
    setState('disconnected');
    scheduleReconnect();
    return;
  }
  connecting = false;
  if (!settings || typeof WebSocket === 'undefined') {
    setState('unavailable'); // backend tanpa Reverb: halaman memakai polling saja
    return;
  }
  if (channels.size === 0 || socket) return;

  const scheme = settings.scheme === 'https' ? 'wss' : 'ws';
  const url = `${scheme}://${settings.host}:${settings.port}/app/${encodeURIComponent(settings.key)}?protocol=7&client=kantin-web&version=1.0&flash=false`;

  setState('connecting');
  let ws;
  try {
    ws = new WebSocket(url);
  } catch {
    setState('disconnected');
    scheduleReconnect();
    return;
  }
  socket = ws;
  ws.onmessage = (event) => handleMessage(ws, event.data);
  ws.onerror = () => ws.close();
  ws.onclose = () => {
    if (socket !== ws) return;
    socket = null;
    clearInterval(pingTimer);
    setState('disconnected');
    scheduleReconnect();
  };
}

function disconnect() {
  clearTimeout(retryTimer);
  retryTimer = null;
  clearInterval(pingTimer);
  const ws = socket;
  socket = null;
  if (ws) ws.close();
  setState('idle');
}

/** Dengarkan `event` di kanal publik `channel`. Mengembalikan fungsi untuk berhenti. */
export function subscribe(channel, event, handler) {
  clearTimeout(idleTimer);
  let events = channels.get(channel);
  if (!events) {
    events = new Map();
    channels.set(channel, events);
    if (state === 'connected') send(socket, 'pusher:subscribe', { channel });
  }
  if (!events.has(event)) events.set(event, new Set());
  events.get(event).add(handler);
  connect();

  return () => {
    const handlers = events.get(event);
    handlers?.delete(handler);
    if (handlers && handlers.size === 0) events.delete(event);
    if (events.size === 0 && channels.get(channel) === events) {
      channels.delete(channel);
      send(socket, 'pusher:unsubscribe', { channel });
    }
    // Beri jeda agar pindah halaman tidak memutus lalu menyambung ulang.
    if (channels.size === 0) idleTimer = setTimeout(disconnect, 5000);
  };
}

export function getRealtimeState() {
  return state;
}

export function onRealtimeState(listener) {
  stateListeners.add(listener);
  return () => stateListeners.delete(listener);
}

if (typeof window !== 'undefined') {
  // Jaringan HP kembali (mis. pindah dari data seluler ke Wi-Fi): sambung ulang segera.
  window.addEventListener('online', () => {
    retryDelay = 1000;
    clearTimeout(retryTimer);
    retryTimer = null;
    connect();
  });
}
