import { useState } from 'react';
import { api } from '../lib/api';
import { savedTable } from '../lib/table';

/**
 * Pesanan makan di tempat yang belum punya meja: minta pelanggan memindai QR meja
 * (kamera HP membuka /meja/{kode}). Bila QR meja sudah dipindai sebelumnya, cukup satu ketukan.
 */
export default function TableLinkCard({ order, onOrderChange }) {
  const [table] = useState(savedTable);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function link() {
    setBusy(true);
    setError('');
    try {
      const { data } = await api(`/public/orders/${encodeURIComponent(order.public_token)}/table`, {
        method: 'POST',
        body: { qr_token: table.token },
      });
      onOrderChange(data);
    } catch (err) {
      setError(err.firstMessage ? err.firstMessage() : err.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="rounded-2xl bg-violet-50 p-4 text-sm text-violet-900 ring-1 ring-violet-200">
      <p className="font-semibold">Sudah duduk? Tautkan meja Anda</p>
      <p className="mt-1">
        Pindai <strong>QR yang tertempel di meja</strong> dengan kamera HP. Staf tidak mengantar pesanan — nomor meja hanya
        membantu bila ada yang perlu dikonfirmasi.
      </p>
      {table && (
        <button
          type="button"
          onClick={link}
          disabled={busy}
          className="mt-3 min-h-12 w-full rounded-2xl bg-violet-700 font-bold text-white active:bg-violet-800 disabled:opacity-60"
        >
          {busy ? 'Menautkan…' : `Tautkan ke Meja ${table.number}`}
        </button>
      )}
      {error && (
        <p role="alert" className="mt-2 text-red-700">
          {error}
        </p>
      )}
    </section>
  );
}
