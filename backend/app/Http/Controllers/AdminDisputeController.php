<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Services\DisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin sengketa (langkah 15). Melihat: admin_sengketa dan super_admin.
 * Meninjau, meminta klarifikasi, dan memutus: hanya admin_sengketa
 * (akun yang memutus sengketa tidak boleh menyetujui payout).
 */
class AdminDisputeController extends Controller
{
    public function __construct(private DisputeService $disputes)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:terbuka,ditinjau,diputus'],
            'overdue' => ['nullable', 'boolean'],
        ]);

        // Pengingat hari kerja ke-2 diproses juga saat daftar dibuka (selain lewat penjadwal).
        $this->disputes->remindDue();

        $q = DB::table('disputes')
            ->orderByRaw("CASE WHEN status = 'diputus' THEN 1 ELSE 0 END")
            ->orderBy('sla_due_at')
            ->orderBy('id');

        if (! empty($data['status'])) {
            $q->where('status', $data['status']);
        }

        if ($request->boolean('overdue')) {
            $q->where('status', '!=', 'diputus')->where('sla_due_at', '<', now());
        }

        $page = $q->paginate(20);

        $bookings = Booking::with(['mentor:id,name', 'mentee:id,name', 'topic'])
            ->whereIn('id', $page->getCollection()->pluck('booking_id'))
            ->get()->keyBy('id');

        $page->getCollection()->transform(fn ($d) => $this->disputes->present($d) + [
            'booking' => $this->bookingSummary($bookings->get($d->booking_id)),
        ]);

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $d = DB::table('disputes')->find($id);

        if (! $d) {
            return response()->json(['message' => 'Sengketa tidak ditemukan.'], 404);
        }

        $b = Booking::with(['mentor:id,name', 'mentee:id,name', 'topic'])->find($d->booking_id);

        return response()->json([
            'dispute' => $this->disputes->present($d) + [
                'booking' => $this->bookingSummary($b, true),
                'notes' => DB::table('dispute_notes')->where('dispute_id', $id)->orderBy('id')->get()
                    ->map(fn ($n) => [
                        'id' => (int) $n->id,
                        'author_role' => $n->author_role,
                        'kind' => $n->kind,
                        'body' => $n->body,
                        'created_at' => $this->disputes->iso($n->created_at),
                    ])->all(),
            ],
        ]);
    }

    /** Mengambil kasus untuk ditinjau. */
    public function review(Request $request, int $id): JsonResponse
    {
        return $this->run(function () use ($request, $id) {
            $d = $this->disputes->review($request->user(), $id);

            return response()->json(['message' => 'Sengketa kamu ambil untuk ditinjau.', 'dispute' => $this->disputes->present($d)]);
        });
    }

    /** Admin meminta klarifikasi dari para pihak. */
    public function note(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        return $this->run(function () use ($request, $id, $data) {
            $this->disputes->addNote($request->user(), $id, $data['body']);

            return response()->json(['message' => 'Permintaan klarifikasi dikirim. Hitungan SLA tidak berhenti.'], 201);
        });
    }

    /** Putusan akhir. Tercatat di AuditLog. */
    public function decide(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:refund_penuh,distribusi,tolak'],
            'mentee_percent' => ['required_if:decision,distribusi', 'nullable', 'integer', 'between:1,99'],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'decision.in' => 'Putusan harus refund_penuh, distribusi, atau tolak.',
            'mentee_percent.required_if' => 'Persentase untuk mentee wajib diisi untuk putusan distribusi.',
            'note.required' => 'Dasar pertimbangan wajib diisi.',
            'note.min' => 'Dasar pertimbangan minimal 10 karakter.',
        ]);

        return $this->run(function () use ($request, $id, $data) {
            $d = $this->disputes->decide(
                $request->user(),
                $id,
                $data['decision'],
                isset($data['mentee_percent']) ? (int) $data['mentee_percent'] : null,
                $data['note'],
            );

            return response()->json(['message' => 'Putusan diterbitkan dan escrow sudah didistribusikan.', 'dispute' => $this->disputes->present($d)]);
        });
    }

    private function bookingSummary(?Booking $b, bool $detail = false): ?array
    {
        if (! $b) {
            return null;
        }

        $out = [
            'id' => $b->id,
            'status' => $b->status,
            'start_at' => $b->start_at->format('Y-m-d\TH:i:s\Z'),
            'end_at' => $b->end_at->format('Y-m-d\TH:i:s\Z'),
            'mentor' => ['id' => $b->mentor_id, 'name' => $b->mentor?->name],
            'mentee' => ['id' => $b->mentee_id, 'name' => $b->mentee?->name],
            'topic' => $b->topic?->name,
            'price' => $b->price,
            'escrow' => ['main' => $b->escrow_main, 'promo' => $b->escrow_promo],
        ];

        if ($detail) {
            // Bukti sesi untuk admin. OTP-nya sendiri tidak pernah ditampilkan.
            $out += [
                'confirmed_at' => $b->confirmed_at?->format('Y-m-d\TH:i:s\Z'),
                'checkin_at' => $b->checkin_at?->format('Y-m-d\TH:i:s\Z'),
                'otp_attempts' => $b->otp_attempts,
                'otp_locked' => (bool) $b->otp_locked_at,
                'mentor_violations' => DB::table('mentor_violations')->where('mentor_id', $b->mentor_id)->count(),
            ];
        }

        return $out;
    }

    private function run(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (BookingException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->status);
        }
    }
}
