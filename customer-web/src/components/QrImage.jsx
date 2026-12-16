import QRCode from 'qrcode';
import { useEffect, useState } from 'react';

/**
 * Menggambar QRIS dari `qr_string` di browser. Bila gagal, memakai gambar QR dari
 * penyedia (`qr_image_url`, mis. Midtrans) sebagai cadangan.
 */
export default function QrImage({ value, fallbackUrl, dimmed = false, size = 260 }) {
  const [src, setSrc] = useState(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let cancelled = false;
    setSrc(null);
    setFailed(false);
    if (!value) {
      setFailed(true);
      return undefined;
    }
    QRCode.toDataURL(value, { errorCorrectionLevel: 'M', margin: 2, width: size * 2 })
      .then((url) => !cancelled && setSrc(url))
      .catch(() => !cancelled && setFailed(true));
    return () => {
      cancelled = true;
    };
  }, [value, size]);

  const image = src ?? (failed ? fallbackUrl : null);

  return (
    <div className="relative mx-auto rounded-2xl bg-white p-2 ring-1 ring-stone-200" style={{ width: size + 16, height: size + 16 }}>
      {image ? (
        <img
          src={image}
          alt="Kode QRIS pembayaran"
          width={size}
          height={size}
          className={`h-full w-full ${dimmed ? 'opacity-15 blur-[2px]' : ''}`}
          style={{ imageRendering: 'pixelated' }}
        />
      ) : failed ? (
        <div className="flex h-full items-center justify-center text-center text-sm text-stone-500">QR tidak dapat ditampilkan.</div>
      ) : (
        <div className="h-full w-full animate-pulse rounded-xl bg-stone-200" aria-label="Memuat QR" />
      )}
    </div>
  );
}
