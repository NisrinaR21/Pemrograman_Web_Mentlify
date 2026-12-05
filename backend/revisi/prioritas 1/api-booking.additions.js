// ============================================================================
// TAMBAHAN untuk src/api/booking.js  (Task 1.1)
//
// File api/booking.js TIDAK terlampir, jadi helper HTTP-nya tidak saya ketahui.
// Di bawah ini `request(method, path, body)` hanyalah NAMA CONTOH untuk helper
// yang SAMA dengan yang dipakai checkinBooking/reportNoShow Anda saat ini
// (axios instance, apiFetch, dsb.). Sesuaikan 3 baris pemanggilannya saja.
// Kontrak yang dibutuhkan SessionCardList.jsx:
//   - fungsi melempar Error dengan .message dari respons backend jika gagal
//   - fetchSessionOtp mengembalikan STRING OTP (bukan objek)
// ============================================================================

// GANTI fungsi checkinBooking lama (yang menerima otp) dengan ini:
export function checkinBooking(id) {
    return request('POST', `/bookings/${id}/checkin`);
}

// BARU: Mentee menginput OTP dari Mentor.
export function verifyOtp(id, otp) {
    return request('POST', `/bookings/${id}/verify-otp`, { otp });
}

// BARU: Mentor menayangkan OTP (setiap panggilan tercatat AuditLog di backend).
export async function fetchSessionOtp(id) {
    const res = await request('GET', `/bookings/${id}/otp`);
    return res.otp;
}

// ============================================================================
// TAMBAHAN pada fungsi mapper booking API -> objek sesi (yang menghasilkan
// startAt, canCheckin, canReportNoShow, isBackend, dst). `b` = payload booking
// dari API. Timestamp dipetakan ke ms agar konsisten dengan startAt.
// HAPUS baris `otp: b.otp` jika ada: field `otp` sudah tidak dikirim backend.
// ============================================================================
//
//     canCheckin: Boolean(b.can_checkin),
//     checkinMentorAt: b.checkin_mentor_at ? new Date(b.checkin_mentor_at).getTime() : null,
//     checkinMenteeAt: b.checkin_mentee_at ? new Date(b.checkin_mentee_at).getTime() : null,
//     otpAvailable: Boolean(b.otp_available),
//     canVerifyOtp: Boolean(b.can_verify_otp),
//     otpAttemptsLeft: b.otp_attempts_left,
//     otpLocked: Boolean(b.otp_locked),
//
// Jika mapper Anda memetakan status 'sengketa' secara eksplisit, ganti juga
// menjadi 'peninjauan_admin' (backend tidak lagi mengirim 'sengketa').
