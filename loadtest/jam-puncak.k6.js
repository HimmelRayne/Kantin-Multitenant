/**
 * Uji beban jam puncak (k6, https://k6.io). JALANKAN HANYA KE SERVER UJI/STAGING dengan
 * PAYMENT_PROVIDER=sandbox — skrip ini membuat pesanan sungguhan di database.
 *
 *   k6 run -e BASE_URL=https://staging.kantin.example/api/v1 loadtest/jam-puncak.k6.js
 *
 * Skenario mengacu ke spesifikasi non-fungsional proposal:
 *   - ±100 pengguna aktif bersamaan membuka katalog & memantau status pesanan;
 *   - 200 pesanan/jam di jam puncak -> diuji 3x lipat (600/jam = 10 pesanan/menit);
 *   - katalog < 1,5 dtk (p95), operasi lain < 1 dtk (p95), galat < 1%.
 * Batas checkout per IP 300/menit; dari satu komputer uji, skenario ini jauh di bawahnya.
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE_URL || 'http://localhost:8000/api/v1';

export const options = {
  scenarios: {
    pengunjung: {
      executor: 'ramping-vus',
      exec: 'browse',
      stages: [
        { duration: '1m', target: 100 },
        { duration: '8m', target: 100 },
        { duration: '1m', target: 0 },
      ],
    },
    pemesan: {
      executor: 'constant-arrival-rate',
      exec: 'checkout',
      rate: 10,
      timeUnit: '1m',
      duration: '10m',
      preAllocatedVUs: 10,
      maxVUs: 30,
    },
  },
  thresholds: {
    'http_req_duration{name:katalog}': ['p(95)<1500'],
    'http_req_duration{name:menu}': ['p(95)<1500'],
    'http_req_duration{name:pesan}': ['p(95)<1000'],
    'http_req_duration{name:qris}': ['p(95)<1000'],
    'http_req_duration{name:status}': ['p(95)<1000'],
    'http_req_duration{name:antrean}': ['p(95)<1000'],
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
  },
};

function uuid() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
  });
}

function headers(session) {
  return { headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Customer-Session': session } };
}

function pickMenu(session) {
  const tenants = http.get(`${BASE}/public/tenants`, { ...headers(session), tags: { name: 'katalog' } });
  check(tenants, { 'katalog 200': (r) => r.status === 200 });
  const list = tenants.json('data') || [];
  if (list.length === 0) return null;
  const tenant = list[Math.floor(Math.random() * list.length)];
  const detail = http.get(`${BASE}/public/tenants/${tenant.slug}`, { ...headers(session), tags: { name: 'menu' } });
  check(detail, { 'menu 200': (r) => r.status === 200 });
  const menus = (detail.json('data.menus') || []).filter((m) => m.is_available);
  return menus.length ? { tenant, menu: menus[Math.floor(Math.random() * menus.length)] } : null;
}

export function browse() {
  const session = uuid();
  pickMenu(session);
  sleep(5 + Math.random() * 10);
  const board = http.get(`${BASE}/public/queue-board`, { ...headers(session), tags: { name: 'antrean' } });
  check(board, { 'antrean 200': (r) => r.status === 200 });
  sleep(10 + Math.random() * 20);
}

export function checkout() {
  const session = uuid();
  const pick = pickMenu(session);
  if (!pick) return;

  const order = http.post(`${BASE}/public/orders`, JSON.stringify({
    tenant_id: pick.tenant.id,
    type: Math.random() < 0.6 ? 'DINE_IN' : 'TAKEAWAY',
    idempotency_key: uuid(),
    items: [{ menu_id: pick.menu.id, quantity: 1 + Math.floor(Math.random() * 2), note: null }],
  }), { ...headers(session), tags: { name: 'pesan' } });
  if (!check(order, { 'pesanan 201': (r) => r.status === 201 })) return;
  const token = order.json('data.public_token');

  const qris = http.post(`${BASE}/public/orders/${token}/payments`, '{}', { ...headers(session), tags: { name: 'qris' } });
  check(qris, { 'QR dibuat': (r) => r.status === 200 || r.status === 201 });

  for (let i = 0; i < 3; i++) {
    sleep(5);
    const status = http.get(`${BASE}/public/orders/${token}`, { ...headers(session), tags: { name: 'status' } });
    check(status, { 'status 200': (r) => r.status === 200 });
  }
}
