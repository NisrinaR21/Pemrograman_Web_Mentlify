<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Langkah 19: hapus akun sendiri dan peninjauan akun oleh admin. */
class AccountService
{
    private const ACTIVE_BOOKING = ['menunggu', 'dikonfirmasi', 'berlangsung', 'sengketa'];

    public function __construct(private AuditLogger $audit)
    {
    }

    /**
     * Hapus akun = anonimisasi. Baris tetap ada karena booking, sengketa, dan AuditLog masih merujuknya.
     * Ditolak kalau masih ada sesi aktif atau payout berjalan. Saldo yang tersisa hangus dan harus diakui.
     */
    public function deleteOwn(User $user, string $password, bool $acknowledgeLoss): void
    {
        if ($user->role !== 'mentee' && $user->role !== 'mentor') {
            throw new BookingException('Akun admin dikelola oleh super admin, tidak bisa dihapus sendiri.', 403, 'akun_admin');
        }

        if (! Hash::check($password, $user->password)) {
            throw new BookingException('Kata sandi salah.', 422, 'password_salah');
        }

        DB::transaction(function () use ($user, $acknowledgeLoss) {
            $id = (int) $user->id;

            $active = DB::table('bookings')
                ->where(fn ($q) => $q->where('mentee_id', $id)->orWhere('mentor_id', $id))
                ->whereIn('status', self::ACTIVE_BOOKING)->count();

            if ($active > 0) {
                throw new BookingException('Masih ada '.$active.' sesi yang berjalan. Selesaikan atau batalkan dulu sebelum menghapus akun.', 409, 'booking_aktif');
            }

            if (DB::table('payouts')->where('mentor_id', $id)->where('status', 'menunggu')->exists()) {
                throw new BookingException('Masih ada payout yang menunggu diproses.', 409, 'payout_berjalan');
            }

            $mentee = DB::table('mentee_profiles')->where('user_id', $id)->first();
            $mentor = DB::table('mentor_profiles')->where('user_id', $id)->first();
            $left = (int) ($mentee->main_balance ?? 0) + (int) ($mentee->promo_balance ?? 0)
                + (int) ($mentor->redeemable_balance ?? 0) + (int) ($mentor->non_redeemable_balance ?? 0);

            if ($left > 0 && ! $acknowledgeLoss) {
                throw new BookingException('Masih ada '.$left.' koin di akunmu. Cairkan dulu, atau kirim acknowledge_balance_loss=true untuk menghanguskannya.', 409, 'saldo_tersisa');
            }

            if ($mentee) {
                DB::table('mentee_profiles')->where('user_id', $id)->update(['main_balance' => 0, 'promo_balance' => 0, 'updated_at' => now()]);
                DB::table('mentee_topic')->where('mentee_id', $id)->delete();
                DB::table('promo_lots')->where('user_id', $id)->delete();

                if (Schema::hasTable('mentee_availabilities')) {
                    $col = Schema::hasColumn('mentee_availabilities', 'mentee_id') ? 'mentee_id' : 'user_id';
                    DB::table('mentee_availabilities')->where($col, $id)->delete();
                }
            }

            if ($mentor) {
                DB::table('mentor_profiles')->where('user_id', $id)->update(['redeemable_balance' => 0, 'non_redeemable_balance' => 0, 'updated_at' => now()]);
                DB::table('mentor_topic')->where('mentor_id', $id)->delete();
                // Tanpa jadwal, mentor tidak muncul lagi di pencarian dan tidak bisa dipesan.
                DB::table('availabilities')->where('mentor_id', $id)->delete();
            }

            DB::table('app_notifications')->where('user_id', $id)->delete();
            $user->tokens()->delete();

            $this->audit->record($user, 'akun.dihapus', 'user', $id, ['role' => $user->role]);

            $user->name = 'Pengguna Terhapus';
            $user->email = 'terhapus+'.$id.'@mentlify.invalid';
            $user->campus = null;
            $user->password = Str::random(48);
            $user->account_status = 'deleted';
            $user->save();
        });
    }

    /**
     * Admin menangguhkan, memblokir, atau mengaktifkan kembali akun.
     * - suspended / kembali dari suspended: admin_verifikator atau super_admin
     * - blocked / kembali dari blocked: hanya super_admin
     * - akun admin tidak bisa diubah lewat sini, dan admin tidak bisa mengubah dirinya sendiri
     *
     * @return array{user: User, from: string, active_bookings: int}
     */
    public function setStatus(User $admin, int $userId, string $status, ?string $reason): array
    {
        return DB::transaction(function () use ($admin, $userId, $status, $reason) {
            $u = User::lockForUpdate()->find($userId);

            if (! $u) {
                throw new BookingException('Pengguna tidak ditemukan.', 404, 'tidak_ada');
            }

            if ((int) $u->id === (int) $admin->id) {
                throw new BookingException('Kamu tidak bisa mengubah status akunmu sendiri.', 403, 'diri_sendiri');
            }

            if (! in_array($u->role, ['mentee', 'mentor'], true)) {
                throw new BookingException('Akun admin dikelola lewat seeder atau super admin, bukan lewat peninjauan akun.', 403, 'akun_admin');
            }

            $from = (string) $u->account_status;

            if (in_array($from, ['pending', 'deleted'], true)) {
                throw new BookingException('Akun berstatus '.$from.' tidak bisa diubah di sini.', 409, 'status_tidak_bisa_diubah');
            }

            if ($from === $status) {
                throw new BookingException('Akun sudah berstatus '.$status.'.', 409, 'status_sama');
            }

            $isSuper = $admin->role === 'super_admin';

            if (($status === 'blocked' || $from === 'blocked') && ! $isSuper) {
                throw new BookingException('Hanya super admin yang bisa memblokir atau membuka blokir akun.', 403, 'butuh_super_admin');
            }

            if (in_array($status, ['suspended', 'blocked'], true) && ($reason === null || mb_strlen(trim($reason)) < 5)) {
                throw new BookingException('Alasan wajib diisi (minimal 5 karakter).', 422, 'alasan_wajib');
            }

            $u->account_status = $status;
            $u->save();

            if ($status !== 'active') {
                $u->tokens()->delete();
            }

            $active = DB::table('bookings')
                ->where(fn ($q) => $q->where('mentee_id', $u->id)->orWhere('mentor_id', $u->id))
                ->whereIn('status', self::ACTIVE_BOOKING)->count();

            $this->audit->record($admin, 'akun.status', 'user', (int) $u->id, [
                'from' => $from,
                'to' => $status,
                'reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
                'active_bookings' => $active,
            ]);

            return ['user' => $u, 'from' => $from, 'active_bookings' => $active];
        });
    }
}
