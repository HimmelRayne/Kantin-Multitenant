import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../lib/api';
import { formatRupiah } from '../lib/format';
import { formatCountdown, useNow } from '../lib/useNow';
import QrImage from './QrImage';

/**
 * Pembayaran QRIS dinamis untuk pesanan berstatus MENUNGGU_BAYAR.
 *
 * Pesanan TIDAK pernah dianggap lunas oleh halaman ini. Status lunas hanya berasal dari
 * backend (webhook bertanda tangan sah atau cek status langsung ke penyedia); halaman ini
 * cukup menunggu kabar lewat WebSocket/polling atau tombol "cek status".
 */
export default function PaymentPanel({ order, onOrderChange, onReload }) {
  const token = order.public_token;
  const [payment, setPayment] = useState(null);
  const [busy, setBusy] = useState('create');
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState('');
  const [confirmCancel, setConfirmCancel] = useState(false);
  const now = useNow(1000, Boolean(payment));
  // Callback induk disimpan di ref agar efek pembuatan QR tidak terpicu ulang tiap render.
  const reload = useRef(onReload);
  useEffect(() => {
    reload.current = onReload;
  });

  const base = `/public/orders/${encodeURIComponent(token)}`;

  const createQr = useCallback(async () => {
    setBusy('create');
    setError(null);
    setNotice('');
    try {
      const { data } = await api(`${base}/payments`, { method: 'POST' });
      setPayment(data);
      if (data.status === 'BERHASIL') reload.current(); // QR sebelumnya ternyata sudah dibayar
    } catch (err) {
      setError(err);
      if (err.status === 409) reload.current(); // pesanan sudah dibayar / kedaluwarsa / dibatalkan
    } finally {
      setBusy('');
    }
  }, [base]);

  useEffect(() => {
    createQr();
  }, [createQr]);

  async function checkStatus() {
    setBusy('check');
    setError(null);
    setNotice('');
    try {
      const { data } = await api(`${base}/payments/check`, { method: 'POST' });
      if (data.payment) setPayment(data.payment);
      onOrderChange(data.order);
      if (data.order.status === 'MENUNGGU_BAYAR' && data.payment?.status === 'PENDING') {
        setNotice('Pembayaran belum diterima. Bila sudah membayar, tunggu beberapa detik lalu cek lagi.');
      }
    } catch (err) {
      setError(err);
    } finally {
      setBusy('');
    }
  }

  async function cancelOrder() {
    setConfirmCancel(false);
    setBusy('cancel');
    setError(null);
    try {
      const { data } = await api(`${base}/cancel`, { method: 'POST' });
      onOrderChange(data);
    } catch (err) {
      setError(err);
      reload.current();
    } finally {
      setBusy('');
    }
  }

  async function simulateSandbox() {
    setBusy('simulate');
    setError(null);
    try {
      await api(`/public/sandbox/payments/${encodeURIComponent(payment.reference)}/pay`, { method: 'POST' });
      reload.current();
    } catch (err) {
      setError(err);
    } finally {
      setBusy('');
    }
  }

  const expiresAt = payment?.expires_at ? Date.parse(payment.expires_at) : null;
  const remaining = expiresAt ? Math.max(0, (expiresAt - now) / 1000) : null;
  const usable = payment?.status === 'PENDING' && (remaining === null || remaining > 0);
  const failed = payment?.status === 'GAGAL';

  return (
    <section className="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
      <div className="flex items-baseline justify-between gap-3">
        <h2 className="text-lg font-bold text-stone-900">Bayar dengan QRIS</h2>
        <span className="text-lg font-bold text-brand-700">{formatRupiah(order.total_amount)}</span>
      </div>

      {payment?.sandbox && (
        <p className="mt-3 rounded-xl border-2 border-dashed border-amber-400 bg-amber-50 px-3 py-2 text-center text-xs font-bold uppercase tracking-wide text-amber-900">
          {payment.sandbox_label || 'Mode sandbox — bukan pembayaran nyata'}
        </p>
      )}

      <div className="mt-4">
        <QrImage value={payment?.qr_string} fallbackUrl={payment?.qr_image_url} dimmed={Boolean(payment) && !usable} />
      </div>

      <div className="mt-3 text-center text-sm" aria-live="polite">
        {busy === 'create' && <p className="text-stone-500">Menyiapkan QR…</p>}
        {usable && remaining !== null && (
          <p className="text-stone-600">
            QR berlaku <strong className="font-mono text-stone-900">{formatCountdown(remaining)}</strong>
          </p>
        )}
        {payment && !usable && !failed && busy !== 'create' && (
          <p className="font-semibold text-red-700">QR sudah tidak berlaku.</p>
        )}
      </div>

      {payment?.sandbox && payment.provider !== 'sandbox' && payment.qr_image_url && usable && (
        <p className="mt-3 text-center text-xs text-stone-500">
          Uji sandbox penyedia: tempel{' '}
          <a href={payment.qr_image_url} target="_blank" rel="noreferrer" className="font-semibold text-brand-700 underline">
            URL gambar QR ini
          </a>{' '}
          ke QRIS Simulator penyedia.
        </p>
      )}

      {usable && (
        <ol className="mt-4 list-decimal space-y-1 pl-5 text-sm text-stone-600">
          <li>Buka aplikasi e-wallet atau m-banking yang mendukung QRIS.</li>
          <li>Pindai QR di atas, periksa nominal, lalu bayar.</li>
          <li>Biarkan halaman ini terbuka — status berubah otomatis setelah pembayaran dikonfirmasi sistem.</li>
        </ol>
      )}

      {error && (
        <p role="alert" className="mt-4 rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-800">
          {error.firstMessage ? error.firstMessage() : error.message}
        </p>
      )}
      {notice && <p className="mt-4 rounded-xl bg-stone-100 px-3 py-2.5 text-sm text-stone-700">{notice}</p>}

      <div className="mt-5 space-y-3">
        {usable ? (
          <button
            type="button"
            onClick={checkStatus}
            disabled={Boolean(busy)}
            className="min-h-12 w-full rounded-2xl bg-brand-600 font-bold text-white active:bg-brand-700 disabled:opacity-60"
          >
            {busy === 'check' ? 'Mengecek…' : 'Saya sudah bayar — cek status'}
          </button>
        ) : (
          busy !== 'create' && (
            <button
              type="button"
              onClick={createQr}
              disabled={Boolean(busy)}
              className="min-h-12 w-full rounded-2xl bg-brand-600 font-bold text-white active:bg-brand-700 disabled:opacity-60"
            >
              {failed || !payment ? 'Coba buat QR lagi' : 'Buat QR baru'}
            </button>
          )
        )}

        {payment?.provider === 'sandbox' && usable && (
          <button
            type="button"
            onClick={simulateSandbox}
            disabled={Boolean(busy)}
            className="min-h-12 w-full rounded-2xl border-2 border-dashed border-amber-500 bg-amber-50 text-sm font-bold text-amber-900 disabled:opacity-60"
          >
            {busy === 'simulate' ? 'Menyimulasikan…' : 'Simulasikan pembayaran berhasil (SANDBOX)'}
          </button>
        )}

        {confirmCancel ? (
          <div className="rounded-2xl bg-red-50 p-3 text-sm text-red-900">
            <p className="font-semibold">Batalkan pesanan ini?</p>
            <p className="mt-0.5 text-red-800">QR akan dinonaktifkan. Jangan membayar setelah membatalkan.</p>
            <div className="mt-3 grid grid-cols-2 gap-2">
              <button type="button" onClick={() => setConfirmCancel(false)} className="min-h-11 rounded-xl bg-white font-semibold text-stone-700 ring-1 ring-stone-300">
                Tidak
              </button>
              <button type="button" onClick={cancelOrder} className="min-h-11 rounded-xl bg-red-600 font-semibold text-white active:bg-red-700">
                Ya, batalkan
              </button>
            </div>
          </div>
        ) : (
          <button
            type="button"
            onClick={() => setConfirmCancel(true)}
            disabled={Boolean(busy)}
            className="min-h-11 w-full rounded-2xl text-sm font-semibold text-stone-500 active:bg-stone-100 disabled:opacity-60"
          >
            {busy === 'cancel' ? 'Membatalkan…' : 'Batalkan pesanan'}
          </button>
        )}
      </div>
    </section>
  );
}
