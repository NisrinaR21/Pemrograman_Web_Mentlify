<?php

return [
    // 1 koin = Rp1.000 (sesuai halaman Dompet di frontend)
    'kurs_per_koin' => 1000,

    // Invoice top-up berlaku 24 jam
    'topup_expiry_hours' => 24,

    // Masa aktif koin bonus pembelian (hari)
    'promo_bonus_days' => 90,

    // Paket top-up (sama dengan PAKET_LIST di frontend)
    'packages' => [
        'P10'  => ['harga' => 10000,  'utama' => 10,  'bonus' => 0,  'label' => null],
        'P25'  => ['harga' => 25000,  'utama' => 25,  'bonus' => 2,  'label' => null],
        'P50'  => ['harga' => 50000,  'utama' => 50,  'bonus' => 5,  'label' => null],
        'P100' => ['harga' => 100000, 'utama' => 100, 'bonus' => 15, 'label' => 'Populer'],
        'P200' => ['harga' => 200000, 'utama' => 200, 'bonus' => 40, 'label' => 'Best Value'],
    ],

    // Bobot skor kecocokan mentor (proposal bagian 2.1.2, jumlah = 1,0):
    // Skor = 0,40 S_topik + 0,30 S_jadwal + 0,20 S_rating + 0,10 S_tarif
    'match_weights' => [
        'topik' => 0.40,
        'jadwal' => 0.30,
        'rating' => 0.20,
        'tarif' => 0.10,
    ],

    // Aturan rekomendasi mentor (proposal bagian 3.4.4)
    'recommendation' => [
        'horizon_days' => 14,        // slot dihitung 14 hari ke depan
        'min_lead_hours' => (int) env('MENTLIFY_MIN_LEAD_HOURS', 3), // slot minimal 3 jam dari sekarang (bisa 0 saat demo)
        'per_page' => 20,            // paginasi 20 mentor per halaman
        'new_mentor_reviews' => 5,   // di bawah 5 ulasan = label "Mentor Baru"
        'full_schedule_slots' => 10, // 10 slot atau lebih = S_jadwal penuh (1,0)
    ],

    // Kunci tanda tangan webhook pembayaran (HMAC-SHA256 atas isi request).
    // Isi MENTLIFY_WEBHOOK_SECRET di .env. Saat APP_ENV=local, dipakai nilai bawaan untuk pengembangan.
    'webhook_secret' => env('MENTLIFY_WEBHOOK_SECRET'),

    // Komisi platform per sesi (proposal): 20%, dibulatkan ke bawah per jenis koin.
    'commission_percent' => 20,

    // Aturan sesi (proposal 3.4)
    'session' => [
        'duration_minutes' => 60,
        'checkin_open_minutes' => (int) env('MENTLIFY_CHECKIN_OPEN_MINUTES', 15), // check-in dan tautan sesi aktif sebelum mulai
        'report_open_minutes' => 15,   // jendela lapor dibuka 15 menit setelah sesi dimulai
        'report_window_minutes' => 15, // jendela lapor berakhir 15 menit setelah sesi selesai
        'otp_max_attempts' => 5,       // salah 5 kali = terkunci dan otomatis sengketa
        'refund_lot_days' => 90,       // masa aktif lot refund kalau lot promo asalnya sudah kedaluwarsa
    ],

    // Pembatalan sesi (proposal 3.4): refund bertingkat untuk mentee.
    'cancellation' => [
        'full_refund_hours' => 24,   // 24 jam atau lebih sebelum sesi: refund 100%
        'half_refund_hours' => 6,    // 6 sampai kurang dari 24 jam: refund 50%; di bawah 6 jam: 0%
        'half_refund_percent' => 50,
        // Mentor yang membatalkan kurang dari 6 jam sebelum sesi dicatat sebagai pelanggaran (refund tetap 100%).
        'mentor_violation_hours' => 6,
    ],

    // Sengketa (proposal 3.4): SLA 3 hari kerja WIB di luar tabel libur, pengingat di hari kerja ke-2.
    'dispute' => [
        'timezone' => 'Asia/Jakarta',
        'sla_working_days' => 3,
        'reminder_working_day' => 2,
    ],

    // Ulasan mentor (langkah 16)
    'review' => [
        'comment_max' => 500,
    ],

    // Payout mentor (langkah 17): hanya koin pendapatan, minimal 100 koin.
    // Biaya administrasi 5% dari nilai rupiah (Rp100.000 menjadi Rp95.000).
    'payout' => [
        'min_coins' => 100,
        'fee_percent' => 5,
    ],

    // Tautan di e-mail atur ulang kata sandi (langkah 19)
    'frontend_url' => env('MENTLIFY_FRONTEND_URL', 'http://localhost:5173'),
    'allowed_email_domains' => array_filter(array_map('trim',
    explode(',', strtolower(env('MENTLIFY_ALLOWED_EMAIL_DOMAINS', 'umrah.ac.id'))))),

    // Modul opsional (langkah 20): angka mengikuti frontend (MisiDanKuis.jsx)
    'gamification' => [
        'xp_per_level' => 100,
        'chest_bonus_xp' => 10,
        'daily_quiz_limit' => 5,
        'xp_min' => 5,
        'xp_max' => 20,
    ],

    'missions' => [
        'profil' => ['title' => 'Lengkapi Profil, Avatar & Pilih Minat', 'xp' => 20, 'coins' => 15],
        'jadwal' => ['title' => 'Atur Jadwal Luang Mingguan', 'xp' => 20, 'coins' => 10],
        'sesi_perdana' => ['title' => 'Top-Up atau Pesan Sesi Perdana', 'xp' => 50, 'coins' => 15],
    ],

    'mentor_missions' => [
        'profil_mentor' => ['title' => 'Lengkapi Profil, Bio, Avatar & Topik Keahlian', 'xp' => 0, 'coins' => 0],
        'jadwal_mentor' => ['title' => 'Atur Jadwal Ketersediaan Mengajar', 'xp' => 0, 'coins' => 0],
        'buat_soal' => ['title' => 'Buat Minimal 1 Soal di Bank Soal', 'xp' => 0, 'coins' => 0],
    ],
];
