import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { uuidv4 } from './session';
import { readJson, writeJson } from './storage';

/**
 * Keranjang pelanggan. Satu keranjang = satu tenant = satu pesanan = satu pembayaran.
 * Harga di sini hanya untuk tampilan; total final dihitung ulang oleh server.
 */
const CART_KEY = 'kantin.cart';
const EMPTY = { tenant: null, lines: [], type: 'TAKEAWAY', checkoutKey: null };
const MAX_QTY = 20;

const CartContext = createContext(null);

export function CartProvider({ children }) {
  const [cart, setCart] = useState(() => ({ ...EMPTY, ...readJson(CART_KEY, EMPTY) }));

  useEffect(() => writeJson(CART_KEY, cart), [cart]);

  // Isi keranjang berubah -> kunci checkout baru. Kunci yang sama dipakai ulang hanya
  // saat checkout yang sama dikirim ulang (mis. koneksi putus), sehingga tidak dobel.
  const update = useCallback((fn) => setCart((c) => ({ ...fn(c), checkoutKey: null })), []);

  const api = useMemo(() => {
    const lineFor = (menu) => ({ menu_id: menu.id, name: menu.name, price: menu.price, quantity: 1, note: '' });

    return {
      cart,
      count: cart.lines.reduce((sum, l) => sum + l.quantity, 0),
      total: cart.lines.reduce((sum, l) => sum + l.price * l.quantity, 0),
      quantityOf: (menuId) => cart.lines.find((l) => l.menu_id === menuId)?.quantity ?? 0,

      /** @returns {boolean} false bila keranjang berisi tenant lain (perlu konfirmasi). */
      add(tenant, menu) {
        if (cart.tenant && cart.tenant.id !== tenant.id && cart.lines.length > 0) return false;
        update((c) => {
          const existing = c.lines.find((l) => l.menu_id === menu.id);
          const lines = existing
            ? c.lines.map((l) => (l.menu_id === menu.id ? { ...l, quantity: Math.min(MAX_QTY, l.quantity + 1) } : l))
            : [...c.lines, lineFor(menu)];
          return { ...c, tenant: pickTenant(tenant), lines };
        });
        return true;
      },
      replaceWith(tenant, menu) {
        update(() => ({ ...EMPTY, tenant: pickTenant(tenant), lines: [lineFor(menu)] }));
      },
      setQuantity(menuId, quantity) {
        update((c) => {
          const lines =
            quantity <= 0
              ? c.lines.filter((l) => l.menu_id !== menuId)
              : c.lines.map((l) => (l.menu_id === menuId ? { ...l, quantity: Math.min(MAX_QTY, quantity) } : l));
          return { ...c, lines, tenant: lines.length ? c.tenant : null };
        });
      },
      setNote(menuId, note) {
        update((c) => ({ ...c, lines: c.lines.map((l) => (l.menu_id === menuId ? { ...l, note: note.slice(0, 200) } : l)) }));
      },
      setType(type) {
        update((c) => ({ ...c, type }));
      },
      clear() {
        setCart(EMPTY);
      },
      /** Kunci idempotensi untuk isi keranjang saat ini. */
      checkoutKey() {
        if (cart.checkoutKey) return cart.checkoutKey;
        const key = uuidv4();
        setCart((c) => ({ ...c, checkoutKey: key }));
        return key;
      },
      resetCheckoutKey() {
        setCart((c) => ({ ...c, checkoutKey: null }));
      },
    };
  }, [cart, update]);

  return <CartContext.Provider value={api}>{children}</CartContext.Provider>;
}

function pickTenant(tenant) {
  return { id: tenant.id, slug: tenant.slug, name: tenant.name, code: tenant.code };
}

export function useCart() {
  const context = useContext(CartContext);
  if (!context) throw new Error('useCart harus dipakai di dalam <CartProvider>');
  return context;
}
