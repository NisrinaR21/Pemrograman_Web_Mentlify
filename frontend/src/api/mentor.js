import { api, tokenStore } from './client.js';

export async function syncMentorBio(bio) {
  if (!tokenStore.get()) return 'lokal';
  try {
    await api('/api/mentor/profile', { method: 'PUT', body: { bio: bio.slice(0, 500) } });
    return 'server';
  } catch {
    return 'gagal';
  }
}
