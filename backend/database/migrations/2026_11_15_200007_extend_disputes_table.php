<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disputes', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->timestamp('reminder_due_at')->nullable();   // hari kerja ke-2
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('resolution')->nullable();           // refund_penuh, distribusi, tolak
            $table->unsignedTinyInteger('mentee_percent')->nullable();
            $table->text('resolution_note')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
        });

        // Sengketa otomatis dari langkah 12 belum punya batas SLA. Isi perkiraan 3 hari kerja (tanpa tabel libur).
        foreach (DB::table('disputes')->whereNull('sla_due_at')->get() as $row) {
            $opened = Carbon::parse($row->created_at, 'UTC');

            DB::table('disputes')->where('id', $row->id)->update([
                'sla_due_at' => $opened->copy()->addWeekdays(3),
                'reminder_due_at' => $opened->copy()->addWeekdays(2),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('disputes', function (Blueprint $table) {
            $table->dropColumn([
                'description', 'reminder_due_at', 'reminded_at', 'assigned_to', 'reviewed_at',
                'resolution', 'mentee_percent', 'resolution_note', 'resolved_by', 'resolved_at',
            ]);
        });
    }
};
