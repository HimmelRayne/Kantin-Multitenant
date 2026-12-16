import { useEffect, useState } from 'react';
import { enablePush, pushSupport, refreshPushIfGranted } from '../lib/push';

const REASONS = {
  ios: 'Di iPhone/iPad (iOS 16.4+): ketuk Bagikan → "Tambah ke Layar Utama", buka kantin dari ikon itu, lalu aktifkan notifikasi.',
  insecure: 'Notifikasi hanya tersedia di alamat HTTPS.',
  browser: 'Browser ini belum mendukung notifikasi.',
};

/**
 * Ajakan mengaktifkan Web Push "pesanan siap diambil". Bila tidak didukung, pelanggan
 * diberi tahu bahwa halaman ini tetap memperbarui status selama terbuka.
 */
export default function PushOptIn() {
  const [support] = useState(pushSupport);
  const [status, setStatus] = useState(support.supported && support.permission === 'granted' ? 'enabled' : 'idle');
  const [message, setMessage] = useState('');

  // Izin sudah ada (pesanan sebelumnya): daftarkan ulang diam-diam untuk sesi ini.
  useEffect(() => {
    if (status === 'enabled') refreshPushIfGranted().catch(() => setStatus('idle'));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function enable() {
    setStatus('working');
    setMessage('');
    try {
      await enablePush();
      setStatus('enabled');
    } catch (err) {
      setStatus('idle');
      setMessage(err.firstMessage ? err.firstMessage() : err.message);
    }
  }

  if (status === 'enabled') {
    return (
      <p className="rounded-2xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        🔔 Notifikasi aktif — Anda akan diberi tahu saat pesanan siap diambil, walau halaman ini ditutup.
      </p>
    );
  }

  return (
    <section className="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200">
      <p className="font-semibold text-stone-900">Beri tahu saya saat pesanan siap</p>
      {support.supported ? (
        <>
          <p className="mt-1 text-sm text-stone-600">Tidak perlu menunggu di depan tenant; kami kirim notifikasi ke HP ini.</p>
          <button
            type="button"
            onClick={enable}
            disabled={status === 'working'}
            className="mt-3 min-h-12 w-full rounded-2xl bg-stone-900 font-bold text-white active:bg-stone-800 disabled:opacity-60"
          >
            {status === 'working' ? 'Mengaktifkan…' : 'Aktifkan notifikasi'}
          </button>
        </>
      ) : (
        <p className="mt-1 text-sm text-stone-600">
          {REASONS[support.reason]} Selama halaman ini terbuka, status tetap diperbarui otomatis.
        </p>
      )}
      {message && (
        <p role="alert" className="mt-3 text-sm text-red-700">
          {message}
        </p>
      )}
    </section>
  );
}
