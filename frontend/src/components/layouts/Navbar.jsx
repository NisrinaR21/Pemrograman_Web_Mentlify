import { useEffect, useRef, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import {
  ArrowLeft,
  ArrowUpRight,
  Bell,
  CalendarClock,
  Coins,
  LogOut,
  Menu,
  Star,
  Wallet,
  X,
} from 'lucide-react';
import logoWhite from '../../assets/logo-white.png';
import { db, useDb } from '../../store/db.js';
import { useSession } from '../../api/session.js';
import { tokenStore } from '../../api/client.js';
import { listNotifications, readAllNotifications, readNotification } from '../../api/booking.js';
import { getWallet } from '../../api/wallet.js';

// Warna canvas yang sama dengan `lightBg` di tailwind.config.js
const LIGHT_BG = '#F2F2ED';

const ROLES = [
  { key: 'mentee', label: 'Mentee' },
  { key: 'mentor', label: 'Mentor' },
  { key: 'admin', label: 'Admin' },
];

const NAV_ITEMS = {
  mentee: [
    { label: 'Dasbor', to: '/mentee/dasbor' },
    { label: 'Cari Mentor', to: '/mentee/cari-mentor' },
    { label: 'Jadwal Sesi', to: '/mentee/jadwal-sesi' },
    { label: 'Rating', to: '/mentee/rating' },
    { label: 'Profil', to: '/mentee/profil' },
  ],
  mentor: [
    { label: 'Dasbor', to: '/mentor/dasbor' },
    { label: 'Jadwal Sesi', to: '/mentor/jadwal-sesi' },
    { label: 'Rating', to: '/mentor/rating' },
    { label: 'Profil', to: '/mentor/profil' },
  ],
};

const ROLE_HOME = {
  mentee: '/mentee/dasbor',
  mentor: '/mentor/dasbor',
  admin: '/admin/verifikasi-mentor',
};

const ADMIN_USER = {
  name: 'Theo Rodriguez',
  role: 'admin_verifikator',
  initials: 'TR',
};

const MENTOR_PAYOUT = {
  available: 1250000,
  pending: 450000,
};

const NOTIF_ICON = {
  kalender: CalendarClock,
  koin: Coins,
  dompet: Wallet,
  bintang: Star,
};

// "5 menit lalu", "2 jam lalu", "Kemarin", atau tanggal.
function waktuLalu(ms, now = Date.now()) {
  const menit = Math.max(0, Math.floor((now - ms) / 60000));
  if (menit < 1) return 'Baru saja';
  if (menit < 60) return `${menit} menit lalu`;
  const jam = Math.floor(menit / 60);
  if (jam < 24) return `${jam} jam lalu`;
  const hari = Math.floor(jam / 24);
  if (hari === 1) return 'Kemarin';
  if (hari < 7) return `${hari} hari lalu`;
  return new Date(ms).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
}

const formatRupiah = (value) =>
  new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(value);

/* ------------------------------------------------------------------ */
/* Sub-komponen                                                        */
/* ------------------------------------------------------------------ */


function Brand({ isAdmin, home }) {
  if (isAdmin) {
    return (
      <div className="flex items-center">
        <span className="text-lg font-bold text-primary">Verification Admin</span>
      </div>
    );
  }

  return (
    <Link
      to={home}
      className="flex items-center rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
    >
      <img src={logoWhite} alt="Mentlify" className="h-6 w-auto object-contain" />
    </Link>
  );
}

// Tab desktop. Tab aktif berwarna lightBg dengan lengkungan di kiri-kanan bawah
// sehingga menyatu dengan kanvas halaman di bawah navbar.
// Admin mode: tanpa lengkungan, cukup border-bottom aktif.
function TabLink({ to, label, tone }) {
  const isLightBar = tone === 'light';

  // Admin: tab sederhana tanpa flare
  if (isLightBar) {
    return (
      <li className="flex h-full items-center">
        <NavLink
          to={to}
          className={({ isActive }) =>
            [
              'relative flex h-full items-center whitespace-nowrap px-4 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary',
              isActive
                ? 'font-bold text-secondary border-b-[3px] border-secondary'
                : 'text-primary/60 hover:text-primary',
            ].join(' ')
          }
        >
          {label}
        </NavLink>
      </li>
    );
  }

  // Mentee / Mentor: tab folder dengan lengkungan mulus (flare)
  return (
    <li className="flex items-end">
      <NavLink
        to={to}
        className={({ isActive }) =>
          [
            'relative flex h-11 items-center whitespace-nowrap px-6 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent',
            isActive
              ? 'rounded-t-2xl bg-lightBg font-bold text-secondary z-10'
              : 'font-medium text-white/80 hover:text-white',
          ].join(' ')
        }
      >
        {({ isActive }) => (
          <>
            {isActive && (
              <>
                {/* Lengkungan kiri (flare) halus via SVG — transparan di atas, warna lightBg di sudut bawah */}
                <svg
                  className="absolute bottom-0 right-full h-4 w-4 pointer-events-none z-10"
                  viewBox="0 0 16 16"
                  fill="none"
                  aria-hidden="true"
                >
                  <path d="M16 0 Q16 16 0 16 L16 16 Z" fill={LIGHT_BG} />
                </svg>
                {/* Lengkungan kanan (flare) halus via SVG */}
                <svg
                  className="absolute bottom-0 left-full h-4 w-4 pointer-events-none z-10"
                  viewBox="0 0 16 16"
                  fill="none"
                  aria-hidden="true"
                >
                  <path d="M0 0 Q0 16 16 16 L0 16 Z" fill={LIGHT_BG} />
                </svg>
              </>
            )}
            {label}
          </>
        )}
      </NavLink>
    </li>
  );
}

function TopUpButton({ role = 'mentee' }) {
  const location = useLocation();
  const isMentor = role === 'mentor' || location.pathname.startsWith('/mentor');
  const target = isMentor ? '/mentor/dompet' : '/mentee/top-up';

  return (
    <Link
      to={target}
      className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-accentYellow px-4 py-1.5 text-xs font-bold text-[#5A3A00] shadow-sm transition hover:brightness-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
    >
      Top Up +
      <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
    </Link>
  );
}

function PayoutInfo() {
  const session = useSession();
  const hasToken = !!tokenStore.get() && !session?.demo;
  const [serverAmount, setServerAmount] = useState(null);

  useEffect(() => {
    if (!hasToken) return undefined;
    let alive = true;
    const load = () => {
      getWallet()
        .then((res) => { if (alive && res?.role === 'mentor') setServerAmount(Number(res.redeemable_rupiah || 0)); })
        .catch(() => {});
    };
    load();
    const timer = setInterval(load, 15000);
    return () => { alive = false; clearInterval(timer); };
  }, [hasToken]);

  const amount = hasToken ? (serverAmount ?? 0) : MENTOR_PAYOUT.available;
  const hint = hasToken ? 'Pendapatan sesi yang bisa dicairkan' : `${formatRupiah(MENTOR_PAYOUT.pending)} sedang diproses`;

  return (
    <Link
      to="/mentor/payout"
      title={hint}
      className="inline-flex items-center gap-2 whitespace-nowrap rounded-full bg-accentYellow py-1 pl-1.5 pr-3 text-[#5A3A00] shadow-sm transition hover:brightness-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
    >
      <span className="grid h-6 w-6 place-items-center rounded-full bg-white/70">
        <Wallet className="h-3 w-3 text-[#5A3A00]" aria-hidden="true" />
      </span>
      <span className="leading-tight">
        <span className="block text-[9px] font-semibold text-[#5A3A00]/80">Saldo payout</span>
        <span className="block text-xs font-bold text-[#5A3A00]">{formatRupiah(amount)}</span>
      </span>
      <ArrowUpRight className="h-3.5 w-3.5 text-[#5A3A00]/70" aria-hidden="true" />
    </Link>
  );
}

// Setiap lonceng (desktop & mobile) punya status buka/tutup sendiri. Bila keduanya berbagi
// satu status, klik di dalam menu dianggap "klik di luar" oleh lonceng satunya yang tersembunyi,
// sehingga menu menutup sebelum tombol "Tandai semua dibaca" sempat bekerja.
function NotificationBell({ role }) {
  const [open, setOpen] = useState(false);
  const { pathname } = useLocation();
  const session = useSession();
  const hasToken = !!tokenStore.get() && !session?.demo;
  useEffect(() => { setOpen(false); }, [pathname]);
  const wrapperRef = useRef(null);
  const database = useDb();
  const [serverItems, setServerItems] = useState([]);

  useEffect(() => {
    if (!hasToken) return undefined;
    let alive = true;
    const load = () => {
      listNotifications()
        .then((res) => {
          if (!alive) return;
          const rows = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : []);
          setServerItems(
            rows.map((n) => ({
              id: n.id,
              title: n.title,
              detail: n.body || '',
              read: Boolean(n.read_at),
              at: n.created_at ? new Date(n.created_at).getTime() : Date.now(),
              icon: /koin|topup|payout/i.test(n.type || '') ? 'koin' : /ulasan/i.test(n.type || '') ? 'bintang' : 'kalender',
            }))
          );
        })
        .catch(() => {});
    };
    load();
    const t = setInterval(load, 10000);
    return () => { alive = false; clearInterval(t); };
  }, [hasToken, pathname]);

  const items = hasToken ? serverItems : (database.notifications || []).filter((n) => n.role === role);
  const unread = items.filter((n) => !n.read);
  const hasUnread = unread.length > 0;

  useEffect(() => {
    if (!open) return undefined;

    const handlePointerDown = (event) => {
      if (wrapperRef.current && !wrapperRef.current.contains(event.target)) {
        setOpen(false);
      }
    };
    const handleKeyDown = (event) => {
      if (event.key === 'Escape') setOpen(false);
    };

    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [open, setOpen]);

  return (
    <div className="relative" ref={wrapperRef}>
      <button
        type="button"
        onClick={() => setOpen(!open)}
        aria-label={hasUnread ? `Notifikasi, ${unread.length} belum dibaca` : 'Notifikasi'}
        aria-haspopup="true"
        aria-expanded={open}
        className="relative grid h-8 w-8 place-items-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
      >
        <Bell className="h-4 w-4" aria-hidden="true" />
        {hasUnread && (
          <span
            aria-hidden="true"
            className="absolute right-0.5 top-0.5 h-2 w-2 rounded-full bg-red-500 ring-1 ring-primary"
          />
        )}
      </button>

      {open && (
        <div
          role="menu"
          className="absolute right-0 top-full z-50 mt-3 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-accent bg-white text-primary shadow-xl"
        >
          <div className="flex items-center justify-between border-b border-accent/40 px-4 py-3">
            <p className="text-sm font-bold">Notifikasi</p>
            {hasUnread && (
              <button
                type="button"
                onClick={() => {
                  if (hasToken) {
                    readAllNotifications().then(() => setServerItems((prev) => prev.map((x) => ({ ...x, read: true })))).catch(() => {});
                  } else {
                    db.markAllNotifRead(role);
                  }
                }}
                className="text-xs font-semibold text-secondary hover:underline"
              >
                Tandai semua dibaca
              </button>
            )}
          </div>

          {items.length === 0 ? (
            <div className="px-4 py-8 text-center">
              <p className="text-sm font-semibold">Belum ada notifikasi</p>
              <p className="mt-1 text-xs text-primary/70">
                Kabar sesi dan pembayaran akan muncul di sini.
              </p>
            </div>
          ) : (
            <ul className="max-h-80 divide-y divide-accent/30 overflow-y-auto">
              {items.map((item) => {
                const Icon = NOTIF_ICON[item.icon] || Bell;
                return (
                  <li
                    key={item.id}
                    onClick={() => {
                      if (item.read) return;
                      if (hasToken) {
                        readNotification(item.id).then(() => setServerItems((prev) => prev.map((x) => (x.id === item.id ? { ...x, read: true } : x)))).catch(() => {});
                      } else {
                        db.markNotifRead(item.id);
                      }
                    }}
                    className={`flex cursor-default gap-3 px-4 py-3 hover:bg-lightBg ${item.read ? '' : 'bg-accent/10'}`}
                  >
                    <span className="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full bg-accent/25 text-secondary">
                      <Icon className="h-4 w-4" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                      <p className={`text-sm ${item.read ? 'font-medium' : 'font-bold'}`}>{item.title}</p>
                      <p className="text-xs text-primary/80">{item.detail}</p>
                      <p className="mt-1 text-[11px] text-primary/50">{waktuLalu(item.at)}</p>
                    </div>
                    {!item.read && (
                      <span aria-label="Belum dibaca" className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-red-500" />
                    )}
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}

function AdminProfile({ onLogout }) {
  return (
    <div className="flex items-center gap-3">
      <div className="text-right leading-tight">
        <p className="text-xs font-bold text-primary">{ADMIN_USER.name}</p>
        <p className="text-[11px] text-slate-500">{ADMIN_USER.role}</p>
      </div>
      <span
        aria-hidden="true"
        className="grid h-8 w-8 place-items-center rounded-full bg-accent/30 text-xs font-bold text-primary ring-2 ring-accent"
      >
        {ADMIN_USER.initials}
      </span>
      <button
        type="button"
        onClick={onLogout}
        className="inline-flex items-center gap-1.5 rounded-md border border-red-300 bg-white px-3 py-1.5 text-xs font-semibold text-red-500 transition hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400"
      >
        <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
        Keluar
      </button>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Komponen utama                                                      */
/* ------------------------------------------------------------------ */

export default function Navbar({ userRole, onLogout }) {
  const requestedRole = userRole ?? 'mentee';
  const role = NAV_ITEMS[requestedRole] ? requestedRole : 'mentee';

  const [mobileOpen, setMobileOpen] = useState(false);

  const navigate = useNavigate();
  const { pathname } = useLocation();
  const session = useSession();

  const isAdmin = requestedRole === 'admin' || pathname.startsWith('/admin');
  const isAuthPath =
    pathname === '/login' ||
    pathname === '/auth' ||
    pathname === '/onboarding' ||
    pathname === '/admin/login';

  const items = NAV_ITEMS[role] || NAV_ITEMS.mentee;
  const home = ROLE_HOME[role] || ROLE_HOME.mentee;

  // Tutup dropdown & menu mobile setiap pindah halaman.
  useEffect(() => {
    setMobileOpen(false);
  }, [pathname]);

  const handleLogout = () => {
    if (onLogout) onLogout();
    else navigate('/login');
  };

  const bellProps = { role };

  const logoutButton = (
    <button
      type="button"
      onClick={handleLogout}
      title={session?.name ? `Keluar (${session.name})` : 'Keluar'}
      aria-label="Keluar dari akun"
      className="grid h-8 w-8 place-items-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
    >
      <LogOut className="h-4 w-4" aria-hidden="true" />
    </button>
  );

  return (
    <header className="relative z-30">
      {/* Navigasi bar utama hanya untuk role User (Mentee/Mentor) dan BUKAN halaman Auth/Admin */}
      {!isAdmin && !isAuthPath && (
        <nav
          aria-label="Navigasi utama"
          className="bg-primary"
        >
          <div className="mx-auto flex h-16 max-w-screen-2xl items-center justify-between px-4 md:px-8">
            <Brand isAdmin={false} home={home} />

            {/* Desktop Tabs */}
            <ul className="ml-auto mr-8 hidden h-full items-end gap-1 md:flex">
              {items.map((item) => (
                <TabLink
                  key={item.to}
                  to={item.to}
                  label={item.label}
                  tone="dark"
                />
              ))}
            </ul>

            <div className="hidden items-center gap-3.5 md:flex">
              {role === 'mentee' && <TopUpButton role={role} />}
              {role === 'mentor' && (
                <>
                  <TopUpButton role={role} />
                  <PayoutInfo />
                </>
              )}
              <NotificationBell {...bellProps} />
              {logoutButton}
            </div>

            {/* Mobile */}
            <div className="flex items-center gap-2 md:hidden">
              <NotificationBell {...bellProps} />
              <button
                type="button"
                onClick={() => setMobileOpen(!mobileOpen)}
                aria-label={mobileOpen ? 'Tutup menu' : 'Buka menu'}
                aria-expanded={mobileOpen}
                className="grid h-10 w-10 place-items-center rounded-full border border-accent/50 text-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
              >
                {mobileOpen ? (
                  <X className="h-5 w-5" aria-hidden="true" />
                ) : (
                  <Menu className="h-5 w-5" aria-hidden="true" />
                )}
              </button>
            </div>
          </div>

          {mobileOpen && (
            <div className="border-t border-white/10 px-4 pb-5 pt-2 md:hidden">
              <ul className="flex flex-col gap-1">
                {items.map((item) => (
                  <li key={item.to}>
                    <NavLink
                      to={item.to}
                      className={({ isActive }) =>
                        `block rounded-xl px-4 py-3 text-sm transition-colors ${isActive
                          ? 'bg-lightBg font-bold text-secondary'
                          : 'font-semibold text-accent hover:bg-white/10'
                        }`
                      }
                    >
                      {item.label}
                    </NavLink>
                  </li>
                ))}
              </ul>

              <div className="mt-4 flex flex-wrap items-center gap-3">
                <button
                  type="button"
                  onClick={handleLogout}
                  className="inline-flex items-center gap-1.5 rounded-full border border-white/30 px-4 py-1.5 text-xs font-bold text-white hover:bg-white/10"
                >
                  <LogOut className="h-3.5 w-3.5" aria-hidden="true" />
                  Keluar
                </button>
                {role === 'mentee' && <TopUpButton role={role} />}
                {role === 'mentor' && (
                  <div className="flex flex-wrap items-center gap-2">
                    <TopUpButton role={role} />
                    <PayoutInfo />
                  </div>
                )}
              </div>
            </div>
          )}
        </nav>
      )}
    </header>
  );
}
