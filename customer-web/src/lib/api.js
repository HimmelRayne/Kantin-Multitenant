import { getCustomerSessionId } from './session';

const API_URL = (import.meta.env.VITE_API_URL || 'http://localhost:8000/api/v1').replace(/\/+$/, '');

export class ApiError extends Error {
  constructor(status, message, errors = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }

  /** Pesan validasi pertama (422) atau pesan umum. */
  firstMessage() {
    const first = Object.values(this.errors)[0];
    return (Array.isArray(first) ? first[0] : first) || this.message;
  }
}

export async function api(path, { method = 'GET', body, signal } = {}) {
  const headers = {
    Accept: 'application/json',
    'X-Customer-Session': getCustomerSessionId(),
  };
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  let response;
  try {
    response = await fetch(`${API_URL}${path}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal,
    });
  } catch (error) {
    if (error.name === 'AbortError') throw error;
    throw new ApiError(0, 'Tidak dapat terhubung. Periksa koneksi internet Anda.');
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const message =
      response.status === 404
        ? 'Data tidak ditemukan.'
        : response.status === 429
          ? 'Terlalu banyak permintaan. Coba lagi sebentar.'
          : data.message || 'Terjadi kesalahan. Coba lagi.';
    throw new ApiError(response.status, message, data.errors || {});
  }
  return data;
}
