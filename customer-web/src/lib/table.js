import { readJson, writeJson } from './storage';

/**
 * Meja hasil memindai QR meja. Disimpan sebentar agar pesanan berikutnya
 * (makan di tempat) langsung tertaut ke meja yang sama.
 */
const KEY = 'kantin.table';
const TTL_MS = 3 * 60 * 60 * 1000;

export function savedTable() {
  const table = readJson(KEY, null);
  if (!table || Date.now() - table.saved_at > TTL_MS) return null;
  return table;
}

export function saveTable(token, number) {
  writeJson(KEY, { token, number, saved_at: Date.now() });
}

export function forgetTable() {
  try {
    localStorage.removeItem(KEY);
  } catch {
    // abaikan
  }
}
