/**
 * Akses localStorage yang aman (mode privat di beberapa browser melempar error).
 */
export function readJson(key, fallback) {
  try {
    const raw = localStorage.getItem(key);
    return raw ? JSON.parse(raw) : fallback;
  } catch {
    return fallback;
  }
}

export function writeJson(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch {
    // abaikan: data hanya tersimpan selama halaman terbuka
  }
}
