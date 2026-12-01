<?php

namespace App\Http\Controllers;

use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmailVerificationController extends Controller
{
    public function verify(string $token): RedirectResponse
    {
        // Tautan di e-mail dibuka langsung di browser, jadi hasilnya berupa
        // redirect ke halaman login frontend (bukan JSON mentah).
        $loginUrl = rtrim(config('mentlify.frontend_url'), '/').'/login';

        $record = EmailVerification::where('token_hash', hash('sha256', $token))->first();

        if (! $record || $record->used_at || $record->expires_at->isPast()) {
            return redirect()->away($loginUrl.'?verified=0');
        }

        $user = $record->user;

        DB::transaction(function () use ($record, $user) {
            $record->update(['used_at' => now()]);

            $user->forceFill(['email_verified_at' => now()]);

            // Hanya akun 'pending' yang diaktifkan; akun ditangguhkan/diblokir tidak.
            if ($user->account_status === 'pending') {
                $user->account_status = 'active';
            }

            $user->save();
        });

        return redirect()->away($loginUrl.'?verified=1');
    }

    public function resend(Request $request): JsonResponse
    {
        @set_time_limit(90);

        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', $data['email'])
            ->where('account_status', 'pending')
            ->first();

        $url = $user ? EmailVerification::sendTo($user) : null;

        // Pesan sama untuk semua kasus agar tidak membocorkan e-mail yang terdaftar.
        return response()->json([
            'message' => 'Jika e-mail terdaftar dan belum diverifikasi, tautan baru sudah dikirim.',
            'dev_verification_url' => app()->isLocal() ? $url : null,
        ]);
    }
}