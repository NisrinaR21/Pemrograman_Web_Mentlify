import { api, tokenStore, ApiError } from './client.js';

const BASE_URL = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '');

export function getMyVerification() {
  return api('/api/mentor/verification');
}

export function submitMentorVerification({ mentorType, documentType, documentFile }) {
  const fd = new FormData();
  fd.append('mentor_type', mentorType);
  fd.append('document_type', documentType);
  fd.append('document', documentFile);
  return api('/api/mentor/verification', { method: 'POST', body: fd });
}

export function listAdminVerifications(status = 'semua') {
  return api('/api/admin/verifications', { query: { status } });
}

export async function fetchAdminDocumentBlob(id) {
  const token = tokenStore.get();
  const res = await fetch(`${BASE_URL}/api/admin/verifications/${id}/document`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) {
    throw new ApiError(res.status, { message: 'Gagal memuat dokumen dari server.' });
  }
  const contentType = res.headers.get('Content-Type') || '';
  const blob = await res.blob();
  return { blob, contentType };
}

export function approveVerification(id) {
  return api(`/api/admin/verifications/${id}/approve`, { method: 'POST' });
}

export function rejectVerification(id, reviewNote) {
  return api(`/api/admin/verifications/${id}/reject`, {
    method: 'POST',
    body: { review_note: reviewNote },
  });
}

export function reopenVerification(mentorId, reason) {
  return api(`/api/admin/mentors/${mentorId}/reopen-verification`, {
    method: 'POST',
    body: { reason },
  });
}
