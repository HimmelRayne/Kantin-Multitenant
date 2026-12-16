import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import BottomSheet from '../components/BottomSheet';
import CartBar from '../components/CartBar';
import LoadBadge from '../components/LoadBadge';
import QuantityStepper from '../components/QuantityStepper';
import { ErrorMessage, LoadingList } from '../components/StateMessage';
import { useCart } from '../lib/cart';
import { formatRupiah } from '../lib/format';
import { useApi } from '../lib/useApi';

function MenuItem({ menu, quantity, onAdd, onQuantity }) {
  return (
    <li
      className={`flex items-center justify-between gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 ${
        menu.is_available ? '' : 'opacity-60'
      }`}
    >
      <div className="min-w-0">
        <h3 className="font-semibold text-stone-900">{menu.name}</h3>
        {menu.description && <p className="mt-0.5 text-sm text-stone-500">{menu.description}</p>}
        <p className="mt-2 font-semibold text-brand-700">{formatRupiah(menu.price)}</p>
      </div>
      {!menu.is_available ? (
        <span className="shrink-0 rounded-full bg-stone-200 px-2.5 py-1 text-xs font-semibold text-stone-600">Habis</span>
      ) : quantity > 0 ? (
        <QuantityStepper value={quantity} onChange={onQuantity} label={`Jumlah ${menu.name}`} />
      ) : (
        <button
          type="button"
          onClick={onAdd}
          className="min-h-11 shrink-0 rounded-xl bg-brand-600 px-4 text-sm font-semibold text-white active:bg-brand-700"
        >
          Tambah
        </button>
      )}
    </li>
  );
}

export default function TenantPage() {
  const { slug } = useParams();
  const { data: tenant, error, loading, reload } = useApi(`/public/tenants/${encodeURIComponent(slug)}`);
  const cart = useCart();
  const [conflict, setConflict] = useState(null);

  function handleAdd(menu) {
    if (!cart.add(tenant, menu)) setConflict(menu);
  }

  return (
    <>
      <header className="sticky top-0 z-10 border-b border-stone-200 bg-white/95 px-4 pb-3 pt-[max(env(safe-area-inset-top),0.75rem)] backdrop-blur">
        <Link to="/" className="inline-flex min-h-11 items-center text-sm font-medium text-brand-700">
          ← Semua tenant
        </Link>
        {tenant && (
          <div className="flex items-start justify-between gap-3">
            <div className="min-w-0">
              <h1 className="truncate text-xl font-bold text-stone-900">{tenant.name}</h1>
              <p className="text-sm text-stone-500">Estimasi ± {tenant.load.estimated_minutes} menit</p>
            </div>
            <LoadBadge status={tenant.load.status} />
          </div>
        )}
      </header>

      <main className="px-4 pb-28 pt-4">
        {loading && <LoadingList rows={5} />}
        {error && <ErrorMessage error={error} onRetry={error.status === 404 ? undefined : reload} />}

        {tenant && (
          <>
            {tenant.load.status === 'PENUH' && (
              <p role="status" className="mb-4 rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-800">
                Tenant ini sedang penuh ({tenant.load.active_orders} pesanan diproses). Anda tetap bisa memesan,
                tetapi waktu tunggu bisa lebih lama dari estimasi.
              </p>
            )}
            {tenant.description && <p className="mb-4 text-sm text-stone-600">{tenant.description}</p>}

            {tenant.menus.length === 0 ? (
              <p className="py-10 text-center text-sm text-stone-500">Belum ada menu.</p>
            ) : (
              <ul className="space-y-3">
                {tenant.menus.map((menu) => (
                  <MenuItem
                    key={menu.id}
                    menu={menu}
                    quantity={cart.cart.tenant?.id === tenant.id ? cart.quantityOf(menu.id) : 0}
                    onAdd={() => handleAdd(menu)}
                    onQuantity={(q) => cart.setQuantity(menu.id, q)}
                  />
                ))}
              </ul>
            )}
          </>
        )}
      </main>

      <CartBar />

      <BottomSheet
        open={conflict !== null}
        title="Mulai pesanan baru?"
        message={`Keranjang berisi menu dari ${cart.cart.tenant?.name}. Satu pesanan hanya boleh dari satu tenant, jadi keranjang akan dikosongkan.`}
        confirmLabel="Kosongkan & tambah"
        onCancel={() => setConflict(null)}
        onConfirm={() => {
          cart.replaceWith(tenant, conflict);
          setConflict(null);
        }}
      />
    </>
  );
}
