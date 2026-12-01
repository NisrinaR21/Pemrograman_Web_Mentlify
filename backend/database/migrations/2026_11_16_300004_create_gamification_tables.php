<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_bank', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mentor_id')->index();
            $table->string('faculty', 20);
            $table->string('topic');
            $table->text('question');
            $table->text('options'); // JSON, 4 pilihan
            $table->unsignedTinyInteger('correct_index'); // 0-3
            $table->text('explanation')->nullable();
            $table->unsignedTinyInteger('xp')->default(10); // 5-20
            $table->timestamps();
            $table->index('faculty');
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('question_id');
            $table->unsignedTinyInteger('selected_index');
            $table->boolean('correct');
            $table->unsignedTinyInteger('xp_awarded')->default(0);
            $table->date('answered_on');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'question_id', 'answered_on']);
            $table->index(['user_id', 'answered_on']);
        });

        // Jejak XP dari misi dan peti poin. Kunci unik membuat klaim tidak bisa dobel.
        Schema::create('xp_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('source'); // misi / peti
            $table->string('ref');    // kode misi, atau tanggal untuk peti
            $table->unsignedSmallInteger('xp');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'source', 'ref']);
        });

        Schema::table('mentee_profiles', function (Blueprint $table) {
            $table->date('last_active_on')->nullable()->after('streak_count');
        });
    }

    public function down(): void
    {
        Schema::table('mentee_profiles', function (Blueprint $table) {
            $table->dropColumn('last_active_on');
        });
        Schema::dropIfExists('xp_events');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('question_bank');
    }
};
