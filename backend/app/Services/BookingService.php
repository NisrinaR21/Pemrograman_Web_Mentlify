<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\MentorProfile;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class BookingService
{
    public function __construct(
        private SlotService $slots,
        private EscrowService $escrow,
        private OtpService $otp,
        private WalletService $wallet,
        private DisputeService $disputes,
        private NotificationService $notify,
    ) {
    }

    /** Langkah 10: membuat booking dan menahan koin di escrow. */
    public function create(User $mentee, int $mentorId, CarbonInterface $start, ?int $topicId, ?string $note): Booking
    {
        if ($mentorId === (int) $mentee->id) {
            throw new BookingException('Kamu tidak bisa memesan sesi dengan dirimu sendiri.', 422, 'pesan_diri_sendiri');
        }

        $mentor = MentorProfile::with(['availabilities', 'topics'])
            ->where('verification_status', 'disetujui')
            ->whereHas('user', fn ($u) => $u->where('account_status', 'active'))
            ->find($mentorId);

        if (! $mentor) {
            throw new BookingException('Mentor tidak ditemukan.', 404, 'mentor_tidak_ada');
        }

        if (! $mentee->menteeProfile()->exists()) {
            throw new BookingException('Akun ini belum punya dompet mentee.', 403, 'tanpa_dompet');
        }

        if ($topicId !== null && ! $mentor->topics->contains('id', $topicId)) {
            throw new BookingException('Topik itu tidak diajarkan mentor ini.', 422, 'topik_tidak_cocok');
        }

        $start = $start->copy()->utc();
        $end = $start->copy()->addMinutes((int) config('mentlify.session.duration_minutes'));

        // Koin promo yang sudah lewat masa aktif dihanguskan dulu supaya saldo yang dipakai akurat.
        $this->wallet->expireLots($mentee->id);
        $this->expirePending();

        try {
            return DB::transaction(function () use ($mentee, $mentor, $start, $end, $topicId, $note) {
                $profile = \App\Models\MenteeProfile::lockForUpdate()->find($mentee->id);

                // Slot harus ada di jadwal mentor: min. 3 jam dari sekarang, dalam 14 hari, bukan tanggal blokir, belum dibooking.
                $available = $this->slots->mentorSlots($mentor)->contains(fn ($s) => $s->timestamp === $start->timestamp);

                if (! $available) {
                    throw new BookingException('Slot ini tidak tersedia. Pilih slot lain.', 409, 'slot_tidak_tersedia');
                }

                // Tidak boleh bentrok dengan sesi lain milik pengguna (sebagai mentee maupun mentor).
                $clash = Booking::whereIn('status', Booking::ACTIVE)
                    ->where(fn ($q) => $q->where('mentee_id', $mentee->id)->orWhere('mentor_id', $mentee->id))
                    ->where('start_at', '<', $end)
                    ->where('end_at', '>', $start)
                    ->exists();

                if ($clash) {
                    throw new BookingException('Waktu ini bentrok dengan sesi lain milikmu.', 409, 'jadwal_bentrok');
                }

                $price = (int) $mentor->rate_per_session;

                if ($this->escrow->activePromo($mentee->id) + $profile->main_balance < $price) {
                    throw new BookingException('Saldo koin tidak cukup. Top-up dulu.', 422, 'saldo_kurang');
                }

                $booking = Booking::create([
                    'mentee_id' => $mentee->id,
                    'mentor_id' => $mentor->user_id,
                    'topic_id' => $topicId,
                    'note' => $note,
                    'start_at' => $start,
                    'end_at' => $end,
                    'status' => 'menunggu',
                    'active_slot' => 1,
                    'price' => $price,
                ]);

                $this->escrow->hold($booking, $profile);

                $this->notify->send((int) $mentor->user_id, 'booking_baru', 'Booking baru', $mentee->name.' memesan sesi denganmu. Konfirmasi atau tolak sebelum sesi dimulai.', ['booking_id' => (int) $booking->id]);

                return $booking->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            // Dua orang memesan slot yang sama bersamaan: pengunci slot di database menolak yang kedua.
            throw new BookingException('Slot ini baru saja dipesan orang lain.', 409, 'slot_tidak_tersedia');
        }
    }

    /** Langkah 11: mentor menerima booking, mengisi tautan sesi, dan OTP dibuat. */
    public function confirm(User $mentor, int $bookingId, string $meetingUrl): Booking
    {
        $this->expirePending();

        return DB::transaction(function () use ($mentor, $bookingId, $meetingUrl) {
            $b = $this->mineAsMentor($mentor, $bookingId);

            $this->mustBe($b, 'menunggu', 'Booking ini tidak lagi menunggu konfirmasi.');

            $b->status = 'dikonfirmasi';
            $b->meeting_url = $meetingUrl;
            $b->otp_encrypted = $this->otp->encrypt($this->otp->generate());
            $b->otp_attempts = 0;
            $b->confirmed_at = now();
            $b->save();

            $this->notify->send((int) $b->mentee_id, 'booking_dikonfirmasi', 'Booking dikonfirmasi', 'Mentor menerima bookingmu. Tautan sesi dan OTP aktif 15 menit sebelum mulai.', ['booking_id' => (int) $b->id]);

            return $b;
        });
    }

    /** Langkah 11: mentor menolak, escrow dikembalikan 100%. */
    public function reject(User $mentor, int $bookingId, ?string $reason): Booking
    {
        $this->expirePending();

        return DB::transaction(function () use ($mentor, $bookingId, $reason) {
            $b = $this->mineAsMentor($mentor, $bookingId);

            $this->mustBe($b, 'menunggu', 'Booking ini tidak lagi menunggu konfirmasi.');

            $this->escrow->refund($b, 100);
            $this->end($b, 'ditolak', $reason);

            $this->notify->send((int) $b->mentee_id, 'booking_ditolak', 'Booking ditolak', 'Mentor menolak bookingmu. Koinmu dikembalikan 100%.', ['booking_id' => (int) $b->id]);

            return $b;
        });
    }

    /**
     * Langkah 12: check-in dengan OTP. Dibuka 15 menit sebelum mulai sampai sesi berakhir.
     * Salah 5 kali: OTP terkunci dan sengketa dibuat otomatis.
     */
    public function checkin(User $mentor, int $bookingId, string $otp): Booking
    {
        $cfg = config('mentlify.session');

        // Hasil salah-OTP harus tetap tersimpan (hitungan percobaan), jadi tidak boleh ikut rollback.
        $result = DB::transaction(function () use ($mentor, $bookingId, $otp, $cfg) {
            $b = $this->mineAsMentor($mentor, $bookingId);

            if ($b->status === 'sengketa' && $b->otp_locked_at) {
                return ['error' => new BookingException('OTP terkunci. Kasus ini sedang ditinjau admin.', 423, 'otp_terkunci')];
            }

            $this->mustBe($b, 'dikonfirmasi', 'Check-in hanya bisa untuk booking yang sudah dikonfirmasi.');

            if (now()->lt($b->start_at->copy()->subMinutes($cfg['checkin_open_minutes']))) {
                return ['error' => new BookingException('Check-in baru dibuka '.$cfg['checkin_open_minutes'].' menit sebelum sesi.', 422, 'belum_waktunya')];
            }

            if (now()->gt($b->end_at)) {
                return ['error' => new BookingException('Waktu check-in sudah lewat.', 422, 'terlambat')];
            }

            if (hash_equals((string) $this->otp->decrypt($b->otp_encrypted), $otp)) {
                $b->status = 'berlangsung';
                $b->checkin_at = now();
                $b->otp_attempts = 0;
                $b->save();

                return ['booking' => $b];
            }

            $b->otp_attempts += 1;

            if ($b->otp_attempts >= $cfg['otp_max_attempts']) {
                $b->otp_locked_at = now();
                $b->status = 'sengketa';
                $b->status_note = 'OTP salah '.$cfg['otp_max_attempts'].' kali.';
                $b->save();

                $this->disputes->open($b, 'otp_terkunci', null, 'OTP check-in salah '.$cfg['otp_max_attempts'].' kali.');

                return ['error' => new BookingException('OTP salah '.$cfg['otp_max_attempts'].' kali. OTP terkunci dan sengketa dibuka otomatis.', 423, 'otp_terkunci')];
            }

            $b->save();
            $left = $cfg['otp_max_attempts'] - $b->otp_attempts;

            return ['error' => new BookingException('OTP salah. Sisa percobaan: '.$left.'.', 422, 'otp_salah')];
        });

        if (isset($result['error'])) {
            throw $result['error'];
        }

        return $result['booking'];
    }

    /** Booking menunggu yang sudah melewati jam mulai: kedaluwarsa, escrow kembali 100%. */
    public function expirePending(): int
    {
        $ids = Booking::where('status', 'menunggu')->where('start_at', '<=', now())->pluck('id');
        $n = 0;

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$n) {
                $b = Booking::lockForUpdate()->find($id);

                if ($b && $b->status === 'menunggu') {
                    $this->escrow->refund($b, 100);
                    $this->end($b, 'kedaluwarsa', 'Mentor tidak mengonfirmasi sebelum sesi dimulai.');
                    $n++;
                }
            });
        }

        return $n;
    }

    /**
     * Penyelesaian koin: sesi yang sudah check-in dan jendela lapor-nya (15 menit setelah selesai) lewat
     * dilepas ke mentor dengan komisi 20%. Dipanggil oleh `php artisan bookings:settle` dan secara lazy.
     */
    public function settleDue(): int
    {
        $this->closeStale();

        $cutoff = now()->subMinutes((int) config('mentlify.session.report_window_minutes'));
        $ids = Booking::where('status', 'berlangsung')->where('end_at', '<=', $cutoff)->pluck('id');
        $n = 0;

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$n) {
                $b = Booking::lockForUpdate()->find($id);

                if ($b && $b->status === 'berlangsung') {
                    $this->escrow->settle($b);
                    $this->end($b, 'selesai', null);
                    $b->completed_at = now();
                    $b->save();

                    $this->notify->send((int) $b->mentor_id, 'sesi_selesai', 'Sesi selesai', 'Pendapatan sesi #'.$b->id.' sudah masuk ke saldomu.', ['booking_id' => (int) $b->id]);
                    $this->notify->send((int) $b->mentee_id, 'beri_ulasan', 'Sesi selesai', 'Bagaimana sesimu? Beri ulasan untuk mentor.', ['booking_id' => (int) $b->id]);
                    $n++;
                }
            });
        }

        return $n;
    }

    /**
     * Langkah 13: pembatalan oleh mentee atau mentor (otomatis dikenali dari siapa yang memanggil).
     *
     * Mentee: 100% kalau masih menunggu atau 24 jam atau lebih sebelum sesi, 50% kalau 6 sampai kurang dari 24 jam,
     * 0% kalau kurang dari 6 jam. Bagian yang tidak dikembalikan tetap di platform.
     * Mentor: selalu refund 100%; kurang dari 6 jam sebelum sesi dicatat sebagai pelanggaran.
     *
     * @return array{booking: Booking, refund_percent: int, violation: bool}
     */
    public function cancel(User $user, int $bookingId, ?string $reason): array
    {
        $this->expirePending();

        return DB::transaction(function () use ($user, $bookingId, $reason) {
            $b = Booking::lockForUpdate()
                ->where(fn ($q) => $q->where('mentee_id', $user->id)->orWhere('mentor_id', $user->id))
                ->find($bookingId);

            if (! $b) {
                throw new BookingException('Booking tidak ditemukan.', 404, 'tidak_ada');
            }

            $secs = $b->start_at->getTimestamp() - now()->getTimestamp();

            if ((int) $b->mentee_id === (int) $user->id) {
                if (! in_array($b->status, ['menunggu', 'dikonfirmasi'], true)) {
                    throw new BookingException('Booking dengan status ini tidak bisa dibatalkan.', 409, 'status_salah');
                }

                if ($secs <= 0) {
                    throw new BookingException('Sesi sudah dimulai, tidak bisa dibatalkan.', 422, 'sesi_sudah_mulai');
                }

                $percent = $this->menteeRefundPercent($b);
                $this->escrow->refund($b, $percent);
                $this->end($b, 'dibatalkan_mentee', $reason ?: 'Dibatalkan oleh mentee.');

                $this->notify->send((int) $b->mentor_id, 'booking_dibatalkan', 'Booking dibatalkan', 'Mentee membatalkan sesi #'.$b->id.'.', ['booking_id' => (int) $b->id]);

                return ['booking' => $b, 'refund_percent' => $percent, 'violation' => false];
            }

            // Mentor
            if ($b->status === 'menunggu') {
                throw new BookingException('Booking ini belum kamu konfirmasi. Gunakan "Tolak" untuk menolaknya.', 409, 'gunakan_tolak');
            }

            if ($b->status !== 'dikonfirmasi') {
                throw new BookingException('Booking dengan status ini tidak bisa dibatalkan.', 409, 'status_salah');
            }

            if ($secs <= 0) {
                throw new BookingException('Sesi sudah dimulai, tidak bisa dibatalkan.', 422, 'sesi_sudah_mulai');
            }

            $violation = $secs < (int) config('mentlify.cancellation.mentor_violation_hours') * 3600;

            $this->escrow->refund($b, 100);
            $this->end($b, 'dibatalkan_mentor', $reason ?: 'Dibatalkan oleh mentor.');

            $this->notify->send((int) $b->mentee_id, 'booking_dibatalkan', 'Sesi dibatalkan mentor', 'Mentor membatalkan sesi #'.$b->id.'. Koinmu dikembalikan 100%.', ['booking_id' => (int) $b->id]);

            if ($violation) {
                $this->disputes->violation((int) $b->mentor_id, (int) $b->id, 'batal_mepet', 'Dibatalkan kurang dari 6 jam sebelum sesi.');
            }

            return ['booking' => $b, 'refund_percent' => 100, 'violation' => $violation];
        });
    }

    /** Persentase refund yang akan didapat mentee kalau membatalkan sekarang. */
    public function menteeRefundPercent(Booking $b): int
    {
        if ($b->status === 'menunggu') {
            return 100;
        }

        $c = config('mentlify.cancellation');
        $secs = $b->start_at->getTimestamp() - now()->getTimestamp();

        if ($secs >= (int) $c['full_refund_hours'] * 3600) {
            return 100;
        }

        if ($secs >= (int) $c['half_refund_hours'] * 3600) {
            return (int) $c['half_refund_percent'];
        }

        return 0;
    }

    /**
     * Langkah 14: mentee melaporkan mentor tidak hadir. Tombol aktif dari 15 menit setelah sesi mulai
     * sampai 15 menit setelah sesi selesai. Booking jadi `sengketa`, escrow tetap tertahan.
     *
     * @return array{booking: Booking, dispute_id: int}
     */
    public function reportNoShow(User $mentee, int $bookingId, string $description): array
    {
        $cfg = config('mentlify.session');

        return DB::transaction(function () use ($mentee, $bookingId, $description, $cfg) {
            $b = Booking::lockForUpdate()->where('mentee_id', $mentee->id)->find($bookingId);

            if (! $b) {
                throw new BookingException('Booking tidak ditemukan.', 404, 'tidak_ada');
            }

            // `berlangsung` ikut diizinkan: mentor bisa saja check-in lalu tidak benar-benar mengajar.
            if (! in_array($b->status, ['dikonfirmasi', 'berlangsung'], true)) {
                throw new BookingException('Laporan hanya bisa dibuat untuk sesi yang dikonfirmasi atau sedang berlangsung.', 409, 'status_salah');
            }

            $reportOpenMinutes = (int) ($cfg['report_open_minutes'] ?? 15);
            if (now()->lt($b->start_at->copy()->addMinutes($reportOpenMinutes))) {
                throw new BookingException('Tombol lapor aktif '.$reportOpenMinutes.' menit setelah sesi dimulai.', 422, 'belum_waktunya');
            }

            if (now()->gt($b->end_at->copy()->addMinutes($cfg['report_window_minutes']))) {
                throw new BookingException('Batas waktu laporan sudah lewat.', 422, 'terlambat');
            }

            $b->status = 'sengketa';
            $b->status_note = 'Mentee melaporkan mentor tidak hadir.';
            $b->save();

            $id = $this->disputes->open($b, 'mentor_tidak_hadir', (int) $mentee->id, $description);

            return ['booking' => $b, 'dispute_id' => $id];
        });
    }

    /**
     * Sesi `dikonfirmasi` yang sudah lewat 15 menit setelah selesai tanpa check-in dan tanpa laporan:
     * ditutup sebagai kedaluwarsa dan escrow kembali 100% ke mentee (tanpa pelanggaran).
     */
    public function closeStale(): int
    {
        $cutoff = now()->subMinutes((int) config('mentlify.session.report_window_minutes'));
        // Ketat (<): tepat 15 menit setelah selesai, tombol lapor masih aktif.
        $ids = Booking::where('status', 'dikonfirmasi')->where('end_at', '<', $cutoff)->pluck('id');
        $n = 0;

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$n) {
                $b = Booking::lockForUpdate()->find($id);

                if ($b && $b->status === 'dikonfirmasi') {
                    $this->escrow->refund($b, 100);
                    $this->end($b, 'kedaluwarsa', 'Sesi tidak berlangsung: tidak ada check-in dan tidak ada laporan.');
                    $n++;
                }
            });
        }

        return $n;
    }

    /** Menutup booking: status akhir, slot dilepas. */
    private function end(Booking $b, string $status, ?string $note): void
    {
        $b->status = $status;
        $b->active_slot = null;
        $b->status_note = $note;
        $b->cancelled_at = in_array($status, ['ditolak', 'kedaluwarsa', 'dibatalkan_mentee', 'dibatalkan_mentor'], true) ? now() : null;
        $b->save();
    }

    private function mineAsMentor(User $mentor, int $id): Booking
    {
        $b = Booking::lockForUpdate()->where('mentor_id', $mentor->id)->find($id);

        if (! $b) {
            throw new BookingException('Booking tidak ditemukan.', 404, 'tidak_ada');
        }

        return $b;
    }

    private function mustBe(Booking $b, string $status, string $message): void
    {
        if ($b->status !== $status) {
            throw new BookingException($message, 409, 'status_salah');
        }
    }
}
