import { useState } from 'react';
import { Link } from 'react-router-dom';
import CartBar from '../components/CartBar';
import LoadBadge from '../components/LoadBadge';
import { ErrorMessage, LoadingList } from '../components/StateMessage';
import { recentOrders } from '../lib/myOrders';
import { savedTable } from '../lib/table';
import { useApi } from '../lib/useApi';
import { useChannel } from '../lib/useRealtime';

function MyOrders() {
  const [orders] = useState(recentOrders);
  if (orders.length === 0) return null;

  return (
    <section className="mb-4">
      <h2 className="mb-2 text-sm font-semibold text-stone-900">Pesanan Anda</h2>
      <ul className="flex gap-2 overflow-x-auto pb-1">
        {orders.slice(0, 5).map((o) => (
          <li key={o.public_token} className="shrink-0">
            <Link
              to={`/pesanan/${o.public_token}`}
              className="block min-h-11 rounded-xl bg-white px-3 py-2 shadow-sm ring-1 ring-stone-200 active:bg-stone-50"
            >
              <span className="block font-mono font-bold text-stone-900">{o.order_number}</span>
              <span className="block text-xs text-stone-500">{o.tenant_name}</span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}

function TenantCard({ tenant }) {
  return (
    <li>
      <Link
        to={`/t/${tenant.slug}`}
        className="block rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 active:bg-stone-50"
      >
        <div className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="truncate text-base font-semibold text-stone-900">{tenant.name}</h2>
            {tenant.description && <p className="mt-0.5 line-clamp-2 text-sm text-stone-500">{tenant.description}</p>}
          </div>
          <LoadBadge status={tenant.load.status} />
        </div>
        <p className="mt-3 text-sm text-stone-600">
          Estimasi <strong className="text-stone-900">± {tenant.load.estimated_minutes} menit</strong>
          <span className="text-stone-400"> · {tenant.load.active_orders} pesanan diproses</span>
        </p>
      </Link>
    </li>
  );
}

function TableBanner() {
  const [table] = useState(savedTable);
  if (!table) return null;
  return (
    <p className="mb-4 rounded-xl bg-violet-50 px-3 py-2 text-sm text-violet-800 ring-1 ring-violet-200">
      Anda di <strong>Meja {table.number}</strong>. Pesanan makan di tempat otomatis tertaut ke meja ini.
    </p>
  );
}

export default function CatalogPage() {
  const { data: tenants, error, loading, reload, setData } = useApi('/public/tenants');

  // Status beban (Lancar/Ramai/Penuh) berubah seketika lewat WebSocket.
  useChannel('tenant-load', 'tenant.load', ({ tenant_id: id, load }) => {
    setData((list) => list?.map((t) => (t.id === id ? { ...t, load: { ...t.load, ...load } } : t)));
  });

  return (
    <>
      <header className="sticky top-0 z-10 border-b border-stone-200 bg-white/95 px-4 pb-3 pt-[max(env(safe-area-inset-top),0.75rem)] backdrop-blur">
        <p className="text-xs font-medium uppercase tracking-wide text-brand-600">Kantin Kampus</p>
        <h1 className="text-xl font-bold text-stone-900">Mau makan apa hari ini?</h1>
      </header>

      <main className="px-4 pb-28 pt-4">
        <TableBanner />
        <MyOrders />
        <p className="mb-4 rounded-xl bg-brand-50 px-3 py-2 text-xs text-brand-700">
          Tenant berstatus <strong>Lancar</strong> biasanya lebih cepat menyiapkan pesanan.
        </p>

        {loading && <LoadingList />}
        {error && <ErrorMessage error={error} onRetry={reload} />}
        {tenants && tenants.length === 0 && (
          <p className="py-10 text-center text-sm text-stone-500">Belum ada tenant yang buka.</p>
        )}
        {tenants && tenants.length > 0 && (
          <ul className="space-y-3">
            {tenants.map((tenant) => (
              <TenantCard key={tenant.id} tenant={tenant} />
            ))}
          </ul>
        )}
      </main>

      <CartBar />
    </>
  );
}
