<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Notifikasi di dalam aplikasi (langkah 18). Gagal mengirim notifikasi tidak boleh
 * membatalkan transaksi utama, jadi semua error ditelan dan dilaporkan ke log.
 */
class NotificationService
{
    public function send(?int $userId, string $type, string $title, string $body, array $data = []): void
    {
        if (! $userId) {
            return;
        }

        try {
            DB::table('app_notifications')->insert([
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data ? json_encode($data) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Kirim ke semua akun aktif dengan peran tertentu (misalnya admin_sengketa). */
    public function sendToRole(string $role, string $type, string $title, string $body, array $data = []): void
    {
        try {
            $ids = DB::table('users')->where('role', $role)->where('account_status', 'active')->pluck('id');
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        foreach ($ids as $id) {
            $this->send((int) $id, $type, $title, $body, $data);
        }
    }
}
