<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Akun admin awal untuk pengembangan.
 * GANTI password ini sebelum dipakai di server sungguhan.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $admins = [
            ['name' => 'Admin Verifikator', 'email' => 'verifikator@umrah.ac.id', 'role' => 'admin_verifikator'],
            ['name' => 'Admin Sengketa',    'email' => 'sengketa@umrah.ac.id',    'role' => 'admin_sengketa'],
            ['name' => 'Admin Keuangan',    'email' => 'keuangan@umrah.ac.id',    'role' => 'admin_keuangan'],
            ['name' => 'Super Admin',       'email' => 'superadmin@umrah.ac.id',  'role' => 'super_admin'],
        ];

        foreach ($admins as $a) {
            $user = User::where('role', $a['role'])->first() ?? User::firstOrNew(['email' => $a['email']]);
            $user->email = $a['email'];
            $user->name = $a['name'];
            $user->password = 'AdminPassw0rd';
            $user->campus = 'UMRAH';
            // Kolom ini tidak fillable, jadi diisi langsung.
            $user->role = $a['role'];
            $user->account_status = 'active';
            $user->email_verified_at = now();
            $user->failed_login_count = 0;
            $user->locked_until = null;
            $user->save();
        }
    }
}
