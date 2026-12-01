// Klien API Mentlify: satu pintu untuk semua pemanggilan ke backend Laravel.
// Dalam pengembangan, permintaan /api diteruskan oleh proxy Vite (lihat vite.config.js),
// jadi tidak perlu mengatur CORS. Untuk produksi, isi VITE_API_URL di file .env.

const BASE_URL = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '');
const TOKEN_KEY = 'mentlify_token';

export const tokenStore = {
  get() {
    try { return localStorage.getItem(TOKEN_KEY); } catch { return null; }
  },
  set(token) {
    try { localStorage.setItem(TOKEN_KEY, token); } catch { /* penyimpanan tidak tersedia */ }
  },
  clear() {
    try { localStorage.removeItem(TOKEN_KEY); } catch { /* abaikan */ }
  },
};

export class ApiError extends Error {
  constructor(status, body) {
    super(ApiError.pickMessage(status, body));
    this.name = 'ApiError';
    this.status = status;
    this.body = body;
    this.code = body && body.code ? body.code : null;
    this.fieldErrors = body && body.errors ? body.errors : null;
  }

  static pickMessage(status, body) {
    if (body && body.errors) {
      const first = Object.values(body.errors).flat()[0];
      if (first) return String(first);
    }
    if (body && body.message) return String(body.message);
    if (status === 0) return 'Tidak bisa terhubung ke server. Pastikan backend berjalan.';
    if (status === 401) return 'Sesi berakhir. Silakan masuk lagi.';
    if (status === 403) return 'Kamu tidak punya akses untuk aksi ini.';
    if (status === 429) return 'Terlalu banyak permintaan. Coba lagi sebentar.';
    return `Terjadi kesalahan (kode ${status}).`;
  }
}

function buildUrl(path, query) {
  const url = `${BASE_URL}${path}`;
  if (!query) return url;
  const params = new URLSearchParams();
  Object.entries(query).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '') params.append(k, v);
  });
  const qs = params.toString();
  return qs ? `${url}?${qs}` : url;
}

export async function api(path, { method = 'GET', body, query, auth = true } = {}) {
  const headers = { Accept: 'application/json' };
  const token = tokenStore.get();
  if (auth && token) headers.Authorization = `Bearer ${token}`;

  let payload;
  if (body instanceof FormData) {
    payload = body; // browser mengisi Content-Type + boundary sendiri
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }

  let res;
  try {
    res = await fetch(buildUrl(path, query), { method, headers, body: payload });
  } catch {
    throw new ApiError(0, null);
  }

  let data = null;
  const text = await res.text();
  if (text) {
    try { data = JSON.parse(text); } catch { data = { message: text.slice(0, 200) }; }
  }

  if (!res.ok) {
    if (res.status === 401 && auth && token) {
      tokenStore.clear();
      window.dispatchEvent(new CustomEvent('mentlify:unauthorized'));
    }
    throw new ApiError(res.status, data);
  }
  return data;
}
