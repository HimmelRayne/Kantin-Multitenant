import { readJson, writeJson } from './storage';

/**
 * Daftar pesanan milik browser ini, agar pelanggan bisa kembali ke halaman status.
 */
const KEY = 'kantin.myOrders';
const MAX = 10;
const DAY_MS = 24 * 60 * 60 * 1000;

export function rememberOrder(order) {
  const list = readJson(KEY, []).filter((o) => o.public_token !== order.public_token);
  list.unshift({
    public_token: order.public_token,
    order_number: order.order_number,
    tenant_name: order.tenant?.name ?? '',
    created_at: order.created_at,
  });
  writeJson(KEY, list.slice(0, MAX));
}

export function recentOrders() {
  const now = Date.now();
  return readJson(KEY, []).filter((o) => now - new Date(o.created_at).getTime() < DAY_MS);
}
