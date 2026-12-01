<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 17: payout mentor.
 * Hanya koin pendapatan (redeemable) yang bisa dicairkan, minimal 100 koin.
 * Koin ditahan saat diajukan; dibayar = koin keluar, ditolak = koin kembali.
 * Biaya administrasi 5% dari nilai rupiah (Rp100.000 menjadi Rp95.000).
 */
class PayoutService
{
    public function __construct(private AuditLogger $audit, private NotificationService $notify)
    {
    }

    public function request(User $mentor, int $coins, string $bank, string $accountName, string $accountNumber): object
    {
        $cfg = config('mentlify.payout');

        if ($coins < (int) $cfg['min_coins']) {
            throw new BookingException('Payout minimal '.$cfg['min_coins'].' koin.', 422, 'di_bawah_minimum');
        }

        return DB::transaction(function () use ($mentor, $coins, $bank, $accountName, $accountNumber, $cfg) {
            $m = DB::table('mentor_profiles')->where('user_id', $mentor->id)->lockForUpdate()->first();

            if (! $m || $m->verification_status !== 'disetujui') {
                throw new BookingException('Hanya mentor yang sudah disetujui yang bisa mengajukan payout.', 403, 'mentor_belum_disetujui');
            }

            if ($coins > (int) $m->redeemable_balance) {
                throw new BookingException('Saldo pendapatan yang bisa dicairkan hanya '.(int) $m->redeemable_balance.' koin. Koin promo tidak bisa dicairkan.', 422, 'saldo_kurang');
            }

            $amount = $coins * (int) config('mentlify.kurs_per_koin');
            $fee = intdiv($amount * (int) $cfg['fee_percent'], 100);
            $now = now();

            DB::table('mentor_profiles')->where('user_id', $mentor->id)->update([
                'redeemable_balance' => (int) $m->redeemable_balance - $coins,
                'held_payout_balance' => (int) $m->held_payout_balance + $coins,
                'updated_at' => $now,
            ]);

            $id = DB::table('payouts')->insertGetId([
                'mentor_id' => $mentor->id,
                'coins' => $coins,
                'amount_idr' => $amount,
                'fee_idr' => $fee,
                'net_idr' => $amount - $fee,
                'bank_name' => $bank,
                'account_name' => $accountName,
                'account_number' => $accountNumber,
                'status' => 'menunggu',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->ledger((int) $mentor->id, 'payout_tahan', -$coins, $id, 'Payout diajukan (koin ditahan)', null);

            $this->audit->record($mentor, 'payout.ajukan', 'payout', $id, ['coins' => $coins, 'net_idr' => $amount - $fee]);

            $this->notify->sendToRole('admin_keuangan', 'payout_baru', 'Payout baru', 'Ada pengajuan payout '.$coins.' koin yang menunggu.', ['payout_id' => $id]);

            return DB::table('payouts')->find($id);
        });
    }

    /** Admin keuangan menandai sudah ditransfer. */
    public function pay(User $admin, int $id, string $transferRef): object
    {
        return DB::transaction(function () use ($admin, $id, $transferRef) {
            $p = $this->lockPending($id);

            DB::table('mentor_profiles')->where('user_id', $p->mentor_id)->update([
                'held_payout_balance' => DB::raw('held_payout_balance - '.(int) $p->coins),
                'updated_at' => now(),
            ]);

            DB::table('payouts')->where('id', $id)->update([
                'status' => 'dibayar',
                'transfer_ref' => $transferRef,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

            $this->ledger((int) $p->mentor_id, 'payout_berhasil', 0, $id, 'Payout ditransfer', (int) $p->net_idr);

            $this->audit->record($admin, 'payout.dibayar', 'payout', $id, [
                'mentor_id' => (int) $p->mentor_id,
                'coins' => (int) $p->coins,
                'net_idr' => (int) $p->net_idr,
                'transfer_ref' => $transferRef,
            ]);

            $this->notify->send((int) $p->mentor_id, 'payout_dibayar', 'Payout berhasil', 'Payout '.$p->coins.' koin sudah ditransfer (Rp'.number_format((int) $p->net_idr, 0, ',', '.').').', ['payout_id' => $id]);

            return DB::table('payouts')->find($id);
        });
    }

    /** Ditolak: koin dikembalikan ke saldo pendapatan. Catatan wajib. */
    public function reject(User $admin, int $id, string $note): object
    {
        return DB::transaction(function () use ($admin, $id, $note) {
            $p = $this->lockPending($id);

            DB::table('mentor_profiles')->where('user_id', $p->mentor_id)->update([
                'held_payout_balance' => DB::raw('held_payout_balance - '.(int) $p->coins),
                'redeemable_balance' => DB::raw('redeemable_balance + '.(int) $p->coins),
                'updated_at' => now(),
            ]);

            DB::table('payouts')->where('id', $id)->update([
                'status' => 'ditolak',
                'review_note' => $note,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

            $this->ledger((int) $p->mentor_id, 'payout_kembali', (int) $p->coins, $id, 'Payout ditolak (koin dikembalikan)', null);

            $this->audit->record($admin, 'payout.ditolak', 'payout', $id, [
                'mentor_id' => (int) $p->mentor_id,
                'coins' => (int) $p->coins,
                'note' => mb_substr($note, 0, 500),
            ]);

            $this->notify->send((int) $p->mentor_id, 'payout_ditolak', 'Payout ditolak', 'Payout '.$p->coins.' koin ditolak dan koin dikembalikan. Alasan: '.mb_substr($note, 0, 200), ['payout_id' => $id]);

            return DB::table('payouts')->find($id);
        });
    }

    public function present(object $p, bool $withBank = true): array
    {
        $out = [
            'id' => (int) $p->id,
            'mentor_id' => (int) $p->mentor_id,
            'coins' => (int) $p->coins,
            'amount_idr' => (int) $p->amount_idr,
            'fee_idr' => (int) $p->fee_idr,
            'net_idr' => (int) $p->net_idr,
            'status' => $p->status,
            'transfer_ref' => $p->transfer_ref,
            'review_note' => $p->review_note,
            'created_at' => $this->iso($p->created_at),
            'reviewed_at' => $this->iso($p->reviewed_at),
        ];

        if ($withBank) {
            $out['bank_name'] = $p->bank_name;
            $out['account_name'] = $p->account_name;
            $out['account_number'] = $p->account_number;
        }

        return $out;
    }

    private function lockPending(int $id): object
    {
        $p = DB::table('payouts')->where('id', $id)->lockForUpdate()->first();

        if (! $p) {
            throw new BookingException('Payout tidak ditemukan.', 404, 'tidak_ada');
        }

        if ($p->status !== 'menunggu') {
            throw new BookingException('Payout ini sudah diproses.', 409, 'sudah_diproses');
        }

        return $p;
    }

    private function ledger(int $mentorId, string $type, int $amount, int $payoutId, string $note, ?int $idr): void
    {
        $m = DB::table('mentor_profiles')->where('user_id', $mentorId)->first();

        DB::table('wallet_transactions')->insert([
            'user_id' => $mentorId,
            'type' => $type,
            'balance_type' => 'redeemable',
            'amount' => $amount,
            'amount_idr' => $idr,
            'balance_after' => (int) $m->redeemable_balance + (int) $m->non_redeemable_balance,
            'reference_type' => 'payout',
            'reference_id' => $payoutId,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function iso($value): ?string
    {
        return $value ? \Carbon\Carbon::parse($value)->utc()->toIso8601String() : null;
    }
}
