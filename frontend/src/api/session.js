import { useSyncExternalStore } from 'react';
import { api, tokenStore, ApiError } from './client.js';
import { getDb, mentorTerverifikasi } from '../store/db.js';

/* ------------------------------------------------------------------ */
/* Sesi login di sisi browser                                          */
/* Disimpan di localStorage (mentlify_session) supaya halaman tahu     */
/* siapa yang sedang masuk: 'mentee' | 'mentor' | 'admin'.              */
/* ------------------------------------------------------------------ */
const SESSION_KEY = 'mentlify_session';
const SESSION_EVENT = 'mentlify:session';

// Akun demo untuk mencoba aplikasi tanpa backend (dipakai hanya bila server tidak bisa dihubungi).
// Email & kata sandinya sama dengan DemoSeeder di backend, jadi bisa dipakai di kedua mode.
export const DEMO_ACCOUNTS = [
  { email: 'tes@umrah.ac.id', password: 'Passw0rdA', role: 'mentee', name: 'Nadine Amalia' },
  { email: 'demo.david@umrah.ac.id', password: 'Passw0rdA', role: 'mentor', name: 'Nadine Amalia' },
  // Peran admin (sama dengan AdminSeeder di backend)
  { email: 'verifikator@umrah.ac.id', password: 'AdminPassw0rd', role: 'admin_verifikator', name: 'Theo Rodriguez' },
  { email: 'sengketa@umrah.ac.id', password: 'AdminPassw0rd', role: 'admin_sengketa', name: 'Admin Sengketa' },
  { email: 'keuangan@umrah.ac.id', password: 'AdminPassw0rd', role: 'admin_keuangan', name: 'Budi Santoso' },
  { email: 'superadmin@umrah.ac.id', password: 'AdminPassw0rd', role: 'super_admin', name: 'Super Admin' },
];

// Area admin yang boleh dibuka tiap peran (mengikuti middleware EnsureRole di backend).
export const ADMIN_ACCESS = {
  admin_verifikator: ['verifikasi'],
  admin_sengketa: ['keuangan'],
  admin_keuangan: ['keuangan'],
  super_admin: ['verifikasi', 'keuangan'],
};
export const ADMIN_LABEL = {
  admin_verifikator: 'Admin Verifikator',
  admin_sengketa: 'Admin Sengketa',
  admin_keuangan: 'Admin Keuangan',
  super_admin: 'Super Admin',
};
export function adminHome(adminRole) {
  return (ADMIN_ACCESS[adminRole] || [])[0] === 'keuangan' ? '/admin/keuangan' : '/admin/verifikasi-mentor';
}
export function adminCan(session, area) {
  return session?.role === 'admin' && (ADMIN_ACCESS[session.adminRole] || []).includes(area);
}

function readRaw() {
  try { return localStorage.getItem(SESSION_KEY); } catch { return null; }
}

function parseSession(raw) {
  if (!raw) return null;
  try { return JSON.parse(raw); } catch { return null; }
}

export function getSession() {
  return parseSession(readRaw());
}

export function saveSession(session) {
  try { localStorage.setItem(SESSION_KEY, JSON.stringify(session)); } catch { /* abaikan */ }
  window.dispatchEvent(new Event(SESSION_EVENT));
}

export function clearSession() {
  try { localStorage.removeItem(SESSION_KEY); } catch { /* abaikan */ }
  window.dispatchEvent(new Event(SESSION_EVENT));
}

export function setSessionRole(role) {
  const cur = getSession();
  if (cur && (role === 'mentee' || role === 'mentor')) saveSession({ ...cur, role });
}

function subscribeSession(cb) {
  window.addEventListener(SESSION_EVENT, cb);
  window.addEventListener('storage', cb);
  return () => {
    window.removeEventListener(SESSION_EVENT, cb);
    window.removeEventListener('storage', cb);
  };
}

export function useSession() {
  const raw = useSyncExternalStore(subscribeSession, readRaw, () => null);
  return parseSession(raw);
}

// Bentuk respons /api/login dan /api/me belum saya lihat langsung, jadi pembacaan
// token dan user dibuat toleran. Kalau nama field-nya beda, cukup ubah di sini.
function pickToken(res) {
  return res?.token ?? res?.access_token ?? res?.plain_text_token ?? res?.data?.token ?? null;
}

function pickUser(res) {
  return res?.user ?? res?.data?.user ?? res?.data ?? res ?? null;
}

export async function fetchMe() {
  return pickUser(await api('/api/me'));
}

export async function refreshSessionProfile() {
  if (!tokenStore.get()) return getSession();
  const res = await api('/api/me');
  const user = res?.user;
  const profile = res?.profile;
  const cur = getSession();
  if (!user || !cur) return cur;
  const role = user.role === 'mentor' || user.role === 'mentee' ? user.role : cur.role;
  const verificationStatus = profile?.verification_status ?? cur.verificationStatus ?? null;
  const mentorOk = role === 'mentor' ? verificationStatus === 'disetujui' : cur.mentorOk;
  const next = {
    ...cur,
    id: user.id ?? cur.id,
    role,
    name: user.name ?? cur.name,
    email: user.email ?? cur.email,
    prodi: user.prodi ?? null,
    avatar_id: user.avatar_id ?? null,
    verificationStatus,
    mentorOk,
  };
  saveSession(next);
  return next;
}

export async function login(email, password, expectedRole) {
  let user;
  let profile = null;
  let demo = false;
  try {
    const res = await api('/api/login', { method: 'POST', body: { email, password }, auth: false });
    const token = pickToken(res);
    if (!token) throw new Error('Respons login tidak memuat token. Cek bentuk respons /api/login.');
    tokenStore.set(token);
    const me = await api('/api/me');
    user = me?.user ?? res?.user ?? res?.data?.user;
    profile = me?.profile ?? null;
  } catch (err) {
    // Server tidak bisa dihubungi: pakai akun demo bawaan agar aplikasi tetap bisa dicoba.
    const serverDown = err instanceof ApiError && err.status === 0;
    if (!serverDown) throw err;
    const akun = [...DEMO_ACCOUNTS, ...bacaAkunLokal()].find(
      (a) => a.email.toLowerCase() === String(email).toLowerCase() && a.password === password
    );
    if (!akun) {
      throw new Error(
        'Backend tidak terhubung, jadi hanya akun demo atau akun yang kamu daftarkan di mode lokal yang bisa masuk.'
      );
    }
    tokenStore.clear();
    user = { name: akun.name, email: akun.email, role: akun.role };
    demo = true;
  }

  let role = user?.role === 'mentor' || user?.role === 'mentee' ? user.role : 'admin';
  const emailAkun = user?.email ?? email;
  const verificationStatus = profile?.verification_status ?? (demo && role === 'mentor' ? 'disetujui' : null);
  let mentorOk = role === 'mentor' && (demo || verificationStatus === 'disetujui');
  if (demo && role === 'mentee' && mentorTerverifikasi(getDb(), emailAkun)) {
    mentorOk = true;
    if (expectedRole === 'mentor') role = 'mentor';
  }
  if (expectedRole === 'user' && role === 'admin') {
    tokenStore.clear();
    throw new Error('Akun admin tidak dapat masuk di portal pengguna.');
  }
  if (expectedRole && expectedRole !== 'user' && role !== expectedRole) {
    tokenStore.clear();
    if (expectedRole === 'mentor' && role === 'mentee') {
      throw new Error(
        'Akun ini belum terverifikasi sebagai Mentor. Masuk sebagai Mentee, lalu ajukan verifikasi di menu Profil.'
      );
    }
    const label = { mentee: 'Mentee', mentor: 'Mentor', admin: 'Admin' };
    throw new Error(
      expectedRole === 'admin'
        ? 'Akun ini bukan akun admin. Gunakan halaman Masuk Mentee/Mentor.'
        : `Akun ini terdaftar sebagai ${label[role]}.`
    );
  }
  saveSession({
    id: user?.id ?? null,
    role,
    adminRole: role === 'admin' ? user?.role : undefined,
    mentorOk,
    verificationStatus,
    name: user?.name ?? user?.full_name ?? '',
    email: emailAkun,
    prodi: user?.prodi ?? null,
    avatar_id: user?.avatar_id ?? null,
    demo,
  });
  return { ...user, verification_status: verificationStatus };
}

export async function logout() {
  try {
    await api('/api/logout', { method: 'POST' });
  } catch {
    /* tetap bersihkan token lokal walau server tidak menjawab */
  }
  tokenStore.clear();
  clearSession();
}

export async function forgotPassword(email) {
  try {
    return await api('/api/password/forgot', { method: 'POST', body: { email }, auth: false });
  } catch (err) {
    if (!backendTakTersedia(err)) throw err;
    return { offline: true, message: 'Backend tidak terhubung, tautan reset tidak dikirim.' };
  }
}

export function resetPassword(payload) {
  return api('/api/password/reset', { method: 'POST', body: payload, auth: false });
}

export function roleHome(user) {
  const role = user?.role;
  if (role === 'mentor') {
    if (user?.verification_status && user.verification_status !== 'disetujui') {
      return '/mentor/verifikasi';
    }
    return '/mentor/dasbor';
  }
  if (role === 'mentee') return '/mentee/dasbor';
  return adminHome(role);
}
/* ------------------------------------------------------------------ */
/* Akun lokal: dipakai bila backend tidak bisa dihubungi atau rutenya   */
/* tidak ditemukan, supaya pendaftaran dan login tetap bisa dicoba.     */
/* Disimpan di localStorage (mentlify_local_accounts). Kata sandi       */
/* HANYA untuk demo, jangan dipakai untuk data sungguhan.              */
/* ------------------------------------------------------------------ */
const ACCOUNTS_KEY = 'mentlify_local_accounts';

function bacaAkunLokal() {
  try {
    const list = JSON.parse(localStorage.getItem(ACCOUNTS_KEY));
    return Array.isArray(list) ? list : [];
  } catch { return []; }
}

function backendTakTersedia(err) {
  return err instanceof ApiError && err.status === 0;
}

export async function register(payload) {
  try {
    return await api('/api/register', { method: 'POST', body: payload, auth: false });
  } catch (err) {
    if (!backendTakTersedia(err)) throw err;
    const email = String(payload.email).trim().toLowerCase();
    const sudahAda =
      DEMO_ACCOUNTS.some((a) => a.email.toLowerCase() === email) ||
      bacaAkunLokal().some((a) => a.email === email);
    if (sudahAda) {
      throw new ApiError(422, { errors: { email: ['Email ini sudah terdaftar. Silakan masuk.'] } });
    }
    // Akun baru selalu mulai sebagai Mentee; peran Mentor baru aktif setelah diverifikasi admin.
    const baru = { name: String(payload.name).trim(), email, password: payload.password, role: 'mentee' };
    try { localStorage.setItem(ACCOUNTS_KEY, JSON.stringify([...bacaAkunLokal(), baru])); } catch { /* abaikan */ }
    return { offline: true, message: 'Akun dibuat di mode lokal (backend tidak terhubung).' };
  }
}

export async function resendVerification(email) {
  try {
    return await api('/api/email/resend', { method: 'POST', body: { email }, auth: false });
  } catch (err) {
    if (!backendTakTersedia(err)) throw err;
    return { offline: true };
  }
}
/* ------------------------------------------------------------------ */
/* Pendaftaran Mentor yang menunggu verifikasi mentor                   */
/* Urutan untuk Mentor: Data Diri -> Unggah Dokumen -> Review Admin ->  */
/* BARU akun dibuat dan email verifikasi dikirim. Data pendaftaran      */
/* ditahan di browser (mentlify_pending_mentor) sampai disetujui.       */
/* ------------------------------------------------------------------ */
const PENDING_KEY = 'mentlify_pending_mentor';

function bacaPending() {
  try {
    const list = JSON.parse(localStorage.getItem(PENDING_KEY));
    return Array.isArray(list) ? list : [];
  } catch { return []; }
}

export function simpanPendaftaranMentor(rec) {
  const email = String(rec.email).trim().toLowerCase();
  const sisa = bacaPending().filter((x) => x.email !== email);
  try { localStorage.setItem(PENDING_KEY, JSON.stringify([...sisa, { ...rec, email }])); } catch { /* abaikan */ }
}

export function ambilPendaftaranMentor(email) {
  const e = String(email || '').trim().toLowerCase();
  return bacaPending().find((x) => x.email === e) || null;
}

export function hapusPendaftaranMentor(email) {
  const e = String(email || '').trim().toLowerCase();
  try { localStorage.setItem(PENDING_KEY, JSON.stringify(bacaPending().filter((x) => x.email !== e))); } catch { /* abaikan */ }
}
