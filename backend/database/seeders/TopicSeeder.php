<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TopicSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $topics = [
            ['Pemrograman Web', 'Teknologi'],
            ['Frontend', 'Teknologi'],
            ['Basis Data', 'Teknologi'],
            ['Algoritma', 'Teknologi'],
            ['Analisis Data', 'Data'],
            ['Statistik', 'Data'],
            ['UI/UX', 'Desain'],
            ['Product Design', 'Desain'],
            ['Metodologi Penelitian', 'Penelitian'],
            ['Penulisan Akademik', 'Penelitian'],
        ];

        DB::table('topics')->insertOrIgnore(
            array_map(fn ($t) => [
                'name' => $t[0],
                'category' => $t[1],
                'created_at' => $now,
                'updated_at' => $now,
            ], $topics)
        );
    }
}
