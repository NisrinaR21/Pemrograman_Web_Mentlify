<?php

namespace App\Http\Controllers;

use App\Models\Topup;
use App\Services\AuditLogger;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WebhookController extends Controller
{
    /**
     * Webhook pembayaran top-up.
     * Header X-Signature = HMAC-SHA256(isi request mentah, MENTLIFY_WEBHOOK_SECRET), dalam hex.
     * Tanda tangan salah = 401. Kejadian yang sama dikirim ulang = 200 tanpa menambah saldo lagi.
     */
    public function topup(Request $request, WalletService $wallet, AuditLogger $audit): JsonResponse
    {
        $secret = config('mentlify.webhook_secret') ?: (app()->isLocal() || app()->runningUnitTests() ? 'dev-webhook-secret' : null);

        if (! $secret) {
            return response()->json(['message' => 'Webhook belum dikonfigurasi.'], 503);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expected, (string) $request->header('X-Signature', ''))) {
            return response()->json(['message' => 'Tanda tangan tidak valid.'], 401);
        }

        $v = Validator::make($request->json()->all(), [
            'event_id' => ['required', 'string', 'max:100'],
            'order_no' => ['required', 'string', 'max:100'],
            'status' => ['required', 'in:paid,failed,expired'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        if ($v->fails()) {
            return response()->json(['message' => 'Isi webhook tidak valid.', 'errors' => $v->errors()], 422);
        }

        $d = $v->validated();
        $topup = Topup::where('order_no', $d['order_no'])->first();

        if (! $topup) {
            return response()->json(['message' => 'Invoice tidak ditemukan.'], 404);
        }

        // Kejadian yang sama sudah pernah diproses (kirim ulang dari penyedia pembayaran).
        if (Topup::where('gateway_ref', $d['event_id'])->exists() || $topup->status === 'success') {
            return response()->json(['message' => 'Sudah diproses.', 'status' => 'already_processed']);
        }

        if ($d['status'] !== 'paid') {
            if ($topup->status === 'pending') {
                $topup->status = 'expired';
                $topup->save();
            }

            return response()->json(['message' => 'Status diterima.', 'status' => 'ignored']);
        }

        if ((int) $d['amount'] !== (int) $topup->amount_idr) {
            return response()->json(['message' => 'Nominal tidak sesuai dengan invoice.'], 422);
        }

        $result = $wallet->settleTopup($topup->id, null, true, $d['event_id']);

        if ($result === 'success') {
            $audit->record(null, 'topup.dibayar', 'topup', $topup->id, [
                'order_no' => $topup->order_no,
                'amount_idr' => $topup->amount_idr,
                'event_id' => $d['event_id'],
            ]);
        }

        return response()->json([
            'message' => $result === 'success' ? 'Pembayaran diproses.' : 'Sudah diproses.',
            'status' => $result === 'success' ? 'processed' : 'already_processed',
        ]);
    }
}
