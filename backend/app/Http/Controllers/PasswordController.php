<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PasswordResetNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** Langkah 19: lupa kata sandi. Respons forgot selalu sama supaya e-mail terdaftar tidak bisa ditebak. */
class PasswordController extends Controller
{
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', $data['email'])->first();
        $token = null;

        if ($user && in_array($user->account_status, ['active', 'pending'], true)) {
            $token = Password::createToken($user);

            try {
                $user->notify(new PasswordResetNotification($token, $user->email));
            } catch (\Throwable $e) {
                // Gagal kirim e-mail tidak boleh membocorkan apakah akun ada.
                report($e);
            }
        }

        return response()->json([
            'message' => 'Kalau e-mail itu terdaftar, tautan atur ulang kata sandi sudah dikirim.',
            // Hanya di environment local, untuk tes tanpa membuka e-mail.
            'dev_reset_token' => app()->isLocal() ? $token : null,
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password) {
                $user->password = $password;
                $user->failed_login_count = 0;
                $user->locked_until = null;
                $user->save();

                // Semua sesi lama dicabut setelah kata sandi diganti.
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'Tautan tidak valid atau sudah kedaluwarsa. Minta tautan baru.'], 422);
        }

        return response()->json(['message' => 'Kata sandi diganti. Silakan login dengan kata sandi baru.']);
    }
}
