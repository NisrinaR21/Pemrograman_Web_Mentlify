<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\MenteeProfile;
use App\Models\PromoLot;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Escrow koin sesi. Semua method harus dipanggil di dalam DB::transaction milik pemanggil.
 *
 * Aturan: koin promo dipakai lebih dulu (urut FEFO), sisanya koin utama.
 * Saat selesai, komisi dihitung per jenis koin dan dibulatkan ke bawah.
 */
class EscrowService
{
    /** Total koin promo yang masih aktif di lot (sumber kebenaran, bukan kolom saldo). */
    public function activePromo(int $userId): int
    {
        return (int) PromoLot::where('user_id', $userId)
            ->where('remaining', '>', 0)
            ->where('expires_at', '>', now())
            ->sum('remaining');
    }

    /** Menahan koin mentee untuk booking. Mengisi escrow_main, escrow_promo, promo_allocations. */
    public function hold(Booking $b, MenteeProfile $profile): void
    {
        $price = (int) $b->price;

        $lots = PromoLot::where('user_id', $profile->user_id)
            ->where('remaining', '>', 0)
            ->where('expires_at', '>', now())
            ->orderBy('expires_at') // FEFO
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $need = $price;
        $allocations = [];

        foreach ($lots as $lot) {
            if ($need <= 0) {
                break;
            }

            $take = min($lot->remaining, $need);
            $lot->remaining -= $take;
            $lot->save();

            $allocations[] = ['lot_id' => $lot->id, 'amount' => $take];
            $need -= $take;
        }

        $fromPromo = $price - $need;
        $fromMain = $need;

        $profile->promo_balance = max(0, $profile->promo_balance - $fromPromo);
        $profile->main_balance -= $fromMain;
        $profile->save();

        if ($fromPromo > 0) {
            $this->tx($profile, 'escrow_tahan', 'promo', -$fromPromo, $b, 'Escrow sesi (promo)');
        }

        if ($fromMain > 0) {
            $this->tx($profile, 'escrow_tahan', 'utama', -$fromMain, $b, 'Escrow sesi');
        }

        $b->escrow_promo = $fromPromo;
        $b->escrow_main = $fromMain;
        $b->promo_allocations = $allocations;
        $b->save();
    }

    /**
     * Mengembalikan escrow ke mentee sebesar $percent (dibulatkan ke bawah per jenis koin).
     * Bagian yang tidak dikembalikan tetap menjadi milik platform.
     *
     * @return array{main: int, promo: int}
     */
    public function refund(Booking $b, int $percent = 100): array
    {
        $mainBack = intdiv($b->escrow_main * $percent, 100);
        $promoBack = intdiv($b->escrow_promo * $percent, 100);

        $profile = MenteeProfile::lockForUpdate()->find($b->mentee_id);

        if (! $profile) {
            return ['main' => 0, 'promo' => 0];
        }

        if ($mainBack > 0) {
            $profile->main_balance += $mainBack;
            $profile->save();
            $this->tx($profile, 'escrow_kembali', 'utama', $mainBack, $b, 'Refund sesi');
        }

        if ($promoBack > 0) {
            $left = $promoBack;

            foreach ($b->promo_allocations ?? [] as $alloc) {
                if ($left <= 0) {
                    break;
                }

                $give = min($left, (int) $alloc['amount']);
                $lot = PromoLot::lockForUpdate()->find($alloc['lot_id']);

                if ($lot && $lot->expires_at->isFuture()) {
                    $lot->remaining += $give;
                    $lot->save();
                } else {
                    // Lot asal sudah kedaluwarsa: koin dikembalikan sebagai lot refund baru agar tidak hangus karena pembatalan.
                    PromoLot::create([
                        'user_id' => $b->mentee_id,
                        'source' => 'refund',
                        'amount' => $give,
                        'remaining' => $give,
                        'expires_at' => now()->addDays((int) config('mentlify.session.refund_lot_days')),
                    ]);
                }

                $left -= $give;
            }

            $profile->promo_balance += $promoBack;
            $profile->save();
            $this->tx($profile, 'escrow_kembali', 'promo', $promoBack, $b, 'Refund sesi (promo)');
        }

        $b->refunded_main = $mainBack;
        $b->refunded_promo = $promoBack;
        $b->save();

        return ['main' => $mainBack, 'promo' => $promoBack];
    }

    /**
     * Melepas escrow ke mentor, dipotong komisi platform per jenis koin.
     * Tanpa argumen: seluruh escrow. Dengan argumen: hanya bagian itu (putusan sengketa "distribusi",
     * saat sebagian escrow sudah dikembalikan ke mentee).
     */
    public function settle(Booking $b, ?int $main = null, ?int $promo = null): void
    {
        $pct = (int) config('mentlify.commission_percent');

        $main ??= (int) $b->escrow_main;
        $promo ??= (int) $b->escrow_promo;

        $commissionMain = intdiv($main * $pct, 100);
        $commissionPromo = intdiv($promo * $pct, 100);
        $earnMain = $main - $commissionMain;     // koin utama -> bisa dicairkan
        $earnPromo = $promo - $commissionPromo;  // koin promo -> tidak bisa dicairkan

        DB::table('mentor_profiles')->where('user_id', $b->mentor_id)->update([
            'redeemable_balance' => DB::raw('redeemable_balance + '.$earnMain),
            'non_redeemable_balance' => DB::raw('non_redeemable_balance + '.$earnPromo),
            'completed_sessions' => DB::raw('completed_sessions + 1'),
            'updated_at' => now(),
        ]);

        $mentor = DB::table('mentor_profiles')->where('user_id', $b->mentor_id)->first();
        $after = $mentor->redeemable_balance + $mentor->non_redeemable_balance;

        if ($earnMain > 0) {
            $this->mentorTx($b, 'redeemable', $earnMain, $after - $earnPromo, 'Pendapatan sesi');
        }

        if ($earnPromo > 0) {
            $this->mentorTx($b, 'non_redeemable', $earnPromo, $after, 'Pendapatan sesi (koin promo)');
        }

        $b->commission_main = $commissionMain;
        $b->commission_promo = $commissionPromo;
        $b->earned_redeemable = $earnMain;
        $b->earned_non_redeemable = $earnPromo;
        $b->save();
    }

    private function tx(MenteeProfile $profile, string $type, string $balanceType, int $amount, Booking $b, string $note): void
    {
        WalletTransaction::create([
            'user_id' => $profile->user_id,
            'type' => $type,
            'balance_type' => $balanceType,
            'amount' => $amount,
            'balance_after' => $profile->main_balance + $profile->promo_balance,
            'reference_type' => 'booking',
            'reference_id' => $b->id,
            'note' => $note,
        ]);
    }

    private function mentorTx(Booking $b, string $balanceType, int $amount, int $balanceAfter, string $note): void
    {
        WalletTransaction::create([
            'user_id' => $b->mentor_id,
            'type' => 'pendapatan_sesi',
            'balance_type' => $balanceType,
            'amount' => $amount,
            'balance_after' => $balanceAfter,
            'reference_type' => 'booking',
            'reference_id' => $b->id,
            'note' => $note,
        ]);
    }
}
