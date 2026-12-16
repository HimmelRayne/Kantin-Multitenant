/**
 * Web Push "pesanan siap diambil" (tanpa akun; langganan terikat ke ID sesi pelanggan).
 *
 * Batasan platform:
 * - Wajib HTTPS (kecuali localhost). Uji lewat http://IP-laptop tidak bisa memakai push.
 * - iPhone/iPad: hanya iOS/iPadOS 16.4+ dan situs harus ditambahkan ke Layar Utama
 *   lalu dibuka dari ikon tersebut.
 * Bila push tidak tersedia, halaman status tetap diperbarui lewat WebSocket/polling.
 */
import { api } from './api';
import { getPublicConfig } from './config';

function isIos() {
  return /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

export function pushSupport() {
  if (typeof window === 'undefined') return { supported: false, reason: 'browser' };
  if (!window.isSecureContext) return { supported: false, reason: 'insecure' };
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    return { supported: false, reason: isIos() ? 'ios' : 'browser' };
  }
  return { supported: true, permission: Notification.permission };
}

function base64UrlToBytes(value) {
  const padded = (value + '='.repeat((4 - (value.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
  const raw = atob(padded);
  return Uint8Array.from(raw, (char) => char.charCodeAt(0));
}

function sameKey(subscription, keyBytes) {
  const current = subscription.options?.applicationServerKey;
  if (!current) return true; // browser lama tidak memberi tahu; anggap sama
  const bytes = new Uint8Array(current);
  return bytes.length === keyBytes.length && bytes.every((b, i) => b === keyBytes[i]);
}

async function register(vapidKey) {
  const registration = await navigator.serviceWorker.register('/sw.js');
  await navigator.serviceWorker.ready;
  const keyBytes = base64UrlToBytes(vapidKey);

  let subscription = await registration.pushManager.getSubscription();
  if (subscription && !sameKey(subscription, keyBytes)) {
    await subscription.unsubscribe();
    subscription = null;
  }
  if (!subscription) {
    subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes });
  }

  const json = subscription.toJSON();
  const encodings = window.PushManager.supportedContentEncodings || ['aesgcm'];
  await api('/public/push-subscriptions', {
    method: 'POST',
    body: {
      endpoint: json.endpoint,
      keys: json.keys,
      content_encoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
    },
  });
}

/**
 * Dipanggil dari klik tombol. Izin diminta PALING AWAL agar masih dalam "gesture" pengguna
 * (Safari menolak permintaan izin setelah operasi asinkron lain).
 */
export async function enablePush() {
  const permissionRequest = Notification.requestPermission();
  const config = await getPublicConfig();
  const permission = await permissionRequest;

  if (permission !== 'granted') {
    throw new Error(
      permission === 'denied'
        ? 'Izin notifikasi ditolak. Aktifkan lewat pengaturan situs di browser bila berubah pikiran.'
        : 'Izin notifikasi belum diberikan.',
    );
  }
  const key = config.push?.vapid_public_key;
  if (!key) throw new Error('Notifikasi belum diaktifkan oleh pengelola kantin.');
  await register(key);
}

/** Bila izin sudah pernah diberikan: daftarkan ulang diam-diam (mis. untuk pesanan baru). */
export async function refreshPushIfGranted() {
  const support = pushSupport();
  if (!support.supported || support.permission !== 'granted') return false;
  const key = (await getPublicConfig()).push?.vapid_public_key;
  if (!key) return false;
  await register(key);
  return true;
}
