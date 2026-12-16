import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../lib/api';
import { useChannel, usePolling } from '../lib/useRealtime';
import { useNow } from '../lib/useNow';

/**
 * Layar antrean publik (TV/monitor di area kantin): nomor yang SIAP DIAMBIL dan yang
 * sedang dimasak, per tenant. Tanpa nama pelanggan maupun isi pesanan.
 * Buka di browser layar penuh (F11): http://alamat-web/antrean
 */
const HIGHLIGHT_MS = 15000;

function useQueueBoard() {
  const [board, setBoard] = useState(null);
  const [error, setError] = useState(null);
  const [fresh, setFresh] = useState({}); // order_number -> waktu mulai siap
  const knownReady = useRef(null);

  const load = useCallback(async () => {
    try {
      const { data } = await api('/public/queue-board');
      const ready = data.flatMap((t) => t.ready.map((o) => o.order_number));
      if (knownReady.current) {
        const added = ready.filter((n) => !knownReady.current.has(n));
        if (added.length) {
          const at = Date.now();
          setFresh((f) => ({ ...f, ...Object.fromEntries(added.map((n) => [n, at])) }));
        }
      }
      knownReady.current = new Set(ready);
      setBoard(data);
      setError(null);
    } catch (err) {
      setError(err);
    }
  }, []);

  return { board, error, fresh, load };
}

export default function QueueBoardPage() {
  const { board, error, fresh, load } = useQueueBoard();
  const now = useNow(1000);
  const timer = useRef(null);

  useEffect(() => {
    document.title = 'Antrean Kantin';
    load();
    return () => clearTimeout(timer.current);
  }, [load]);

  // Banyak event beruntun (jam sibuk) digabung menjadi satu muat ulang.
  useChannel('queue-board', 'order.changed', () => {
    clearTimeout(timer.current);
    timer.current = setTimeout(load, 700);
  });
  const realtime = usePolling(load, { connectedMs: 30000, fallbackMs: 10000 });

  const clock = new Date(now).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });

  return (
    <div className="flex min-h-dvh flex-col bg-stone-950 p-6 text-white">
      <header className="mb-6 flex items-end justify-between">
        <div>
          <p className="text-lg font-medium uppercase tracking-widest text-brand-100/70">Kantin Kampus</p>
          <h1 className="text-5xl font-bold">Antrean Pesanan</h1>
        </div>
        <div className="text-right">
          <p className="font-mono text-6xl font-bold tabular-nums">{clock}</p>
          <p className={`text-sm ${realtime === 'connected' ? 'text-emerald-400' : 'text-stone-400'}`}>
            {realtime === 'connected' ? '● Langsung' : error ? 'Koneksi terputus — mencoba lagi' : 'Diperbarui berkala'}
          </p>
        </div>
      </header>

      {!board ? (
        <p className="text-2xl text-stone-400">{error ? error.message : 'Memuat antrean…'}</p>
      ) : (
        <div className="grid flex-1 auto-rows-fr grid-cols-2 gap-4 xl:grid-cols-4">
          {board.map(({ tenant, ready, cooking }) => (
            <section key={tenant.id} className="flex min-h-0 flex-col rounded-3xl bg-stone-900 p-5 ring-1 ring-stone-800">
              <h2 className="truncate text-2xl font-bold">
                <span className="text-stone-500">{tenant.code}</span> {tenant.name}
              </h2>

              <p className="mt-4 text-sm font-semibold uppercase tracking-wide text-emerald-400">Siap diambil</p>
              <ul className="mt-2 flex flex-wrap gap-2">
                {ready.length === 0 && <li className="text-xl text-stone-600">—</li>}
                {ready.map((o) => {
                  const isNew = fresh[o.order_number] && now - fresh[o.order_number] < HIGHLIGHT_MS;
                  return (
                    <li
                      key={o.order_number}
                      className={`rounded-2xl px-4 py-2 font-mono text-4xl font-bold ${
                        isNew ? 'animate-pulse bg-emerald-400 text-stone-950' : 'bg-emerald-600 text-white'
                      }`}
                    >
                      {o.order_number}
                      {o.table_number && <span className="ml-2 align-middle font-sans text-base font-semibold opacity-80">Meja {o.table_number}</span>}
                    </li>
                  );
                })}
              </ul>

              <p className="mt-5 text-sm font-semibold uppercase tracking-wide text-amber-400">Sedang dimasak</p>
              <ul className="mt-2 flex flex-wrap gap-2">
                {cooking.length === 0 && <li className="text-lg text-stone-600">—</li>}
                {cooking.map((o) => (
                  <li key={o.order_number} className="rounded-xl bg-stone-800 px-3 py-1 font-mono text-2xl text-stone-200">
                    {o.order_number}
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      )}

      <footer className="mt-6 text-center text-lg text-stone-400">
        Ambil pesanan sendiri di tenant saat nomor Anda tampil di kolom <strong className="text-emerald-400">Siap diambil</strong>.
      </footer>
    </div>
  );
}
