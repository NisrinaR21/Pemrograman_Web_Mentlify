import React, { useEffect } from 'react';
import { Routes, Route, useLocation, useNavigate, Navigate } from 'react-router-dom';
import Navbar from './components/layouts/Navbar.jsx';
import AuthForm from './components/page01-login/AuthForm.jsx';
import DashboardPage from './pages/DashboardPage.jsx';
import ProfilePage from './pages/ProfilePage.jsx';
import AdminLoginPage from './components/page08-ADMver/AdminLoginPage.jsx';
import AdminVerificationPage from './components/page08-ADMver/adminverificationpage.jsx';
import AdminFinancePage from './pages/AdminFinancePage.jsx';
import CariMentorPage from './components/page03-CariMentor/CariMentorPage.jsx';
import JadwalSesiPage from './pages/JadwalSesiPage.jsx';
import RatingPage from './pages/RatingPage.jsx';
import DompetPage from './pages/DompetPage.jsx'; // 1. Tambahkan import DompetPage
import BankSoalPage from './pages/BankSoalPage.jsx';
import { roleHome, logout as apiLogout, useSession, clearSession, setSessionRole, refreshSessionProfile, adminCan, adminHome } from './api/session.js';
import { useDb, mentorTerverifikasi } from './store/db.js';
import VerifikasiMentorPage from './pages/VerifikasiMentorPage.jsx';

function App() {
  const location = useLocation();
  const navigate = useNavigate();
  const session = useSession();
  const database = useDb();
  const { pathname } = location;
  // Mentor hanya boleh diakses akun yang sudah lolos verifikasi.
  const bolehMentor = !!session && (
    session.mentorOk ||
    session.verificationStatus === 'disetujui' ||
    (session.demo && mentorTerverifikasi(database, session.email))
  );

  const isAuthPage =
    pathname === '/login' ||
    pathname === '/auth' ||
    pathname === '/onboarding' ||
    pathname === '/admin/login';

  // Peran aktif selalu mengikuti sesi login: 'mentee' | 'mentor' | 'admin'.
  const userRole = session?.role ?? 'mentee';

  // Token ditolak server (kedaluwarsa): sesi dibersihkan dan pengguna kembali ke halaman login.
  useEffect(() => {
    const onUnauthorized = () => {
      const wasAdmin = window.location.pathname.startsWith('/admin');
      clearSession();
      navigate(wasAdmin ? '/admin/login' : '/login', { replace: true });
    };
    window.addEventListener('mentlify:unauthorized', onUnauthorized);
    return () => window.removeEventListener('mentlify:unauthorized', onUnauthorized);
  }, [navigate]);

  const handleLogout = async () => {
    const wasAdmin = session?.role === 'admin' || pathname.startsWith('/admin');
    await apiLogout();
    navigate(wasAdmin ? '/admin/login' : '/login');
  };

  const handleLoginSuccess = (user) => {
    navigate(user ? roleHome(user) : '/');
  };

  const handleRoleChangeFromProfile = (newRole) => {
    if (newRole === 'mentor' && !bolehMentor) {
      // Belum terverifikasi: arahkan ke formulir pengajuan (CV, KTM/ijazah, dll.).
      navigate('/mentee/verifikasi-mentor');
      return;
    }
    setSessionRole(newRole);
    navigate(`/${newRole}/profil`);
  };

  /* ---------- Penjaga akses ----------
     Pertama kali membuka web (belum login) => selalu ke halaman login.
     Admin hanya boleh di /admin/*, Mentee/Mentor tidak boleh masuk area admin. */
  const homeOf = (role) => {
    if (role === 'admin') return adminHome(session?.adminRole);
    if (role === 'mentor' && !bolehMentor) return '/mentor/verifikasi';
    return `/${role}/dasbor`;
  };
  let redirectTo = null;
  if (!session) {
    if (!isAuthPage) redirectTo = pathname.startsWith('/admin') && pathname !== '/admin' ? '/admin/login' : '/login';
  } else if (session.role === 'admin') {
    if (!pathname.startsWith('/admin')) redirectTo = homeOf('admin');
    else if (pathname === '/admin/verifikasi-mentor' && !adminCan(session, 'verifikasi')) redirectTo = homeOf('admin');
    else if (/^\/admin\/(finance|keuangan|keuangan-dispute)$/.test(pathname) && !adminCan(session, 'keuangan')) redirectTo = homeOf('admin');
  } else {
    if (pathname.startsWith('/admin') && pathname !== '/admin/login') redirectTo = homeOf(session.role);
    else if (pathname === '/login' || pathname === '/auth') redirectTo = homeOf(session.role);
    else if (session.role === 'mentor' && !bolehMentor && pathname !== '/mentor/verifikasi') redirectTo = '/mentor/verifikasi';
    else if (session.role === 'mentor' && bolehMentor && pathname === '/mentor/verifikasi') redirectTo = '/mentor/dasbor';
    else if (pathname.startsWith('/mentor/') && session.role !== 'mentor') redirectTo = pathname === '/mentor/profil' ? '/mentee/profil' : homeOf(session.role);
    else if (session.role === 'mentor' && pathname === '/mentee/verifikasi-mentor') redirectTo = homeOf('mentor');
    else if (pathname.startsWith('/mentee/') && session.role !== 'mentee') redirectTo = pathname === '/mentee/profil' ? '/mentor/profil' : homeOf(session.role);
    else if (pathname === '/bank-soal' && session.role !== 'mentor') redirectTo = homeOf(session.role);
    else if (pathname === '/') redirectTo = homeOf(session.role);
  }
  if (redirectTo && redirectTo !== pathname) {
    return <Navigate to={redirectTo} replace />;
  }

  return (
    <div className="min-h-screen bg-lightBg font-sans">
      <Navbar userRole={userRole} onLogout={handleLogout} />

      <div key={location.pathname} className="page-enter">
      <Routes>
        {/* =========================================
            1. RUTE AUTENTIKASI (User & Admin)
           ========================================= */}
        <Route path="/login" element={<AuthForm onSuccessLogin={handleLoginSuccess} />} />
        <Route path="/auth" element={<AuthForm onSuccessLogin={handleLoginSuccess} />} />
        <Route
          path="/onboarding"
          element={<AuthForm onSuccessLogin={handleLoginSuccess} initialMode="onboarding" />}
        />
        <Route path="/admin/login" element={<AdminLoginPage />} />
        <Route path="/admin" element={<Navigate to="/admin/login" replace />} />

        {/* =========================================
            2. RUTE DASBOR (DashboardPage)
           ========================================= */}
        <Route path="/" element={<Navigate to={homeOf(userRole)} replace />} />
        <Route path="/mentee/dasbor" element={<DashboardPage userRole="mentee" />} />
        <Route path="/mentee/verifikasi-mentor" element={<VerifikasiMentorPage onSwitchToMentor={() => handleRoleChangeFromProfile('mentor')} />} />
        <Route
          path="/mentor/verifikasi"
          element={
            <VerifikasiMentorPage
              onSwitchToMentor={async () => {
                await refreshSessionProfile();
                navigate('/mentor/dasbor');
              }}
            />
          }
        />
        <Route path="/mentor/dasbor" element={<DashboardPage userRole="mentor" />} />

        {/* =========================================
            3. RUTE ADMIN (Verifikasi & Keuangan)
           ========================================= */}
        <Route path="/admin/verifikasi-mentor" element={<AdminVerificationPage />} />
        <Route path="/admin/finance" element={<AdminFinancePage />} />
        <Route path="/admin/keuangan-dispute" element={<AdminFinancePage />} />
        <Route path="/admin/keuangan" element={<AdminFinancePage />} />

        {/* =========================================
            4. RUTE MENTEE: CARI MENTOR
           ========================================= */}
        <Route path="/cari-mentor" element={<CariMentorPage />} />
        <Route path="/mentee/cari-mentor" element={<CariMentorPage />} />

        {/* =========================================
            5. RUTE JADWAL SESI & BANK SOAL MENTOR
           ========================================= */}
        <Route path="/jadwal-sesi" element={<JadwalSesiPage userRole={userRole} />} />
        <Route path="/mentee/jadwal-sesi" element={<JadwalSesiPage userRole="mentee" />} />
        <Route path="/mentor/jadwal-sesi" element={<JadwalSesiPage userRole="mentor" />} />
        <Route path="/mentor/bank-soal" element={<BankSoalPage />} />
        <Route path="/bank-soal" element={<BankSoalPage />} />

        {/* =========================================
            6. RUTE RATING
           ========================================= */}
        <Route path="/rating" element={<RatingPage userRole={userRole} />} />
        <Route path="/mentee/rating" element={<RatingPage userRole="mentee" />} />
        <Route path="/mentor/rating" element={<RatingPage userRole="mentor" />} />

        {/* =========================================
            7. RUTE PROFIL & PENGATURAN (ProfilePage)
           ========================================= */}
        <Route
          path="/profil"
          element={
            <ProfilePage
              userRole={userRole === 'admin' ? 'mentee' : userRole}
              setUserRole={handleRoleChangeFromProfile}
              onKeluar={handleLogout}
            />
          }
        />
        <Route
          path="/mentee/profil"
          element={
            <ProfilePage
              userRole="mentee"
              setUserRole={handleRoleChangeFromProfile}
              onKeluar={handleLogout}
            />
          }
        />
        <Route
          path="/mentor/profil"
          element={
            <ProfilePage
              userRole="mentor"
              setUserRole={handleRoleChangeFromProfile}
              onKeluar={handleLogout}
            />
          }
        />

        {/* =========================================
            8. RUTE DOMPET KOIN & TOP UP (Mentee & Mentor)
           ========================================= */}
        <Route path="/dompet" element={<DompetPage userRole={userRole} />} />
        <Route path="/mentee/dompet" element={<DompetPage userRole="mentee" />} />
        <Route path="/mentor/dompet" element={<DompetPage userRole="mentor" />} />
        <Route path="/top-up" element={<DompetPage userRole={userRole} />} />
        <Route path="/topup" element={<DompetPage userRole={userRole} />} />
        <Route path="/mentee/top-up" element={<DompetPage userRole="mentee" />} />
        <Route path="/mentor/top-up" element={<DompetPage userRole="mentor" />} />
        <Route path="/payout" element={<DompetPage userRole="mentor" />} />
        <Route path="/mentor/payout" element={<DompetPage userRole="mentor" />} />

        {/* =========================================
            9. FALLBACK REDIRECT
           ========================================= */}
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
      </div>
    </div>
  );
}

export default App;