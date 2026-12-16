import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import QuantityStepper from '../components/QuantityStepper';
import { api } from '../lib/api';
import { useCart } from '../lib/cart';
import { formatRupiah } from '../lib/format';
import { rememberOrder } from '../lib/myOrders';
import { forgetTable, savedTable } from '../lib/table';

const TYPES = [
  { value: 'TAKEAWAY', title: 'Bawa pulang', hint: 'Ambil sendiri saat nomor dipanggil' },
  { value: 'DINE_IN', title: 'Makan di tempat', hint: 'Pindai QR meja setelah membayar' },
];

export default function CartPage() {
  const cart = useCart();
  const navigate = useNavigate();
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');
  const [table, setTable] = useState(savedTable);
  const { tenant, lines, type } = cart.cart;
  const tableToken = type === 'DINE_IN' && table ? table.token : undefined;

  async function checkout() {
    setSubmitting(true);
    setError('');
    try {
      const result = await api('/public/orders', {
        method: 'POST',
        body: {
          tenant_id: tenant.id,
          type,
          idempotency_key: cart.checkoutKey(),
          table_token: tableToken,
          items: lines.map((l) => ({ menu_id: l.menu_id, quantity: l.quantity, note: l.note.trim() || null })),
        },
      });
      rememberOrder(result.data);
      cart.clear();
      navigate(`/pesanan/${result.data.public_token}`, { replace: true });
    } catch (err) {
      if (err.status === 409) cart.resetCheckoutKey();
      if (err.status === 422 && err.errors?.table_token) {
        // QR meja sudah diganti/nonaktif: lupakan meja, pelanggan bisa pindai ulang setelah membayar.
        forgetTable();
        setTable(null);
      }
      setError(err.firstMessage ? err.firstMessage() : err.message);
    } finally {
      setSubmitting(false);
    }
  }

  if (lines.length === 0) {
    return (
      <main className="px-4 py-16 text-center">
        <h1 className="text-lg font-bold text-stone-900">Keranjang kosong</h1>
        <Link to="/" className="mt-4 inline-flex min-h-11 items-center font-semibold text-brand-700">
          Pilih tenant
        </Link>
      </main>
    );
  }

  return (
    <>
      <header className="sticky top-0 z-10 border-b border-stone-200 bg-white/95 px-4 pb-3 pt-[max(env(safe-area-inset-top),0.75rem)] backdrop-blur">
        <Link to={`/t/${tenant.slug}`} className="inline-flex min-h-11 items-center text-sm font-medium text-brand-700">
          ← Tambah menu lain
        </Link>
        <h1 className="text-xl font-bold text-stone-900">Keranjang</h1>
        <p className="text-sm text-stone-500">{tenant.name}</p>
      </header>

      <main className="space-y-5 px-4 pb-32 pt-4">
        <ul className="space-y-3">
          {lines.map((line) => (
            <li key={line.menu_id} className="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200">
              <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-semibold text-stone-900">{line.name}</p>
                  <p className="text-sm text-stone-500">{formatRupiah(line.price)}</p>
                </div>
                <QuantityStepper value={line.quantity} onChange={(q) => cart.setQuantity(line.menu_id, q)} label={`Jumlah ${line.name}`} />
              </div>
              <label className="mt-3 block">
                <span className="sr-only">Catatan untuk {line.name}</span>
                <input
                  value={line.note}
                  onChange={(e) => cart.setNote(line.menu_id, e.target.value)}
                  maxLength={200}
                  placeholder="Catatan (opsional), mis. tidak pedas"
                  className="min-h-11 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 text-sm outline-none focus:border-brand-600"
                />
              </label>
            </li>
          ))}
        </ul>

        <fieldset>
          <legend className="mb-2 text-sm font-semibold text-stone-900">Tipe pesanan</legend>
          <div className="grid grid-cols-2 gap-3">
            {TYPES.map((option) => (
              <label
                key={option.value}
                className={`cursor-pointer rounded-2xl p-3 ring-2 ${
                  type === option.value ? 'bg-brand-50 ring-brand-600' : 'bg-white ring-stone-200'
                }`}
              >
                <input
                  type="radio"
                  name="type"
                  value={option.value}
                  checked={type === option.value}
                  onChange={() => cart.setType(option.value)}
                  className="sr-only"
                />
                <span className="block font-semibold text-stone-900">{option.title}</span>
                <span className="mt-0.5 block text-xs text-stone-500">
                  {option.value === 'DINE_IN' && table ? `Meja ${table.number} (dari QR) ditautkan otomatis` : option.hint}
                </span>
              </label>
            ))}
          </div>
        </fieldset>

        <div className="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200">
          <div className="flex justify-between text-base font-bold text-stone-900">
            <span>Total</span>
            <span>{formatRupiah(cart.total)}</span>
          </div>
          <p className="mt-1 text-xs text-stone-500">Harga final dihitung ulang oleh sistem saat pesanan dibuat.</p>
        </div>

        {error && (
          <p role="alert" className="rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-800">
            {error}
          </p>
        )}
      </main>

      <div className="fixed inset-x-0 bottom-0 z-20 mx-auto max-w-md bg-gradient-to-t from-stone-50 px-4 pb-[max(env(safe-area-inset-bottom),1rem)] pt-3">
        <button
          type="button"
          onClick={checkout}
          disabled={submitting}
          className="min-h-14 w-full rounded-2xl bg-brand-600 text-lg font-bold text-white shadow-lg active:bg-brand-700 disabled:opacity-60"
        >
          {submitting ? 'Membuat pesanan…' : `Pesan · ${formatRupiah(cart.total)}`}
        </button>
      </div>
    </>
  );
}
