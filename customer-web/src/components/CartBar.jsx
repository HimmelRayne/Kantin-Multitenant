import { Link } from 'react-router-dom';
import { useCart } from '../lib/cart';
import { formatRupiah } from '../lib/format';

/**
 * Bar keranjang menempel di bawah layar selama keranjang berisi.
 */
export default function CartBar() {
  const { count, total, cart } = useCart();
  if (count === 0) return null;

  return (
    <div className="fixed inset-x-0 bottom-0 z-20 mx-auto max-w-md px-4 pb-[max(env(safe-area-inset-bottom),1rem)]">
      <Link
        to="/keranjang"
        className="flex min-h-14 items-center justify-between rounded-2xl bg-brand-600 px-5 text-white shadow-lg active:bg-brand-700"
      >
        <span className="text-sm">
          <strong className="text-base">{count} item</strong> · {cart.tenant?.name}
        </span>
        <span className="font-bold">{formatRupiah(total)} →</span>
      </Link>
    </div>
  );
}
