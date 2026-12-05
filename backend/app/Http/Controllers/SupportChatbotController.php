<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportChatbotController extends Controller
{
    private const FAQ_BASE = [
        [
            'topic' => 'registrasi',
            'keywords' => ['daftar', 'registrasi', 'verifikasi', 'email', 'alumni', 'ktm', 'ijazah'],
            'answer' => 'Mahasiswa aktif mendaftar menggunakan email kampus @umrah.ac.id, sedangkan calon Mentor Alumni dapat mendaftar dengan email pribadi aktif. Setelah verifikasi email, calon Mentor mengunggah KTM/Ijazah serta CV untuk diperiksa Mentor Verifier (maksimal 3 kali pengajuan).',
        ],
        [
            'topic' => 'topup',
            'keywords' => ['topup', 'top-up', 'koin', 'promo', 'bayar', 'paket', 'kedaluwarsa'],
            'answer' => 'Anda dapat mengisi Koin Utama melalui menu Dompet dengan memilih paket yang tersedia. Bonus Koin Promo berlaku 90 hari dan otomatis diprioritaskan saat pembayaran booking. Koin promo tidak dapat dicairkan menjadi uang tunai.',
        ],
        [
            'topic' => 'booking',
            'keywords' => ['pesan', 'booking', 'jadwal', 'batal', 'refund', 'tolak', 'konfirmasi'],
            'answer' => 'Pilih Mentor dan slot waktu pada halaman Cari Mentor untuk mengirim pengajuan. Pembatalan oleh Mentee >= 24 jam sebelum sesi mengembalikan 100% koin, 6–24 jam mengembalikan 50%, dan < 6 jam tidak mengembalikan koin. Jika Mentor menolak atau tidak merespons hingga sesi dimulai, koin kembali 100%.',
        ],
        [
            'topic' => 'checkin_otp',
            'keywords' => ['otp', 'check-in', 'checkin', 'meet', 'zoom', 'tautan', 'mulai'],
            'answer' => 'Setelah Mentor mengonfirmasi dengan tautan Google Meet atau Zoom, Mentee memperoleh kode OTP 6 digit pada kartu sesi. Saat sesi siap dimulai, Mentor memasukkan kode OTP dari Mentee untuk check-in (maksimal 5 kali salah sebelum sengketa otomatis terbuka).',
        ],
        [
            'topic' => 'sengketa',
            'keywords' => ['sengketa', 'banding', 'hadir', 'no-show', 'lapor', 'masalah', 'bukti'],
            'answer' => 'Jika terjadi kendala kehadiran atau pelaksanaan sesi, klik Ajukan Pengaduan Konflik / Lapor Mentor Tidak Hadir dan unggah bukti pendukung (PDF/JPG/PNG maksimal 5 MB). Trust & Safety Admin akan meninjau dan menetapkan putusan maksimal dalam 3 hari kerja.',
        ],
        [
            'topic' => 'payout',
            'keywords' => ['payout', 'cair', 'tarik', 'rekening', 'biaya', 'penghasilan', 'komisi'],
            'answer' => 'Penghasilan sesi Mentor berasal dari porsi Koin Utama setelah potongan komisi platform 20%. Penarikan dana ke rekening bank tersedia di menu Dompet Mentor dan akan diproses oleh Finance Admin (dikenai biaya administrasi 5%).',
        ],
    ];

    public function __construct(
        private AuditLogger $audit,
        private NotificationService $notify,
    ) {
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $q = mb_strtolower(trim($data['question']));

        $privateTriggers = ['saldo saya', 'cek saldo', 'status topup saya', 'status payout saya', 'transaksi saya', 'rekening saya'];
        foreach ($privateTriggers as $trigger) {
            if (str_contains($q, $trigger)) {
                return response()->json([
                    'topic' => 'privasi',
                    'answer' => 'Untuk menjaga keamanan data, asisten panduan hanya menjawab pertanyaan umum seputar cara penggunaan platform dan tidak dapat melihat saldo atau status transaksi pribadi Anda. Silakan buka halaman Dompet / Jadwal Sesi, atau buat Tiket Bantuan agar diperiksa langsung oleh Admin.',
                    'can_escalate' => true,
                ]);
            }
        }

        $best = null;
        $bestHits = 0;
        foreach (self::FAQ_BASE as $entry) {
            $hits = 0;
            foreach ($entry['keywords'] as $kw) {
                if (str_contains($q, $kw)) {
                    $hits++;
                }
            }
            if ($hits > $bestHits) {
                $bestHits = $hits;
                $best = $entry;
            }
        }

        if ($best && $bestHits > 0) {
            return response()->json([
                'topic' => $best['topic'],
                'answer' => $best['answer'],
                'can_escalate' => true,
            ]);
        }

        return response()->json([
            'topic' => 'umum',
            'answer' => 'Maaf, saya belum menemukan jawaban spesifik untuk pertanyaan tersebut di panduan umum. Kamu bisa mencoba kata kunci seperti pendaftaran, top-up koin, pembatalan, check-in OTP, sengketa, atau pencairan dana Mentor—atau kirim Tiket Bantuan ke Admin.',
            'can_escalate' => true,
        ]);
    }

    public function myTickets(Request $request): JsonResponse
    {
        $rows = DB::table('support_tickets')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return response()->json(['tickets' => $rows]);
    }

    public function storeTicket(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:4', 'max:160'],
            'transcript' => ['required', 'string', 'min:10', 'max:4000'],
        ]);

        $now = now();
        $id = DB::table('support_tickets')->insertGetId([
            'user_id' => $request->user()->id,
            'subject' => trim($data['subject']),
            'transcript' => trim($data['transcript']),
            'status' => 'terbuka',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit->record($request->user(), 'tiket.buat', 'support_ticket', $id, [
            'subject' => trim($data['subject']),
        ]);

        $this->notify->sendToRole(
            'admin_sengketa',
            'tiket_baru',
            'Tiket bantuan baru',
            $request->user()->name.' mengirim tiket bantuan: '.trim($data['subject']),
            ['ticket_id' => $id]
        );

        return response()->json([
            'message' => 'Tiket bantuan terkirim ke Trust & Safety Admin.',
            'ticket' => DB::table('support_tickets')->find($id),
        ], 201);
    }

    public function adminTickets(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:terbuka,ditangani,selesai,semua'],
        ]);

        $q = DB::table('support_tickets')
            ->join('users', 'users.id', '=', 'support_tickets.user_id')
            ->orderByRaw("CASE support_tickets.status WHEN 'terbuka' THEN 0 WHEN 'ditangani' THEN 1 ELSE 2 END")
            ->orderByDesc('support_tickets.id');

        $status = $data['status'] ?? 'terbuka';
        if ($status !== 'semua') {
            $q->where('support_tickets.status', $status);
        }

        $rows = $q->limit(50)->get([
            'support_tickets.*',
            'users.name as user_name',
            'users.email as user_email',
            'users.role as user_role',
            'users.prodi as user_prodi',
        ]);

        return response()->json(['data' => $rows]);
    }

    public function replyTicket(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'reply' => ['required', 'string', 'min:5', 'max:2000'],
            'status' => ['required', 'in:ditangani,selesai'],
        ]);

        $ticket = DB::table('support_tickets')->find($id);
        if (! $ticket) {
            return response()->json(['message' => 'Tiket bantuan tidak ditemukan.'], 404);
        }

        $now = now();
        DB::table('support_tickets')->where('id', $id)->update([
            'status' => $data['status'],
            'admin_reply' => trim($data['reply']),
            'handled_by' => $request->user()->id,
            'handled_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit->record($request->user(), 'tiket.balas', 'support_ticket', $id, [
            'status' => $data['status'],
        ]);

        $this->notify->send(
            (int) $ticket->user_id,
            'tiket_dibalas',
            'Tanggapan tiket bantuan',
            'Admin menanggapi tiket "'.$ticket->subject.'": '.mb_substr(trim($data['reply']), 0, 160),
            ['ticket_id' => $id]
        );

        return response()->json([
            'message' => 'Tanggapan tiket bantuan berhasil dikirim.',
            'ticket' => DB::table('support_tickets')->find($id),
        ]);
    }
}
