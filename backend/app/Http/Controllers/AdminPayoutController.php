<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesRuleErrors;
use App\Services\PayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin keuangan. Melihat: admin_keuangan dan super_admin. Membayar atau menolak: hanya admin_keuangan
 * (akun yang menyetujui payout tidak boleh memutus sengketa).
 */
class AdminPayoutController extends Controller
{
    use HandlesRuleErrors;

    public function __construct(private PayoutService $payouts)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'in:menunggu,dibayar,ditolak']]);

        $q = DB::table('payouts')
            ->orderByRaw("CASE WHEN status = 'menunggu' THEN 0 ELSE 1 END")
            ->orderBy('id');

        if (! empty($data['status'])) {
            $q->where('status', $data['status']);
        }

        $page = $q->paginate(20);
        $names = DB::table('users')->whereIn('id', collect($page->items())->pluck('mentor_id')->unique())->pluck('name', 'id');

        return response()->json([
            'data' => collect($page->items())->map(fn ($p) => $this->payouts->present($p) + ['mentor_name' => $names[$p->mentor_id] ?? null])->values(),
            'meta' => $this->pageMeta($page),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $p = DB::table('payouts')->find($id);

        if (! $p) {
            return response()->json(['message' => 'Payout tidak ditemukan.'], 404);
        }

        return response()->json([
            'payout' => $this->payouts->present($p) + ['mentor_name' => DB::table('users')->where('id', $p->mentor_id)->value('name')],
        ]);
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['transfer_ref' => ['required', 'string', 'max:100']]);

        return $this->run(fn () => response()->json([
            'message' => 'Payout ditandai sudah ditransfer.',
            'payout' => $this->payouts->present($this->payouts->pay($request->user(), $id, $data['transfer_ref'])),
        ]));
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->run(fn () => response()->json([
            'message' => 'Payout ditolak dan koin dikembalikan ke mentor.',
            'payout' => $this->payouts->present($this->payouts->reject($request->user(), $id, $data['note'])),
        ]));
    }

    /**
     * Ringkasan keuangan platform: komisi sesi, koin yang tidak dikembalikan saat mentee membatalkan,
     * biaya administrasi payout, dan antrean payout. Semua dihitung dari data yang sudah tercatat.
     */
    public function summary(): JsonResponse
    {
        $kurs = (int) config('mentlify.kurs_per_koin');

        $commission = DB::table('bookings')
            ->selectRaw('COALESCE(SUM(commission_main), 0) AS main, COALESCE(SUM(commission_promo), 0) AS promo')->first();

        $forfeit = DB::table('bookings')->where('status', 'dibatalkan_mentee')
            ->selectRaw('COALESCE(SUM(escrow_main - COALESCE(refunded_main, 0)), 0) AS main, COALESCE(SUM(escrow_promo - COALESCE(refunded_promo, 0)), 0) AS promo')->first();

        $paid = DB::table('payouts')->where('status', 'dibayar')
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(coins), 0) AS coins, COALESCE(SUM(fee_idr), 0) AS fee_idr, COALESCE(SUM(net_idr), 0) AS net_idr')->first();

        $pending = DB::table('payouts')->where('status', 'menunggu')
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(coins), 0) AS coins, COALESCE(SUM(net_idr), 0) AS net_idr')->first();

        return response()->json([
            'idr_per_coin' => $kurs,
            'session_commission' => [
                'main_coins' => (int) $commission->main,
                'promo_coins' => (int) $commission->promo,
                'main_idr' => (int) $commission->main * $kurs,
            ],
            'cancellation_forfeit' => [
                'main_coins' => (int) $forfeit->main,
                'promo_coins' => (int) $forfeit->promo,
                'main_idr' => (int) $forfeit->main * $kurs,
            ],
            'payout_fee' => ['paid_count' => (int) $paid->n, 'fee_idr' => (int) $paid->fee_idr],
            'payouts_paid' => ['count' => (int) $paid->n, 'coins' => (int) $paid->coins, 'net_idr' => (int) $paid->net_idr],
            'payouts_pending' => ['count' => (int) $pending->n, 'coins' => (int) $pending->coins, 'net_idr' => (int) $pending->net_idr],
        ]);
    }
}
