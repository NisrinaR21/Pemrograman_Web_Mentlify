<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabel libur: hari ini tidak dihitung dalam SLA sengketa.
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 120);
            $table->timestamps();
        });

        // Klarifikasi dari mentee/mentor dan permintaan klarifikasi dari admin sengketa.
        Schema::create('dispute_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained('disputes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_role');                    // mentee, mentor, admin_sengketa
            $table->string('kind')->default('klarifikasi');   // klarifikasi, permintaan_klarifikasi
            $table->text('body');
            $table->timestamps();
            $table->index('dispute_id');
        });

        // Pelanggaran mentor: batal kurang dari 6 jam, atau terbukti tidak hadir lewat putusan sengketa.
        Schema::create('mentor_violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('type');                           // batal_mepet, tidak_hadir
            $table->string('note', 300)->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'type']);
            $table->index('mentor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_violations');
        Schema::dropIfExists('dispute_notes');
        Schema::dropIfExists('holidays');
    }
};
