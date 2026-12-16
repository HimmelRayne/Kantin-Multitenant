import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ErrorMessage, LoadingList } from '../components/StateMessage';
import { api } from '../lib/api';
import { recentOrders } from '../lib/myOrders';
import { saveTable } from '../lib/table';

const LINKABLE = ['MENUNGGU_BAYAR', 'DIBAYAR', 'DIMASAK', 'SIAP_DIAMBIL'];

/**
 * Dibuka dari QR yang tertempel di meja (/meja/{kode}).
 * - Pesanan "makan di tempat" milik browser ini yang belum punya meja langsung ditautkan.
 * - Pesanan "bawa pulang" bisa diubah menjadi makan di meja ini (pilihan pelanggan).
 * - Meja disimpan sementara sehingga pesanan makan di tempat berikutnya otomatis tertaut.
 */
export default function TablePage() {
  const { qrToken } = useParams();
  const [table, setTable] = useState(null);
  const [orders, setOrders] = useState(null);
  const [error, setError] = useState(null);
  const [results, setResults] = useState({}); // public_token -> { state, message }

  useEffect(() => {
    let cancelled = false;

    async function link(order) {
      const { data } = await api(`/public/orders/${encodeURIComponent(order.public_token)}/table`, {
        method: 'POST',
        body: { qr_token: qrToken },
      });
      return data;
    }

    (async () => {
      try {
        const { data } = await api(`/public/tables/${encodeURIComponent(qrToken)}`);
        if (cancelled) return;
        setTable(data);
        saveTable(qrToken, data.number);

        const fetched = await Promise.all(
          recentOrders().map((o) =>
            api(`/public/orders/${encodeURIComponent(o.public_token)}`)
              .then((r) => r.data)
              .catch(() => null),
          ),
        );
        let active = fetched.filter((o) => o && LINKABLE.includes(o.status));

        // Tautkan otomatis pesanan makan di tempat yang belum punya meja.
        active = await Promise.all(
          active.map(async (order) => {
            if (order.type !== 'DINE_IN' || order.table_number) return order;
            try {
              const linked = await link(order);
              if (!cancelled) setResults((r) => ({ ...r, [order.public_token]: { state: 'linked' } }));
              return linked;
            } catch (err) {
              if (!cancelled) setResults((r) => ({ ...r, [order.public_token]: { state: 'error', message: err.message } }));
              return order;
            }
          }),
        );
        if (!cancelled) setOrders(active);
      } catch (err) {
        if (!cancelled) setError(err);
      }
    })();

    return () => {
      cancelled = true;
    };
  }, [qrToken]);

  async function moveHere(order) {
    setResults((r) => ({ ...r, [order.public_token]: { state: 'working' } }));
    try {
      const { data } = await api(`/public/orders/${encodeURIComponent(order.public_token)}/table`, {
        method: 'POST',
        body: { qr_token: qrToken },
      });
      setOrders((list) => list.map((o) => (o.public_token === data.public_token ? data : o)));
      setResults((r) => ({ ...r, [order.public_token]: { state: 'linked' } }));
    } catch (err) {
      setResults((r) => ({ ...r, [order.public_token]: { state: 'error', message: err.firstMessage ? err.firstMessage() : err.message } }));
    }
  }

  if (error) {
    return (
      <main className="px-4 py-10">
        <ErrorMessage error={error.status === 404 ? { message: 'QR meja tidak dikenal atau meja sedang tidak dipakai. Hubungi pengelola kantin.' } : error} />
        <Link to="/" className="mt-6 flex min-h-12 items-center justify-center rounded-2xl bg-brand-600 font-bold text-white">
          Lihat menu
        </Link>
      </main>
    );
  }

  if (!table || !orders) {
    return (
      <main className="px-4 py-8">
        <LoadingList rows={2} />
      </main>
    );
  }

  return (
    <main className="space-y-4 px-4 pb-10 pt-[max(env(safe-area-inset-top),1rem)]">
      <section className="rounded-3xl bg-violet-700 p-6 text-center text-white">
        <p className="text-sm text-violet-200">Anda duduk di</p>
        <p className="mt-1 text-5xl font-bold">Meja {table.number}</p>
      </section>

      {orders.length === 0 ? (
        <p className="rounded-2xl bg-white p-4 text-sm text-stone-600 shadow-sm ring-1 ring-stone-200">
          Meja tersimpan. Pesanan <strong>makan di tempat</strong> berikutnya dari HP ini otomatis tertaut ke Meja {table.number}.
        </p>
      ) : (
        <section className="space-y-3">
          <h2 className="text-sm font-semibold text-stone-900">Pesanan Anda yang sedang berjalan</h2>
          {orders.map((order) => {
            const result = results[order.public_token];
            const here = order.table_number === table.number;
            return (
              <article key={order.public_token} className="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200">
                <div className="flex items-center justify-between gap-3">
                  <div>
                    <p className="font-mono text-2xl font-bold text-stone-900">{order.order_number}</p>
                    <p className="text-xs text-stone-500">{order.tenant?.name}</p>
                  </div>
                  <Link to={`/pesanan/${order.public_token}`} className="min-h-11 content-center text-sm font-semibold text-brand-700">
                    Lihat status →
                  </Link>
                </div>
                {here ? (
                  <p className="mt-3 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800">
                    ✓ Tertaut ke Meja {table.number}
                  </p>
                ) : (
                  <button
                    type="button"
                    onClick={() => moveHere(order)}
                    disabled={result?.state === 'working'}
                    className="mt-3 min-h-11 w-full rounded-xl bg-violet-700 text-sm font-bold text-white active:bg-violet-800 disabled:opacity-60"
                  >
                    {result?.state === 'working'
                      ? 'Menautkan…'
                      : order.type === 'TAKEAWAY'
                        ? `Makan di sini (Meja ${table.number})`
                        : `Pindahkan ke Meja ${table.number}`}
                  </button>
                )}
                {result?.state === 'error' && <p className="mt-2 text-sm text-red-700">{result.message}</p>}
              </article>
            );
          })}
        </section>
      )}

      <Link to="/" className="flex min-h-12 items-center justify-center rounded-2xl bg-brand-600 font-bold text-white active:bg-brand-700">
        Pesan menu lain
      </Link>
    </main>
  );
}
