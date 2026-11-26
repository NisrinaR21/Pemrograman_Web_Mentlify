# Mentlify

Mentlify adalah aplikasi web mentoring *peer-to-peer* untuk mahasiswa. Melalui aplikasi ini, mahasiswa dapat mendaftar sebagai **Mentee** untuk mencari mentor dan memesan sesi belajar, atau sebagai **Mentor** untuk mengelola jadwal, bank soal, serta pendapatan. Tersedia juga halaman **Admin** untuk verifikasi mentor dan pengelolaan keuangan/dispute.

Repository ini berisi kode *frontend* yang dibangun dengan React dan Vite, serta disiapkan untuk diintegrasikan dengan *backend* PHP dan SQLite.

## Fitur Aplikasi

**Mentee**
- Registrasi, login, dan onboarding (`/login`, `/onboarding`)
- Dasbor ringkasan jadwal dan aktivitas (`/mentee/dasbor`)
- Pencarian mentor dan pemesanan sesi (`/mentee/cari-mentor`)
- Jadwal sesi, ruang interaksi, dan pengajuan banding (`/mentee/jadwal-sesi`)
- Pemberian rating dan ulasan (`/mentee/rating`)
- Dompet koin dan top-up (`/mentee/dompet`, `/mentee/top-up`)
- Profil dan pengaturan akun (`/mentee/profil`)

**Mentor**
- Dasbor mentor (`/mentor/dasbor`)
- Pengaturan ketersediaan jadwal dan daftar sesi (`/mentor/jadwal-sesi`)
- Pengelolaan bank soal (`/mentor/bank-soal`)
- Lihat rating dari mentee (`/mentor/rating`)
- Dompet pendapatan dan pencairan dana / payout (`/mentor/dompet`, `/mentor/payout`)
- Profil dan pengaturan akun (`/mentor/profil`)

**Admin**
- Login admin (`/admin/login`)
- Verifikasi data mentor (`/admin/verifikasi-mentor`)
- Monitoring keuangan dan penyelesaian dispute (`/admin/finance`, `/admin/keuangan-dispute`)

## Teknologi yang Digunakan

- **React 19** & **Vite 8**
- **React Router DOM v7** untuk navigasi antar halaman
- **Tailwind CSS v3** untuk styling
- **Lucide React** untuk ikon

