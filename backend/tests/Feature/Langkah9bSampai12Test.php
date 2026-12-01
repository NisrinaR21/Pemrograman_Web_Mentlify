<?php

namespace Tests\Feature;

use App\Models\Availability;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\MentorProfile;
use App\Models\Topic;
use App\Models\Topic as TopicModel;
use App\Models\User;
use App\Models\PromoLot;
use App\Services\AuditLogger;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Langkah9bSampai12Test extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role, bool $wallet = true): User
    {
        $u = new User();
        $u->name = ucfirst(explode('@', $email)[0]);
        $u->email = $email;
        $u->password = 'Passw0rdA';
        $u->campus = 'UMRAH';
        $u->role = $role;
        $u->account_status = 'active';
        $u->email_verified_at = now();
        $u->save();

        if ($wallet) {
            $u->menteeProfile()->firstOrCreate([]);
        }

        return $u;
    }

    private function mentor(string $email = 'mentor@umrah.ac.id', int $rate = 20, ?string $tz = 'WIB'): User
    {
        $u = $this->user($email, 'mentor');
        $p = new MentorProfile();
        $p->user_id = $u->id;
        $p->mentor_type = 'mahasiswa';
        $p->verification_status = 'disetujui';
        $p->rate_per_session = $rate;
        $p->save();

        $topic = Topic::firstOrCreate(['name' => 'Frontend'], ['category' => 'Frontend']);
        $p->topics()->sync([$topic->id]);

        // Setiap hari 00:00-24:00 supaya slot selalu ada, apa pun waktu tes dijalankan.
        foreach (range(1, 7) as $d) {
            Availability::create(['mentor_id' => $u->id, 'day_of_week' => $d, 'start_time' => '00:00:00', 'end_time' => '24:00:00', 'timezone' => $tz]);
        }

        return $u;
    }

    private function fund(User $u, int $main, int $promo = 0, int $promoDays = 30): void
    {
        $mp = $u->menteeProfile;
        $mp->main_balance = $main;
        $mp->promo_balance = $promo;
        $mp->save();

        if ($promo > 0) {
            PromoLot::create(['user_id' => $u->id, 'source' => 'bonus_promo', 'amount' => $promo, 'remaining' => $promo, 'expires_at' => now()->addDays($promoDays)]);
        }
    }

    private function slot(User $mentor, int $i = 0): string
    {
        Sanctum::actingAs($this->user('lihat'.uniqid().'@umrah.ac.id', 'mentee'));
        $res = $this->getJson('/api/mentors/'.$mentor->id)->assertOk();

        return $res->json('mentor.next_slots')[$i];
    }

    private function book(User $mentee, User $mentor, ?string $slot = null)
    {
        $slot ??= $this->slot($mentor);
        Sanctum::actingAs($mentee);

        return $this->postJson('/api/bookings', ['mentor_id' => $mentor->id, 'start_at' => $slot]);
    }

    private function sign(array $body, string $secret = 'dev-webhook-secret'): array
    {
        $raw = json_encode($body);

        return [$raw, hash_hmac('sha256', $raw, $secret)];
    }

    // ------------------------------------------------------------------ 9b

    public function test_webhook_topup_tanda_tangan_salah_401_dan_idempoten(): void
    {
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        Sanctum::actingAs($mentee);
        $topup = $this->postJson('/api/wallet/topups', ['package_id' => 'P50'])->assertCreated()->json('topup');

        $body = ['event_id' => 'evt-1', 'order_no' => $topup['order_no'], 'status' => 'paid', 'amount' => 50000];
        [$raw, $sig] = $this->sign($body);

        // Tanda tangan salah
        $this->call('POST', '/api/webhooks/topup', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'salah'], $raw)->assertStatus(401);
        $this->call('POST', '/api/webhooks/topup', [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw)->assertStatus(401);
        $this->assertSame(0, $mentee->menteeProfile()->first()->main_balance);

        // Benar
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sig];
        $this->call('POST', '/api/webhooks/topup', [], [], [], $server, $raw)->assertOk()->assertJsonPath('status', 'processed');

        // Kirim ulang (kejadian sama) tidak menambah saldo
        $this->call('POST', '/api/webhooks/topup', [], [], [], $server, $raw)->assertOk()->assertJsonPath('status', 'already_processed');

        $p = $mentee->menteeProfile()->first();
        $this->assertSame(50, $p->main_balance);
        $this->assertSame(5, $p->promo_balance);

        // Event id berbeda tapi invoice sama: tetap tidak dobel
        [$raw2, $sig2] = $this->sign(['event_id' => 'evt-2'] + $body);
        $this->call('POST', '/api/webhooks/topup', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sig2], $raw2)->assertOk();
        $this->assertSame(50, $mentee->menteeProfile()->first()->main_balance);

        $this->assertDatabaseHas('audit_logs', ['action' => 'topup.dibayar']);
    }

    public function test_webhook_nominal_salah_ditolak(): void
    {
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        Sanctum::actingAs($mentee);
        $topup = $this->postJson('/api/wallet/topups', ['package_id' => 'P50'])->json('topup');

        [$raw, $sig] = $this->sign(['event_id' => 'evt-x', 'order_no' => $topup['order_no'], 'status' => 'paid', 'amount' => 1000]);
        $this->call('POST', '/api/webhooks/topup', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sig], $raw)->assertStatus(422);
        $this->assertSame(0, $mentee->menteeProfile()->first()->main_balance);
    }

    public function test_audit_log_rantai_hash_dan_append_only(): void
    {
        $audit = app(AuditLogger::class);
        $admin = $this->user('v@mentlify.test', 'admin_verifikator', false);
        $audit->record($admin, 'a', 'x', 1, ['k' => 1]);
        $audit->record($admin, 'b', 'x', 2, ['k' => 2]);
        $audit->record(null, 'c');

        $this->assertSame(['valid' => true, 'checked' => 3, 'broken_at' => null], $audit->verify());

        // Model menolak ubah/hapus
        $row = AuditLog::first();
        $this->expectException(\LogicException::class);
        $row->update(['action' => 'z']);
    }

    public function test_audit_log_database_menolak_update_delete_dan_verify_menangkap_rusak(): void
    {
        $audit = app(AuditLogger::class);
        $audit->record(null, 'a');
        $audit->record(null, 'b');

        $threw = false;
        try {
            DB::table('audit_logs')->where('id', 1)->update(['action' => 'palsu']);
        } catch (\Throwable) {
            $threw = true;
        }
        $this->assertTrue($threw, 'UPDATE harus ditolak trigger');

        $threw = false;
        try {
            DB::table('audit_logs')->where('id', 1)->delete();
        } catch (\Throwable) {
            $threw = true;
        }
        $this->assertTrue($threw, 'DELETE harus ditolak trigger');

        // Simulasi pemalsuan: matikan trigger, ubah baris, verify harus menunjuk baris rusak.
        DB::unprepared('DROP TRIGGER audit_logs_no_update');
        DB::table('audit_logs')->where('id', 1)->update(['action' => 'palsu']);
        $r = $audit->verify();
        $this->assertFalse($r['valid']);
        $this->assertSame(1, $r['broken_at']);
    }

    public function test_peran_admin_dan_audit_persetujuan(): void
    {
        $this->seed(\Database\Seeders\AdminSeeder::class);
        foreach (['admin_verifikator', 'admin_sengketa', 'admin_keuangan', 'super_admin'] as $role) {
            $this->assertSame(1, User::where('role', $role)->count(), $role);
        }

        // Admin sengketa/keuangan tidak boleh membuka antrean verifikasi
        Sanctum::actingAs(User::where('role', 'admin_keuangan')->first());
        $this->getJson('/api/admin/verifications')->assertForbidden();
        Sanctum::actingAs(User::where('role', 'admin_sengketa')->first());
        $this->getJson('/api/admin/verifications')->assertForbidden();

        // Verifikator tidak boleh melihat audit log
        Sanctum::actingAs(User::where('role', 'admin_verifikator')->first());
        $this->getJson('/api/admin/audit-logs')->assertForbidden();
    }

    public function test_setujui_tolak_tercatat_di_audit_dan_super_admin_buka_kembali(): void
    {
        $this->seed(\Database\Seeders\AdminSeeder::class);
        $m = $this->user('calon@umrah.ac.id', 'mentor', false);
        $p = new MentorProfile();
        $p->user_id = $m->id;
        $p->verification_status = 'ditolak';
        $p->submission_count = 3;
        $p->save();

        $sub = DB::table('verification_submissions')->insertGetId([
            'mentor_id' => $m->id, 'document_type' => 'ktm', 'document_path' => 'x.png', 'status' => 'menunggu', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $verif = User::where('role', 'admin_verifikator')->first();
        Sanctum::actingAs($verif);
        $this->postJson("/api/admin/verifications/$sub/reject", ['review_note' => 'dokumen buram sekali'])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'verifikasi.tolak', 'target_id' => $sub, 'actor_id' => $verif->id]);

        // Verifikator tidak bisa membuka kembali
        $this->postJson("/api/admin/mentors/{$m->id}/reopen-verification", ['reason' => 'kasihan mentornya'])->assertForbidden();

        $super = User::where('role', 'super_admin')->first();
        Sanctum::actingAs($super);
        $this->postJson("/api/admin/mentors/{$m->id}/reopen-verification", ['reason' => 'x'])->assertStatus(422);
        $this->postJson("/api/admin/mentors/{$m->id}/reopen-verification", ['reason' => 'dokumen baru sudah diperbaiki'])->assertOk();
        $this->assertSame(0, $p->fresh()->submission_count);
        $this->postJson("/api/admin/mentors/{$m->id}/reopen-verification", ['reason' => 'dokumen baru sudah diperbaiki'])->assertStatus(409);

        $this->getJson('/api/admin/audit-logs/verify')->assertOk()->assertJsonPath('valid', true);
        $this->assertGreaterThanOrEqual(2, count($this->getJson('/api/admin/audit-logs')->json('data')));
    }

    public function test_mentor_disetujui_otomatis_dapat_profil_mentee(): void
    {
        $this->seed(\Database\Seeders\AdminSeeder::class);
        $m = $this->user('calon2@umrah.ac.id', 'mentor', false);
        $p = new MentorProfile();
        $p->user_id = $m->id;
        $p->save();
        $sub = DB::table('verification_submissions')->insertGetId([
            'mentor_id' => $m->id, 'document_type' => 'ktm', 'document_path' => 'x.png', 'status' => 'menunggu', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertFalse($m->menteeProfile()->exists());
        Sanctum::actingAs(User::where('role', 'admin_verifikator')->first());
        $this->postJson("/api/admin/verifications/$sub/approve")->assertOk();
        $this->assertTrue($m->menteeProfile()->exists());
    }

    // ------------------------------------------------------------------ 9c

    public function test_blokir_tanggal_menghilangkan_slot(): void
    {
        $mentor = $this->mentor();
        Sanctum::actingAs($this->user('lihat@umrah.ac.id', 'mentee'));
        $before = $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.available_slots_count');
        $first = $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.next_slots.0');
        $date = \Carbon\Carbon::parse($first)->setTimezone('Asia/Jakarta')->toDateString();

        Sanctum::actingAs($mentor);
        $this->postJson('/api/mentor/date-blocks', ['date' => '2020-01-01'])->assertStatus(422); // masa lalu
        $id = $this->postJson('/api/mentor/date-blocks', ['date' => $date, 'reason' => 'ujian'])->assertCreated()->json('date_block.id');
        $this->postJson('/api/mentor/date-blocks', ['date' => $date])->assertStatus(422); // dobel

        Sanctum::actingAs($this->user('lihat2@umrah.ac.id', 'mentee'));
        $after = $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.available_slots_count');
        $this->assertLessThan($before, $after);
        foreach ($this->getJson('/api/mentors/'.$mentor->id)->json('mentor.next_slots') as $s) {
            $this->assertNotSame($date, \Carbon\Carbon::parse($s)->setTimezone('Asia/Jakarta')->toDateString());
        }

        // Mentee tidak bisa memblokir tanggal mentor
        $this->postJson('/api/mentor/date-blocks', ['date' => $date])->assertForbidden();

        // Hapus blokir mengembalikan slot
        Sanctum::actingAs($mentor);
        $this->deleteJson("/api/mentor/date-blocks/$id")->assertOk();
        Sanctum::actingAs($this->user('lihat3@umrah.ac.id', 'mentee'));
        $this->assertSame($before, $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.available_slots_count'));
    }

    public function test_jadwal_luang_mentee_mempengaruhi_skor(): void
    {
        $mentor = $this->mentor();
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        Sanctum::actingAs($mentee);
        $netral = $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.match');

        // Jadwal luang yang tidak bersinggungan sama sekali dengan slot mentor: tidak ada irisan.
        // Mentor tersedia setiap hari 00:00-24:00 WIB, jadi mentee pakai WIT agar bergeser tidak relevan;
        // yang diuji adalah jadwal luang 1 jam saja => irisan kecil => skor turun.
        $this->postJson('/api/me/availabilities', ['day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '11:00', 'timezone' => 'WIB'])->assertCreated();
        $this->postJson('/api/me/availabilities', ['day_of_week' => 1, 'start_time' => '10:30', 'end_time' => '12:00', 'timezone' => 'WIB'])->assertStatus(422); // menit != 00
        $this->postJson('/api/me/availabilities', ['day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '12:00', 'timezone' => 'WIB'])->assertStatus(422); // bertumpuk
        $this->postJson('/api/me/availabilities', ['day_of_week' => 2, 'start_time' => '10:00', 'end_time' => '12:00', 'timezone' => 'WITA'])->assertStatus(422); // zona beda

        $sempit = $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.match');
        $this->assertLessThan($netral, $sempit);

        $id = $this->getJson('/api/me/availabilities')->json('0.id');
        $this->deleteJson("/api/me/availabilities/$id")->assertOk();
        $this->assertSame($netral, $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.match'));

        // Mentor tanpa profil mentee tidak boleh
        $m2 = $this->user('m2@umrah.ac.id', 'mentor', false);
        Sanctum::actingAs($m2);
        $this->getJson('/api/me/availabilities')->assertForbidden();
    }

    // ------------------------------------------------------------------ 10

    public function test_booking_menahan_koin_promo_dulu_urut_fefo(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, main: 100, promo: 8, promoDays: 10);
        // lot kedua lebih lama kedaluwarsanya
        PromoLot::create(['user_id' => $mentee->id, 'source' => 'bonus_promo', 'amount' => 5, 'remaining' => 5, 'expires_at' => now()->addDays(60)]);
        $mentee->menteeProfile()->first()->forceFill(['promo_balance' => 13])->save();

        $res = $this->book($mentee, $mentor)->assertCreated();
        $this->assertSame('menunggu', $res->json('booking.status'));
        $this->assertSame(13, $res->json('booking.escrow.promo'));
        $this->assertSame(7, $res->json('booking.escrow.main'));

        $p = $mentee->menteeProfile()->first();
        $this->assertSame(0, $p->promo_balance);
        $this->assertSame(93, $p->main_balance);
        $this->assertSame([0, 0], PromoLot::where('user_id', $mentee->id)->orderBy('expires_at')->pluck('remaining')->all());
        $this->assertSame(2, DB::table('wallet_transactions')->where('user_id', $mentee->id)->where('type', 'escrow_tahan')->count());
    }

    public function test_booking_aturan_penolakan(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $slot = $this->slot($mentor);

        // saldo kurang
        $this->fund($mentee, 5);
        $this->book($mentee, $mentor, $slot)->assertStatus(422)->assertJsonPath('code', 'saldo_kurang');
        $this->fund($mentee, 100);

        // diri sendiri
        $this->fund($mentor, 100);
        $this->book($mentor, $mentor, $slot)->assertStatus(422)->assertJsonPath('code', 'pesan_diri_sendiri');

        // kurang dari 3 jam
        $soon = now()->addHour()->startOfHour()->utc()->format('Y-m-d\TH:i:s\Z');
        $this->book($mentee, $mentor, $soon)->assertStatus(409)->assertJsonPath('code', 'slot_tidak_tersedia');
        // di luar horizon 14 hari
        $far = now()->addDays(20)->startOfHour()->utc()->format('Y-m-d\TH:i:s\Z');
        $this->book($mentee, $mentor, $far)->assertStatus(409);
        // menit bukan 00
        $odd = \Carbon\Carbon::parse($slot)->addMinutes(30)->format('Y-m-d\TH:i:s\Z');
        $this->book($mentee, $mentor, $odd)->assertStatus(409);

        // mentor yang belum disetujui
        $pending = $this->mentor('pending@umrah.ac.id');
        MentorProfile::find($pending->id)->forceFill(['verification_status' => 'menunggu'])->save();
        $this->book($mentee, $pending, $slot)->assertStatus(404);

        // topik yang tidak diajarkan
        $other = Topic::firstOrCreate(['name' => 'Statistik'], ['category' => 'Data']);
        Sanctum::actingAs($mentee);
        $this->postJson('/api/bookings', ['mentor_id' => $mentor->id, 'start_at' => $slot, 'topic_id' => $other->id])->assertStatus(422)->assertJsonPath('code', 'topik_tidak_cocok');

        // sukses, lalu slot yang sama ditolak untuk orang lain
        $this->book($mentee, $mentor, $slot)->assertCreated();
        $other2 = $this->user('lain@umrah.ac.id', 'mentee');
        $this->fund($other2, 100);
        $this->book($other2, $mentor, $slot)->assertStatus(409)->assertJsonPath('code', 'slot_tidak_tersedia');

        // slot hilang dari pencarian
        Sanctum::actingAs($other2);
        $this->assertNotContains($slot, $this->getJson('/api/mentors/'.$mentor->id)->json('mentor.next_slots'));
    }

    public function test_booking_bentrok_dengan_jadwal_mentee_sendiri(): void
    {
        $m1 = $this->mentor('m1@umrah.ac.id', 10);
        $m2 = $this->mentor('m2@umrah.ac.id', 10);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 100);
        $slot = $this->slot($m1);

        $this->book($mentee, $m1, $slot)->assertCreated();
        $this->book($mentee, $m2, $slot)->assertStatus(409)->assertJsonPath('code', 'jadwal_bentrok');
        // jam berikutnya boleh
        $next = \Carbon\Carbon::parse($slot)->addHour()->format('Y-m-d\TH:i:s\Z');
        $this->book($mentee, $m2, $next)->assertCreated();
    }

    public function test_slot_bisa_dipesan_ulang_setelah_ditolak_mentor(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 10);
        $a = $this->user('a@umrah.ac.id', 'mentee');
        $b = $this->user('b@umrah.ac.id', 'mentee');
        $this->fund($a, 50);
        $this->fund($b, 50);
        $slot = $this->slot($mentor);

        $id = $this->book($a, $mentor, $slot)->assertCreated()->json('booking.id');
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/reject", ['reason' => 'bentrok kuliah'])->assertOk();
        $this->book($b, $mentor, $slot)->assertCreated();
    }

    // ------------------------------------------------------------------ 11

    public function test_mentor_tolak_refund_penuh_ke_promo_asal(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 50, 8);
        $id = $this->book($mentee, $mentor)->assertCreated()->json('booking.id');
        $this->assertSame(0, $mentee->menteeProfile()->first()->promo_balance);

        // Mentee tidak bisa menolak booking miliknya sebagai mentor
        Sanctum::actingAs($mentee);
        $this->postJson("/api/bookings/$id/reject")->assertStatus(404);

        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/reject", ['reason' => 'tidak bisa'])->assertOk();
        $this->postJson("/api/bookings/$id/reject")->assertStatus(409); // dua kali

        $p = $mentee->menteeProfile()->first();
        $this->assertSame(50, $p->main_balance);
        $this->assertSame(8, $p->promo_balance);
        $this->assertSame(8, (int) PromoLot::where('user_id', $mentee->id)->sum('remaining'));
        $this->assertSame('ditolak', Booking::find($id)->status);
        $this->assertNull(Booking::find($id)->active_slot);
    }

    public function test_konfirmasi_tautan_dan_otp(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 100);
        $id = $this->book($mentee, $mentor)->assertCreated()->json('booking.id');

        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/confirm", [])->assertStatus(422);
        $this->postJson("/api/bookings/$id/confirm", ['meeting_url' => 'http://meet.google.com/abc'])->assertStatus(422); // bukan https
        $this->postJson("/api/bookings/$id/confirm", ['meeting_url' => 'https://evil.example.com/abc'])->assertStatus(422);
        $this->postJson("/api/bookings/$id/confirm", ['meeting_url' => 'https://meet.google.com.evil.com/abc'])->assertStatus(422);

        // Mentee tidak boleh konfirmasi
        Sanctum::actingAs($mentee);
        $this->postJson("/api/bookings/$id/confirm", ['meeting_url' => 'https://meet.google.com/abc-defg-hij'])->assertStatus(404);

        Sanctum::actingAs($mentor);
        $r = $this->postJson("/api/bookings/$id/confirm", ['meeting_url' => 'https://meet.google.com/abc-defg-hij'])->assertOk();
        $this->assertSame('dikonfirmasi', $r->json('booking.status'));
        $this->assertNull($r->json('booking.otp'));       // belum jendela
        $this->assertNull($r->json('booking.meeting_url'));
        $this->postJson("/api/bookings/$id/confirm", ['meeting_url' => 'https://zoom.us/j/123'])->assertStatus(409);

        // OTP tersimpan terenkripsi, bukan 6 digit polos
        $raw = Booking::find($id)->otp_encrypted;
        $this->assertDoesNotMatchRegularExpression('/^\d{6}$/', $raw);
        $this->assertMatchesRegularExpression('/^\d{6}$/', app(OtpService::class)->decrypt($raw));

        // Tautan Zoom subdomain diterima di booking lain
        $id2 = $this->book($mentee, $mentor, \Carbon\Carbon::parse(Booking::find($id)->start_at)->addHours(2)->format('Y-m-d\TH:i:s\Z'))->assertCreated()->json('booking.id');
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id2/confirm", ['meeting_url' => 'https://us02web.zoom.us/j/123456'])->assertOk();
    }

    public function test_booking_menunggu_kedaluwarsa_dan_refund(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 100);
        $slot = $this->slot($mentor);
        $id = $this->book($mentee, $mentor, $slot)->assertCreated()->json('booking.id');
        $this->assertSame(80, $mentee->menteeProfile()->first()->main_balance);

        $this->travelTo(\Carbon\Carbon::parse($slot)->addMinute());
        Sanctum::actingAs($mentee);
        $this->getJson("/api/bookings/$id")->assertOk()->assertJsonPath('booking.status', 'kedaluwarsa')->assertJsonPath('booking.refund.main', 20);
        $this->assertSame(100, $mentee->menteeProfile()->first()->main_balance);
    }

    // ------------------------------------------------------------------ 12

    private function confirmed(User $mentor, User $mentee): array
    {
        $slot = $this->slot($mentor);
        $id = $this->book($mentee, $mentor, $slot)->assertCreated()->json('booking.id');
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/confirm", ['meeting_url' => 'https://meet.google.com/abc-defg-hij'])->assertOk();

        return [$id, \Carbon\Carbon::parse($slot)];
    }

    private function otpOf(int $id): string
    {
        return app(OtpService::class)->decrypt(Booking::find($id)->otp_encrypted);
    }

    public function test_checkin_jendela_otp_dan_tautan_hanya_saat_jendela(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 100);
        [$id, $start] = $this->confirmed($mentor, $mentee);
        $otp = $this->otpOf($id);

        // 16 menit sebelum: belum dibuka
        $this->travelTo($start->copy()->subMinutes(16));
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/checkin", ['otp' => $otp])->assertStatus(422)->assertJsonPath('code', 'belum_waktunya');
        Sanctum::actingAs($mentee);
        $this->assertNull($this->getJson("/api/bookings/$id")->json('booking.otp'));

        // 14 menit sebelum: dibuka. Mentee melihat OTP dan tautan, mentor tidak melihat OTP.
        $this->travelTo($start->copy()->subMinutes(14));
        $v = $this->getJson("/api/bookings/$id")->json('booking');
        $this->assertSame($otp, $v['otp']);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $v['meeting_url']);
        Sanctum::actingAs($mentor);
        $mv = $this->getJson("/api/bookings/$id")->json('booking');
        $this->assertNull($mv['otp']);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $mv['meeting_url']);
        $this->assertTrue($mv['can_checkin']);

        // Mentee tidak bisa check-in sebagai mentor
        Sanctum::actingAs($mentee);
        $this->postJson("/api/bookings/$id/checkin", ['otp' => $otp])->assertStatus(404);

        // Format salah
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/checkin", ['otp' => '12ab'])->assertStatus(422);

        // OTP benar
        $this->postJson("/api/bookings/$id/checkin", ['otp' => $otp])->assertOk()->assertJsonPath('booking.status', 'berlangsung');
        $this->assertSame('berlangsung', Booking::find($id)->status);
    }

    public function test_otp_salah_lima_kali_terkunci_dan_sengketa_otomatis(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 100);
        [$id, $start] = $this->confirmed($mentor, $mentee);
        $otp = $this->otpOf($id);
        $salah = $otp === '000000' ? '111111' : '000000';

        $this->travelTo($start->copy()->subMinutes(5));
        Sanctum::actingAs($mentor);

        for ($i = 1; $i <= 4; $i++) {
            $r = $this->postJson("/api/bookings/$id/checkin", ['otp' => $salah])->assertStatus(422)->assertJsonPath('code', 'otp_salah');
            $this->assertStringContainsString('Sisa percobaan: '.(5 - $i), $r->json('message'));
        }

        $this->postJson("/api/bookings/$id/checkin", ['otp' => $salah])->assertStatus(423)->assertJsonPath('code', 'otp_terkunci');

        $b = Booking::find($id);
        $this->assertSame('sengketa', $b->status);
        $this->assertNotNull($b->otp_locked_at);
        $this->assertSame(1, DB::table('disputes')->where('booking_id', $id)->where('reason', 'otp_terkunci')->count());

        // OTP benar pun tidak diterima lagi
        $this->postJson("/api/bookings/$id/checkin", ['otp' => $otp])->assertStatus(423);
        $this->assertSame(1, DB::table('disputes')->where('booking_id', $id)->count());

        // OTP tidak lagi ditampilkan ke mentee
        Sanctum::actingAs($mentee);
        $this->assertNull($this->getJson("/api/bookings/$id")->json('booking.otp'));
    }

    public function test_checkin_setelah_sesi_berakhir_ditolak(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 20);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 100);
        [$id, $start] = $this->confirmed($mentor, $mentee);
        $otp = $this->otpOf($id);

        $this->travelTo($start->copy()->addMinutes(61));
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/checkin", ['otp' => $otp])->assertStatus(422)->assertJsonPath('code', 'terlambat');
    }

    public function test_penyelesaian_komisi_20_persen_dibulatkan_ke_bawah_per_jenis_koin(): void
    {
        // Tarif 17: dibayar 12 koin promo + 5 koin utama.
        // Komisi promo = floor(12*0,2)=2, komisi utama = floor(5*0,2)=1.
        // Mentor: 10 koin promo (tidak bisa dicairkan) + 4 koin utama (bisa dicairkan).
        $mentor = $this->mentor('m@umrah.ac.id', 17);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, main: 50, promo: 12);
        [$id, $start] = $this->confirmed($mentor, $mentee);
        $otp = $this->otpOf($id);
        $this->assertSame([5, 12], [Booking::find($id)->escrow_main, Booking::find($id)->escrow_promo]);

        $this->travelTo($start->copy()->subMinutes(10));
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/checkin", ['otp' => $otp])->assertOk();

        // Selesai sesi tapi jendela lapor belum lewat: koin belum cair
        $this->travelTo($start->copy()->addMinutes(60 + 14));
        $this->artisan('bookings:settle')->assertSuccessful();
        $this->assertSame('berlangsung', Booking::find($id)->status);
        $this->assertSame(0, MentorProfile::find($mentor->id)->redeemable_balance);

        // Lewat 15 menit sesudah selesai: cair
        $this->travelTo($start->copy()->addMinutes(60 + 15));
        $this->artisan('bookings:settle')->assertSuccessful();

        $b = Booking::find($id);
        $this->assertSame('selesai', $b->status);
        $this->assertSame([1, 2, 4, 10], [$b->commission_main, $b->commission_promo, $b->earned_redeemable, $b->earned_non_redeemable]);

        $mp = MentorProfile::find($mentor->id);
        $this->assertSame(4, $mp->redeemable_balance);
        $this->assertSame(10, $mp->non_redeemable_balance);
        $this->assertSame(1, $mp->completed_sessions);

        // Dijalankan lagi tidak membayar dua kali
        $this->artisan('bookings:settle')->assertSuccessful();
        $this->assertSame(4, MentorProfile::find($mentor->id)->redeemable_balance);
        $this->assertSame(1, MentorProfile::find($mentor->id)->completed_sessions);

        // Mentor melihat mutasi pendapatan
        Sanctum::actingAs($mentor);
        $this->assertSame(2, DB::table('wallet_transactions')->where('user_id', $mentor->id)->where('type', 'pendapatan_sesi')->count());
        $w = $this->getJson('/api/wallet')->assertOk();
        $this->assertSame(4, $w->json('redeemable'));
        $this->assertSame(10, $w->json('non_redeemable'));

        // Slot sudah dilepas
        $this->assertNull(Booking::find($id)->active_slot);
    }

    public function test_komisi_tarif_kecil_tidak_negatif(): void
    {
        // Tarif 5 koin utama: komisi floor(1,0)=1, mentor 4.
        $mentor = $this->mentor('m@umrah.ac.id', 5);
        $mentee = $this->user('mentee@umrah.ac.id', 'mentee');
        $this->fund($mentee, 10);
        [$id, $start] = $this->confirmed($mentor, $mentee);
        $otp = $this->otpOf($id);
        $this->travelTo($start->copy()->subMinutes(1));
        Sanctum::actingAs($mentor);
        $this->postJson("/api/bookings/$id/checkin", ['otp' => $otp])->assertOk();
        $this->travelTo($start->copy()->addMinutes(80));
        $this->artisan('bookings:settle')->assertSuccessful();
        $b = Booking::find($id);
        $this->assertSame([1, 4], [$b->commission_main, $b->earned_redeemable]);
    }

    public function test_daftar_booking_per_peran_dan_isolasi(): void
    {
        $mentor = $this->mentor('m@umrah.ac.id', 10);
        $a = $this->user('a@umrah.ac.id', 'mentee');
        $c = $this->user('c@umrah.ac.id', 'mentee');
        $this->fund($a, 50);
        $id = $this->book($a, $mentor)->assertCreated()->json('booking.id');

        Sanctum::actingAs($a);
        $this->assertCount(1, $this->getJson('/api/bookings')->json('data'));
        Sanctum::actingAs($mentor);
        $this->assertCount(1, $this->getJson('/api/bookings')->json('data')); // default mentor => as=mentor
        Sanctum::actingAs($c);
        $this->assertCount(0, $this->getJson('/api/bookings')->json('data'));
        $this->getJson("/api/bookings/$id")->assertStatus(404); // bukan pihak terkait
    }

    public function test_tanpa_login_dan_peran_admin_ditolak(): void
    {
        $this->postJson('/api/bookings', [])->assertUnauthorized();
        $this->seed(\Database\Seeders\AdminSeeder::class);
        Sanctum::actingAs(User::where('role', 'admin_keuangan')->first());
        $this->postJson('/api/bookings', [])->assertForbidden();
    }
}
