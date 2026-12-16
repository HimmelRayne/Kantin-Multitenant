import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import PaymentPanel from '../components/PaymentPanel';
import PushOptIn from '../components/PushOptIn';
import { ErrorMessage, LoadingList } from '../components/StateMessage';
import TableLinkCard from '../components/TableLinkCard';
import { api } from '../lib/api';
import { formatRupiah } from '../lib/format';
import { useChannel, usePolling } from '../lib/useRealtime';

// Status berubah seketika lewat WebSocket (kanal order.{token}); polling tetap berjalan
// sebagai cadangan: 30 detik bila WebSocket tersambung, 5 detik bila tidak.
const FINAL = ['SELESAI', 'DIBATALKAN', 'KEDALUWARSA'];

const STEPS = [
  { status: 'MENUNGGU_BAYAR', label: 'Menunggu bayar' },
  { status: 'DIBAYAR', label: 'Diterima tenant' },
  { status: 'DIMASAK', label: 'Dimasak' },
  { status: 'SIAP_DIAMBIL', label: 'Siap diambil' },
  { status: 'SELESAI', label: 'Selesai' },
];

/** Bunyi singkat "ting-ting" saat pesanan siap (diabaikan bila browser memblokir audio). */
function playReadyChime() {
  try {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;
    const ctx = new AudioCtx();
    [0, 0.25].forEach((offset, i) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.frequency.value = i === 0 ? 880 : 1175;
      gain.gain.setValueAtTime(0.0001, ctx.currentTime + offset);
      gain.gain.exponentialRampToValueAtTime(0.3, ctx.currentTime + offset + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + offset + 0.35);
      osc.connect(gain).connect(ctx.destination);
      osc.start(ctx.currentTime + offset);
      osc.stop(ctx.currentTime + offset + 0.4);
    });
    setTimeout(() => ctx.close(), 1000);
  } catch {
    // audio tidak tersedia
  }
}

function StatusBanner({ order }) {
  switch (order.status) {
    case 'SIAP_DIAMBIL':
      return (
        <div className="rounded-2xl bg-emerald-600 p-5 text-center text-white">
          <p className="text-2xl font-bold">Pesanan siap diambil!</p>
          <p className="mt-1">Tunjukkan nomor ini di {order.tenant?.name}.</p>
        </div>
      );
    case 'SELESAI':
      return <div className="rounded-2xl bg-stone-100 p-4 text-center text-stone-700">Pesanan sudah diambil. Selamat makan!</div>;
    case 'DIBATALKAN':
      return <div className="rounded-2xl bg-red-50 p-4 text-center text-red-800">Pesanan dibatalkan.</div>;
    case 'KEDALUWARSA':
      return (
        <div className="rounded-2xl bg-red-50 p-4 text-center text-red-800">
          Batas waktu pembayaran habis. Silakan pesan ulang.
        </div>
      );
    case 'MENUNGGU_BAYAR':
      return null; // panel pembayaran
    default:
      return (
        <div className="rounded-2xl bg-brand-50 p-4 text-sm text-brand-700">
          Pembayaran diterima. Estimasi siap ± {order.estimated_minutes} menit.
        </div>
      );
  }
}

export default function OrderStatusPage() {
  const { token } = useParams();
  const [order, setOrder] = useState(null);
  const [error, setError] = useState(null);
  const lastStatus = useRef(null);

  const applyOrder = useCallback((data) => {
    if (lastStatus.current && lastStatus.current !== 'SIAP_DIAMBIL' && data.status === 'SIAP_DIAMBIL') {
      navigator.vibrate?.([200, 100, 200]);
      playReadyChime();
    }
    lastStatus.current = data.status;
    setOrder(data);
    setError(null);
  }, []);

  const load = useCallback(async () => {
    try {
      const { data } = await api(`/public/orders/${encodeURIComponent(token)}`);
      applyOrder(data);
    } catch (err) {
      setError(err);
    }
  }, [token, applyOrder]);

  useEffect(() => {
    load();
  }, [load]);

  const isFinal = order ? FINAL.includes(order.status) : false;
  useChannel(isFinal ? null : `order.${token}`, 'order.changed', load);
  const realtime = usePolling(load, { connectedMs: 30000, fallbackMs: 5000, enabled: Boolean(order) && !isFinal });

  if (!order) {
    return (
      <main className="px-4 py-8">
        {error ? <ErrorMessage error={error} onRetry={error.status === 404 ? undefined : load} /> : <LoadingList rows={3} />}
      </main>
    );
  }

  const currentStep = STEPS.findIndex((s) => s.status === order.status);
  const inKitchen = ['DIBAYAR', 'DIMASAK'].includes(order.status);
  const needsTable = order.type === 'DINE_IN' && !order.table_number && ['DIBAYAR', 'DIMASAK', 'SIAP_DIAMBIL'].includes(order.status);

  return (
    <main className="space-y-4 px-4 pb-10 pt-[max(env(safe-area-inset-top),1rem)]">
      <div className="flex items-center justify-between">
        <Link to="/" className="inline-flex min-h-11 items-center text-sm font-medium text-brand-700">
          ← Katalog
        </Link>
        {!isFinal && (
          <span className="text-xs text-stone-500">
            {realtime === 'connected' ? '● Pembaruan langsung' : 'Diperbarui tiap 5 detik'}
          </span>
        )}
      </div>

      <section className="rounded-3xl bg-white p-6 text-center shadow-sm ring-1 ring-stone-200">
        <p className="text-sm text-stone-500">Nomor pesanan</p>
        <p className="mt-1 font-mono text-5xl font-bold tracking-tight text-stone-900">{order.order_number}</p>
        <p className="mt-2 text-sm text-stone-600">
          {order.tenant?.name} · {order.type === 'DINE_IN' ? 'Makan di tempat' : 'Bawa pulang'}
          {order.table_number ? ` · Meja ${order.table_number}` : ''}
        </p>
      </section>

      <StatusBanner order={order} />

      {order.status === 'MENUNGGU_BAYAR' && <PaymentPanel order={order} onOrderChange={applyOrder} onReload={load} />}

      {inKitchen && <PushOptIn />}
      {needsTable && <TableLinkCard order={order} onOrderChange={applyOrder} />}

      {currentStep >= 0 && (
        <ol className="flex justify-between gap-1 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200">
          {STEPS.map((step, index) => (
            <li key={step.status} className="flex flex-1 flex-col items-center text-center">
              <span
                className={`flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold ${
                  index <= currentStep ? 'bg-brand-600 text-white' : 'bg-stone-200 text-stone-500'
                }`}
              >
                {index + 1}
              </span>
              <span className={`mt-1 text-[11px] leading-tight ${index === currentStep ? 'font-semibold text-stone-900' : 'text-stone-500'}`}>
                {step.label}
              </span>
            </li>
          ))}
        </ol>
      )}

      <section className="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200">
        <ul className="divide-y divide-stone-100">
          {order.items.map((item) => (
            <li key={item.id} className="flex justify-between gap-3 py-2 text-sm">
              <div>
                <p className="font-medium text-stone-900">
                  {item.quantity}× {item.menu_name}
                </p>
                {item.note && <p className="text-xs text-stone-500">Catatan: {item.note}</p>}
              </div>
              <span className="shrink-0 text-stone-700">{formatRupiah(item.subtotal)}</span>
            </li>
          ))}
        </ul>
        <div className="mt-2 flex justify-between border-t border-stone-200 pt-3 font-bold text-stone-900">
          <span>Total</span>
          <span>{formatRupiah(order.total_amount)}</span>
        </div>
      </section>

      {error && <p className="text-center text-xs text-stone-500">Gagal memperbarui status, mencoba lagi…</p>}
    </main>
  );
}
