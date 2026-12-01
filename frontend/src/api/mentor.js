import { api, tokenStore } from './client.js';

// Sinkronisasi profil mentor ke server Laravel (PUT /api/mentor/profile).
// Endpoint ini baru menerima `bio`, `rate_per_session`, dan `mentor_type`, jadi hanya bio yang dikirim.
// Nama, prodi, avatar, dan topik tetap tersimpan di database lokal Mentlify (lihat store/db.js).
// Hasil: 'server' (berhasil), 'lokal' (belum login ke server), atau 'gagal' (server menolak/tidak terjangkau).
export async function syncMentorBio(bio) {
  if (!tokenStore.get()) return 'lokal';
  try {
    await api('/api/mentor/profile', { method: 'PUT', body: { bio: bio.slice(0, 500) } });
    return 'server';
  } catch {
    return 'gagal';
  }
}
