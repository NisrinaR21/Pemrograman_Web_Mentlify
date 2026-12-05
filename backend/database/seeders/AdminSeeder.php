<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $admins = [
            ['name' => 'Mentor Verifier',      'email' => 'verifikator@umrah.ac.id', 'role' => 'admin_verifikator'],
            ['name' => 'Trust & Safety Admin', 'email' => 'sengketa@umrah.ac.id',    'role' => 'admin_sengketa'],
            ['name' => 'Finance Admin',        'email' => 'keuangan@umrah.ac.id',    'role' => 'admin_keuangan'],
            ['name' => 'System Administrator', 'email' => 'superadmin@umrah.ac.id',  'role' => 'super_admin'],
        ];

        foreach ($admins as $a) {
            $user = User::where('role', $a['role'])->first() ?? User::firstOrNew(['email' => $a['email']]);
            $user->email = $a['email'];
            $user->name = $a['name'];
            $user->password = 'AdminPassw0rd';
            $user->campus = 'UMRAH';

            $user->role = $a['role'];
            $user->account_status = 'active';
            $user->email_verified_at = now();
            $user->failed_login_count = 0;
            $user->locked_until = null;
            $user->save();
        }
    }
}
