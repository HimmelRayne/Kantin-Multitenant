import { api } from './api';

/**
 * Konfigurasi publik dari backend (alamat WebSocket Reverb, kunci VAPID Web Push,
 * mode pembayaran). Diambil sekali per halaman lalu disimpan di memori.
 */
let pending = null;

export function getPublicConfig() {
  if (!pending) {
    pending = api('/public/config')
      .then((result) => result.data)
      .catch((error) => {
        pending = null; // boleh dicoba lagi nanti
        throw error;
      });
  }
  return pending;
}
