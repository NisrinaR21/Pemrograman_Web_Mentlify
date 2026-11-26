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

## Cara Menjalankan di Lokal

Pastikan **Node.js** dan **npm** sudah terpasang.

1. Clone repository ini lalu masuk ke folder proyek:
   ```bash
   git clone <url-repository>
   cd Mentlify
   ```

2. Install seluruh dependency:
   ```bash
   npm install
   ```

3. Jalankan server development:
   ```bash
   npm run dev
   ```
   Akses aplikasi melalui alamat lokal yang tampil di terminal (umumnya `http://localhost:5173`).

4. Perintah lainnya:
   - `npm run build` : mem-build aplikasi ke folder `dist/` untuk kebutuhan produksi
   - `npm run preview` : melihat hasil build produksi secara lokal
   - `npm run lint` : mengecek kode dengan ESLint

## Struktur Folder

- `src/pages/` — Halaman utama pembungkus rute
- `src/components/` — Komponen UI yang dikelompokkan per fitur (`page01-login` s.d. `page09-ADMfin` dan `layouts`)
- `src/assets/` — Aset gambar dan logo
- `src/App.jsx` — Pengaturan rute dan state peran pengguna (`mentee`, `mentor`, `admin`)
