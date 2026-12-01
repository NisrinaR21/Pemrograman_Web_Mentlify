import { api } from './client.js';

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

export function reportNoShow(id, description) {
  return api(`/api/bookings/${id}/report-no-show`, { method: 'POST', body: { description } });
}

export function reviewBooking(id, rating, comment) {
  return api(`/api/bookings/${id}/review`, { method: 'POST', body: { rating, comment } });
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

export function mapApiBookingToSession(b) {
  const startAt = new Date(b.start_at).getTime();
  const endAt = new Date(b.end_at).getTime();
  const durationMin = Math.max(30, Math.round((endAt - startAt) / 60000)) || 60;
  const escrowMain = Number(b.escrow?.main ?? 0);
  const escrowPromo = Number(b.escrow?.promo ?? 0);
  const normalizedStatus =
    b.status === 'dibatalkan_mentee' || b.status === 'dibatalkan_mentor'
      ? 'dibatalkan'
      : b.status;

  return {
    id: b.id,
    isBackend: true,
    rawStatus: b.status,
    status: normalizedStatus,
    startAt,
    endAt,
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
    cancelledBy: b.status === 'dibatalkan_mentor' ? 'mentor' : 'mentee',
    cancelNote: b.status_note || '',
    rejectReason: b.status_note || '',
    refund: b.refund ? Number(b.refund.main || 0) + Number(b.refund.promo || 0) : 0,
    online: true,
  };
}
