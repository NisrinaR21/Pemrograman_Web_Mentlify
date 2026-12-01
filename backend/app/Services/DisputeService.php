<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sengketa (langkah 14-15).
 * Dibuka oleh: OTP terkunci (otomatis) atau laporan mentee "mentor tidak hadir".
 * SLA 3 hari kerja WIB, pengingat di hari kerja ke-2. Putusan hanya oleh admin sengketa.
 */
class DisputeService
{
    public function __construct(
        private SlaService $sla,
        private EscrowService $escrow,
        private AuditLogger $audit,
        private NotificationService $notify,
    ) {
    }

    /** Membuka sengketa. Pemanggil bertanggung jawab mengubah status booking jadi `sengketa`. */
    public function open(Booking $b, string $reason, ?int $openedBy, ?string $description = null): int
    {
        $now = now();

        $id = DB::table('disputes')->insertGetId([
            'booking_id' => $b->id,
            'opened_by' => $openedBy,
            'reason' => $reason,
            'description' => $description,
            'status' => 'terbuka',
            'sla_due_at' => $this->sla->addWorkingDays($now, (int) config('mentlify.dispute.sla_working_days')),
            'reminder_due_at' => $this->sla->addWorkingDays($now, (int) config('mentlify.dispute.reminder_working_day')),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $data = ['dispute_id' => $id, 'booking_id' => (int) $b->id];
        $this->notify->send((int) $b->mentee_id, 'sengketa_dibuka', 'Sengketa dibuka', 'Sengketa untuk sesi #'.$b->id.' sedang ditinjau admin.', $data);
        $this->notify->send((int) $b->mentor_id, 'sengketa_dibuka', 'Sengketa dibuka', 'Ada sengketa untuk sesi #'.$b->id.'. Kamu bisa menambah klarifikasi.', $data);
        $this->notify->sendToRole('admin_sengketa', 'sengketa_baru', 'Sengketa baru', 'Sengketa #'.$id.' menunggu ditinjau (SLA 3 hari kerja).', $data);

        return $id;
    }

    /**
     * Pengingat hari kerja ke-2: ditandai sekali dan dicatat di AuditLog (aktor: sistem).
     * Admin sengketa juga diberi notifikasi di dalam aplikasi (langkah 18).
     */
    public function remindDue(): int
    {
        $rows = DB::table('disputes')
            ->whereIn('status', ['terbuka', 'ditinjau'])
            ->whereNull('reminded_at')
            ->whereNotNull('reminder_due_at')
            ->where('reminder_due_at', '<=', now())
            ->get();

        $n = 0;

        foreach ($rows as $row) {
            DB::transaction(function () use ($row, &$n) {
                // Penjaga whereNull supaya dua proses bersamaan tidak mencatat pengingat dua kali.
                $changed = DB::table('disputes')->where('id', $row->id)->whereNull('reminded_at')
                    ->update(['reminded_at' => now(), 'updated_at' => now()]);

                if ($changed) {
                    $this->audit->record(null, 'sengketa.pengingat', 'dispute', (int) $row->id, [
                        'booking_id' => (int) $row->booking_id,
                        'sla_due_at' => $this->iso($row->sla_due_at),
                    ]);
                    $this->notify->sendToRole('admin_sengketa', 'sengketa_pengingat', 'Pengingat SLA sengketa', 'Sengketa #'.$row->id.' sudah di hari kerja ke-2. Segera putuskan sebelum SLA berakhir.', ['dispute_id' => (int) $row->id]);
                    $n++;
                }
            });
        }

        return $n;
    }

    /** Admin sengketa mengambil kasus untuk ditinjau. */
    public function review(User $admin, int $id): object
    {
        return DB::transaction(function () use ($admin, $id) {
            $d = $this->lock($id);

            if ($d->status !== 'terbuka') {
                throw new BookingException('Hanya sengketa berstatus terbuka yang bisa diambil untuk ditinjau.', 409, 'status_salah');
            }

            DB::table('disputes')->where('id', $id)->update([
                'status' => 'ditinjau',
                'assigned_to' => $admin->id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record($admin, 'sengketa.ditinjau', 'dispute', $id, ['booking_id' => (int) $d->booking_id]);

            return DB::table('disputes')->find($id);
        });
    }

    /**
     * Klarifikasi dari mentee/mentor, atau permintaan klarifikasi dari admin sengketa.
     * Tidak menghentikan hitungan SLA.
     */
    public function addNote(User $user, int $id, string $body): int
    {
        $d = DB::table('disputes')->find($id);
        $b = $d ? Booking::find($d->booking_id) : null;

        $isAdmin = $user->role === 'admin_sengketa';
        $isMentee = $b && (int) $b->mentee_id === (int) $user->id;
        $isMentor = $b && (int) $b->mentor_id === (int) $user->id;

        // Orang di luar sengketa tidak boleh tahu kasusnya ada.
        if (! $d || ! ($isAdmin || $isMentee || $isMentor)) {
            throw new BookingException('Sengketa tidak ditemukan.', 404, 'tidak_ada');
        }

        if ($d->status === 'diputus') {
            throw new BookingException('Sengketa ini sudah diputus.', 409, 'sudah_diputus');
        }

        return DB::table('dispute_notes')->insertGetId([
            'dispute_id' => $id,
            'user_id' => $user->id,
            'author_role' => $isAdmin ? 'admin_sengketa' : ($isMentee ? 'mentee' : 'mentor'),
            'kind' => $isAdmin ? 'permintaan_klarifikasi' : 'klarifikasi',
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Putusan admin sengketa.
     *  - refund_penuh : mentee dapat 100%. Kalau alasannya mentor tidak hadir, pelanggaran mentor dicatat.
     *  - distribusi   : mentee dapat $menteePercent% (1-99), sisanya ke mentor dengan komisi 20%.
     *  - tolak        : pengaduan ditolak, seluruh escrow ke mentor dengan komisi 20%.
     */
    public function decide(User $admin, int $id, string $decision, ?int $menteePercent, string $note): object
    {
        return DB::transaction(function () use ($admin, $id, $decision, $menteePercent, $note) {
            $d = $this->lock($id);

            if ($d->status === 'diputus') {
                throw new BookingException('Sengketa ini sudah diputus.', 409, 'sudah_diputus');
            }

            $b = Booking::lockForUpdate()->find($d->booking_id);

            if (! $b || $b->status !== 'sengketa') {
                throw new BookingException('Booking tidak berstatus sengketa.', 409, 'status_salah');
            }

            if ($decision === 'distribusi' && ($menteePercent === null || $menteePercent < 1 || $menteePercent > 99)) {
                throw new BookingException('Persentase untuk mentee harus 1 sampai 99.', 422, 'persen_salah');
            }

            $now = now();

            if ($decision === 'refund_penuh') {
                $this->escrow->refund($b, 100);
                $b->status = 'refund_sengketa';
                $b->cancelled_at = $now;

                if ($d->reason === 'mentor_tidak_hadir') {
                    $this->violation((int) $b->mentor_id, (int) $b->id, 'tidak_hadir', 'Terbukti tidak hadir (putusan sengketa #'.$id.').');
                }
            } elseif ($decision === 'distribusi') {
                $this->escrow->refund($b, $menteePercent);
                $this->escrow->settle($b, (int) $b->escrow_main - (int) $b->refunded_main, (int) $b->escrow_promo - (int) $b->refunded_promo);
                $b->status = 'selesai';
                $b->completed_at = $now;
            } else { // tolak
                $this->escrow->settle($b);
                $b->status = 'selesai';
                $b->completed_at = $now;
            }

            $b->active_slot = null;
            $b->status_note = 'Putusan sengketa: '.$decision.'.';
            $b->save();

            DB::table('disputes')->where('id', $id)->update([
                'status' => 'diputus',
                'resolution' => $decision,
                'mentee_percent' => $decision === 'refund_penuh' ? 100 : ($decision === 'distribusi' ? $menteePercent : 0),
                'resolution_note' => $note,
                'resolved_by' => $admin->id,
                'resolved_at' => $now,
                'updated_at' => $now,
            ]);

            $this->audit->record($admin, 'sengketa.diputus', 'dispute', $id, [
                'booking_id' => (int) $b->id,
                'reason' => $d->reason,
                'decision' => $decision,
                'mentee_percent' => $decision === 'refund_penuh' ? 100 : ($decision === 'distribusi' ? $menteePercent : 0),
                'refunded_main' => (int) $b->refunded_main,
                'refunded_promo' => (int) $b->refunded_promo,
                'earned_redeemable' => (int) $b->earned_redeemable,
                'earned_non_redeemable' => (int) $b->earned_non_redeemable,
                'note' => mb_substr($note, 0, 500),
            ]);

            $data = ['dispute_id' => $id, 'booking_id' => (int) $b->id];
            $this->notify->send((int) $b->mentee_id, 'sengketa_diputus', 'Sengketa diputus', 'Sengketa sesi #'.$b->id.' sudah diputus admin.', $data);
            $this->notify->send((int) $b->mentor_id, 'sengketa_diputus', 'Sengketa diputus', 'Sengketa sesi #'.$b->id.' sudah diputus admin.', $data);

            return DB::table('disputes')->find($id);
        });
    }

    public function violation(int $mentorId, ?int $bookingId, string $type, ?string $note): void
    {
        // Unik per (booking, jenis): proses ulang tidak menggandakan pelanggaran.
        DB::table('mentor_violations')->insertOrIgnore([
            'mentor_id' => $mentorId,
            'booking_id' => $bookingId,
            'type' => $type,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Bentuk respons satu sengketa. */
    public function present(object $d): array
    {
        $open = $d->status !== 'diputus';
        $due = $d->sla_due_at ? Carbon::parse($d->sla_due_at, 'UTC') : null;

        return [
            'id' => (int) $d->id,
            'booking_id' => (int) $d->booking_id,
            'reason' => $d->reason,
            'status' => $d->status,
            'description' => $d->description,
            'created_at' => $this->iso($d->created_at),
            'sla_due_at' => $this->iso($d->sla_due_at),
            'sla_remaining_seconds' => $open && $due ? max(0, $due->getTimestamp() - now()->getTimestamp()) : null,
            'overdue' => $open && $due ? now()->gt($due) : false,
            'reminder_due_at' => $this->iso($d->reminder_due_at),
            'reminded_at' => $this->iso($d->reminded_at),
            'resolution' => $d->resolution,
            'mentee_percent' => $d->mentee_percent === null ? null : (int) $d->mentee_percent,
            'resolution_note' => $d->resolution_note,
            'resolved_at' => $this->iso($d->resolved_at),
        ];
    }

    public function iso($value): ?string
    {
        return $value ? Carbon::parse($value, 'UTC')->format('Y-m-d\TH:i:s\Z') : null;
    }

    private function lock(int $id): object
    {
        $d = DB::table('disputes')->where('id', $id)->lockForUpdate()->first();

        if (! $d) {
            throw new BookingException('Sengketa tidak ditemukan.', 404, 'tidak_ada');
        }

        return $d;
    }
}
