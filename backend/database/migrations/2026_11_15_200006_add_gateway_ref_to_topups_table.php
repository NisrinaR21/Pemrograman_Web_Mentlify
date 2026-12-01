<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topups', function (Blueprint $table) {
            // ID kejadian dari penyedia pembayaran (webhook). Unik supaya kejadian yang sama tidak diproses dua kali.
            $table->string('gateway_ref', 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('topups', function (Blueprint $table) {
            $table->dropUnique(['gateway_ref']);
            $table->dropColumn('gateway_ref');
        });
    }
};
