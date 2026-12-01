<?php

namespace App\Http\Controllers;

use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    private const MAX_FAILED_LOGINS = 5;
    private const LOCK_MINUTES = 15;
    private const TOKEN_LIFETIME_MINUTES = 60;

    public function register(Request $request): JsonResponse
    {
        @set_time_limit(90);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email',
    function ($attribute, $value, $fail) {
        $domain = strtolower(substr(strrchr($value, '@'), 1));
        foreach (config('mentlify.allowed_email_domains') as $allowed) {
            if ($domain === $allowed || str_ends_with($domain, '.'.$allowed)) {
                return;
            }
        }
        $fail('Wajib memakai e-mail kampus UMRAH (@umrah.ac.id).');
    },
],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'campus' => ['required', 'string', 'max:255'],
            'role' => ['required', 'in:mentee,mentor'],
        ], [
            'email.regex' => 'Wajib memakai e-mail umrah (umrah.ac.id).',
            'email.unique' => 'E-mail sudah terdaftar.',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'campus' => $data['campus'],
                'role' => $data['role'],
                // Menjadi 'active' setelah e-mail diverifikasi.
                'account_status' => 'pending',
            ]);

            // Mentee langsung punya profil + dompet. Mentor mendapat profil
            // berstatus 'menunggu' (verifikasi admin).
            if ($data['role'] === 'mentor') {
                $user->mentorProfile()->create();
            } else {
                $user->menteeProfile()->create();
            }

            return $user;
        });

      try {
    $verifyUrl = EmailVerification::sendTo($user);
} catch (\Throwable $e) {
    report($e);
    $verifyUrl = null;
}

        return response()->json([
            'message' => 'Registrasi berhasil. Cek e-mail kampusmu untuk verifikasi.',
            'user' => $this->userPayload($user),
            // Hanya muncul di environment local, untuk memudahkan tes tanpa membuka e-mail.
            'dev_verification_url' => app()->isLocal() ? $verifyUrl : null,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if ($user && $user->locked_until && $user->locked_until->isFuture()) {
            return $this->lockedResponse($user);
        }

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            if ($user) {
                $user->failed_login_count++;

                if ($user->failed_login_count >= self::MAX_FAILED_LOGINS) {
                    $user->locked_until = now()->addMinutes(self::LOCK_MINUTES);
                    $user->failed_login_count = 0;
                }

                $user->save();

                if ($user->locked_until && $user->locked_until->isFuture()) {
                    return $this->lockedResponse($user);
                }
            }

            return response()->json(['message' => 'E-mail atau kata sandi salah.'], 401);
        }

        if ($user->account_status !== 'active') {
            $messages = [
                'pending' => 'Akun belum diaktifkan. Verifikasi e-mail kamu dulu.',
                'suspended' => 'Akun sedang ditangguhkan.',
                'blocked' => 'Akun diblokir.',
            ];

            return response()->json([
                'message' => $messages[$user->account_status] ?? 'Akun tidak dapat digunakan.',
            ], 403);
        }

        $user->failed_login_count = 0;
        $user->locked_until = null;
        $user->save();

        $token = $user->createToken(
            'mentlify',
            ['*'],
            now()->addMinutes(self::TOKEN_LIFETIME_MINUTES)
        )->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        $profile = match ($user->role) {
            'mentor' => $user->mentorProfile?->load('topics'),
            'mentee' => $user->menteeProfile?->load('topics'),
            default => null,
        };

        return response()->json([
            'user' => $this->userPayload($user),
            'profile' => $profile,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout berhasil.']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'campus' => $user->campus,
            'prodi' => $user->prodi,
            'avatar_id' => $user->avatar_id,
            'account_status' => $user->account_status,
        ];
    }

    private function lockedResponse(User $user): JsonResponse
    {
        return response()->json([
            'message' => 'Akun terkunci sementara karena terlalu banyak percobaan login. Coba lagi nanti.',
            'locked_until' => $user->locked_until,
        ], 423);
    }
}
