import { api, tokenStore, ApiError } from './client.js';

export function searchMentors(query = {}) {
  return api('/api/mentors', { query });
}

export function getMentorDetail(id) {
  return api(`/api/mentors/${id}`);
}

export function listMentorAvailabilities() {
  return api('/api/mentor/availabilities');
}

export function createMentorAvailability(payload) {
  return api('/api/mentor/availabilities', { method: 'POST', body: payload });
}

export function deleteMentorAvailability(id) {
  return api(`/api/mentor/availabilities/${id}`, { method: 'DELETE' });
}

export function listMentorDateBlocks() {
  return api('/api/mentor/date-blocks');
}

export function createMentorDateBlock(payload) {
  return api('/api/mentor/date-blocks', { method: 'POST', body: payload });
}

export function deleteMentorDateBlock(id) {
  return api(`/api/mentor/date-blocks/${id}`, { method: 'DELETE' });
}

export function listMenteeAvailabilities() {
  return api('/api/me/availabilities');
}

export function createMenteeAvailability(payload) {
  return api('/api/me/availabilities', { method: 'POST', body: payload });
}

export function deleteMenteeAvailability(id) {
  return api(`/api/me/availabilities/${id}`, { method: 'DELETE' });
}

export function listBookings(asRole, status) {
  return api('/api/bookings', { query: { as: asRole, status } });
}

export function createBooking(payload) {
  return api('/api/bookings', { method: 'POST', body: payload });
}

export function confirmBooking(id, meetingUrl) {
  return api(`/api/bookings/${id}/confirm`, { method: 'POST', body: { meeting_url: meetingUrl } });
}

export function rejectBooking(id, reason) {
  return api(`/api/bookings/${id}/reject`, { method: 'POST', body: { reason } });
}

export function checkinBooking(id, otp) {
  return api(`/api/bookings/${id}/checkin`, { method: 'POST', body: { otp } });
}

export function cancelBooking(id, reason) {
  return api(`/api/bookings/${id}/cancel`, { method: 'POST', body: { reason } });
}

export function reportNoShow(id, description, attachmentFile = null) {
  if (attachmentFile) {
    const fd = new FormData();
    fd.append('description', description);
    fd.append('attachment', attachmentFile);
    return api(`/api/bookings/${id}/report-no-show`, { method: 'POST', body: fd });
  }
  return api(`/api/bookings/${id}/report-no-show`, { method: 'POST', body: { description } });
}

export function listDisputes() {
  return api('/api/disputes');
}

export function getDispute(id) {
  return api(`/api/disputes/${id}`);
}

export function addDisputeNote(id, body, attachmentFile = null) {
  if (attachmentFile) {
    const fd = new FormData();
    fd.append('body', body);
    fd.append('attachment', attachmentFile);
    return api(`/api/disputes/${id}/notes`, { method: 'POST', body: fd });
  }
  return api(`/api/disputes/${id}/notes`, { method: 'POST', body: { body } });
}

export async function fetchDisputeAttachmentBlob(disputeId, noteId, isAdmin = false) {
  const token = tokenStore.get();
  const baseUrl = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '');
  const prefix = isAdmin ? '/api/admin/disputes' : '/api/disputes';
  const res = await fetch(`${baseUrl}${prefix}/${disputeId}/notes/${noteId}/attachment`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) {
    throw new ApiError(res.status, { message: 'Gagal memuat lampiran.' });
  }
  const contentType = res.headers.get('Content-Type') || '';
  const blob = await res.blob();
  return { blob, contentType };
}

export function listAdminDisputes(query = {}) {
  return api('/api/admin/disputes', { query });
}

export function getAdminDispute(id) {
  return api(`/api/admin/disputes/${id}`);
}

export function reviewAdminDispute(id) {
  return api(`/api/admin/disputes/${id}/review`, { method: 'POST' });
}

export function addAdminDisputeNote(id, body) {
  return api(`/api/admin/disputes/${id}/notes`, { method: 'POST', body: { body } });
}

export function decideAdminDispute(id, payload) {
  return api(`/api/admin/disputes/${id}/decision`, { method: 'POST', body: payload });
}

export function reportMentorReview(id, reason) {
  return api(`/api/mentor/reviews/${id}/report`, { method: 'POST', body: { reason } });
}

export function listAdminReviews(query = {}) {
  return api('/api/admin/reviews', { query });
}

export function hideAdminReview(id, note) {
  return api(`/api/admin/reviews/${id}/hide`, { method: 'POST', body: { note } });
}

export function restoreAdminReview(id, note = null) {
  return api(`/api/admin/reviews/${id}/restore`, { method: 'POST', body: note ? { note } : {} });
}

export function listAdminAccountReviews(status = 'terbuka') {
  return api('/api/admin/account-reviews', { query: { status } });
}

export function decideAdminAccountReview(id, decision, note) {
  return api(`/api/admin/account-reviews/${id}/decide`, { method: 'POST', body: { decision, note } });
}

export async function fetchAccountReviewDocumentBlob(id) {
  const token = tokenStore.get();
  const baseUrl = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '');
  const res = await fetch(`${baseUrl}/api/admin/account-reviews/${id}/verification-document`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) {
    throw new ApiError(res.status, { message: 'Gagal memuat dokumen verifikasi.' });
  }
  const contentType = res.headers.get('Content-Type') || '';
  const blob = await res.blob();
  return { blob, contentType };
}

export function reviewBooking(id, rating, comment) {
  return api(`/api/bookings/${id}/review`, { method: 'POST', body: { rating, comment } });
}

export function listMyMenteeReviews() {
  return api('/api/mentee/reviews');
}

export function listMyMentorReviews() {
  return api('/api/mentor/reviews');
}

export function listNotifications() {
  return api('/api/notifications');
}

export function readAllNotifications() {
  return api('/api/notifications/read-all', { method: 'POST' });
}

export function readNotification(id) {
  return api(`/api/notifications/${id}/read`, { method: 'POST' });
}

export function listChatConversations() {
  return api('/api/chat/conversations');
}

export function listBookingMessages(bookingId) {
  return api(`/api/bookings/${bookingId}/messages`);
}

export function sendBookingMessage(bookingId, { body = '', file = null } = {}) {
  if (file) {
    const fd = new FormData();
    if (body) fd.append('body', body);
    fd.append('attachment', file);
    return api(`/api/bookings/${bookingId}/messages`, { method: 'POST', body: fd });
  }
  return api(`/api/bookings/${bookingId}/messages`, { method: 'POST', body: { body } });
}

export async function fetchMessageAttachmentBlob(bookingId, messageId, asAdmin = false) {
  const token = tokenStore.get();
  const baseUrl = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '');
  const endpoint = asAdmin
    ? `${baseUrl}/api/admin/bookings/${bookingId}/messages/${messageId}/attachment`
    : `${baseUrl}/api/bookings/${bookingId}/messages/${messageId}/attachment`;
  const res = await fetch(endpoint, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) {
    throw new ApiError(res.status, { message: 'Gagal membuka lampiran obrolan.' });
  }
  const contentType = res.headers.get('Content-Type') || '';
  const blob = await res.blob();
  return { blob, contentType };
}

export function fetchAdminBookingMessages(bookingId) {
  return api(`/api/admin/bookings/${bookingId}/messages`);
}

export function askHelpAssistant(question) {
  return api('/api/assistant/ask', { method: 'POST', body: { question } });
}

export function listMySupportTickets() {
  return api('/api/support-tickets');
}

export function createSupportTicket(subject, transcript) {
  return api('/api/support-tickets', { method: 'POST', body: { subject, transcript } });
}

export function listAdminSupportTickets(status = 'terbuka') {
  return api('/api/admin/support-tickets', { query: { status } });
}

export function replyAdminSupportTicket(id, reply, status = 'selesai') {
  return api(`/api/admin/support-tickets/${id}/reply`, { method: 'POST', body: { reply, status } });
}

export function mapApiBookingToSession(b) {
  const startAt = new Date(b.start_at).getTime();
  const endAt = new Date(b.end_at).getTime();
  const durationMin = Math.max(30, Math.round((endAt - startAt) / 60000)) || 60;
  const escrowMain = Number(b.escrow?.main ?? 0);
  const escrowPromo = Number(b.escrow?.promo ?? 0);
  const normalizedStatus =
    b.status === 'dibatalkan_mentee' || b.status === 'dibatalkan_mentor' || b.status === 'dibatalkan_sistem'
      ? 'dibatalkan'
      : b.status;

  return {
    id: b.id,
    isBackend: true,
    rawStatus: b.status,
    status: normalizedStatus,
    startAt,
    endAt,
    completedAt: b.completed_at ? new Date(b.completed_at).getTime() : null,
    hasReview: Boolean(b.has_review),
    durationMin,
    respondBy: b.respond_by ? new Date(b.respond_by).getTime() : startAt - 3600 * 1000,
    mentorId: b.mentor?.id ?? null,
    mentorNama: b.mentor?.name || 'Mentor',
    mentorProdi: 'Mentor Mentlify',
    menteeId: b.mentee?.id ?? null,
    menteeNama: b.mentee?.name || 'Mentee',
    menteeProdi: 'Mentee Mentlify',
    topik: b.topic?.name || 'Bimbingan Umum',
    escrow: Number(b.price ?? escrowMain + escrowPromo),
    meetLink: b.meeting_url || '',
    otp: b.otp || null,
    canCheckin: Boolean(b.can_checkin),
    canCancel: Boolean(b.can_cancel),
    canReportNoShow: Boolean(b.can_report_no_show),
    noShowReported: b.status === 'sengketa' || b.status === 'refund_sengketa',
    disputeId: b.dispute_id ?? null,
    cancelledBy: b.status === 'dibatalkan_mentor' ? 'mentor' : b.status === 'dibatalkan_sistem' ? 'sistem' : 'mentee',
    cancelNote: b.status_note || '',
    rejectReason: b.status_note || '',
    refund: b.refund ? Number(b.refund.main || 0) + Number(b.refund.promo || 0) : 0,
    online: true,
  };
}
