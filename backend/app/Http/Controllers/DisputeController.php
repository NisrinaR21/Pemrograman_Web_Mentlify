<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Services\DisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sengketa dari sisi mentee dan mentor (langkah 14). */
class DisputeController extends Controller
{
    public function __construct(private DisputeService $disputes)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $uid = $request->user()->id;

        $q = DB::table('disputes')
            ->join('bookings', 'bookings.id', '=', 'disputes.booking_id')
            ->where(fn ($w) => $w->where('bookings.mentee_id', $uid)->orWhere('bookings.mentor_id', $uid))
            ->orderByDesc('disputes.id')
            ->select('disputes.*');

        $page = $q->paginate(20);
        $page->getCollection()->transform(fn ($d) => $this->disputes->present($d));

        return response()->json($page);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $uid = $request->user()->id;
        $d = DB::table('disputes')->find($id);
        $b = $d ? Booking::with(['mentor:id,name', 'mentee:id,name', 'topic'])->find($d->booking_id) : null;

        // Hanya pihak yang terlibat yang boleh melihat; yang lain mendapat 404.
        if (! $d || ! $b || ! in_array($uid, [(int) $b->mentee_id, (int) $b->mentor_id], true)) {
            return response()->json(['message' => 'Sengketa tidak ditemukan.'], 404);
        }

        return response()->json([
            'dispute' => $this->disputes->present($d) + [
                'your_role' => (int) $b->mentee_id === (int) $uid ? 'mentee' : 'mentor',
                'booking' => [
                    'id' => $b->id,
                    'start_at' => $b->start_at->format('Y-m-d\TH:i:s\Z'),
                    'end_at' => $b->end_at->format('Y-m-d\TH:i:s\Z'),
                    'mentor' => ['id' => $b->mentor_id, 'name' => $b->mentor?->name],
                    'mentee' => ['id' => $b->mentee_id, 'name' => $b->mentee?->name],
                    'topic' => $b->topic?->name,
                    'status' => $b->status,
                ],
                'notes' => $this->notes($id),
            ],
        ]);
    }

    /** Menambahkan klarifikasi. Tidak menghentikan hitungan SLA. */
    public function note(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        try {
            $this->disputes->addNote($request->user(), $id, $data['body']);
        } catch (BookingException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->status);
        }

        return response()->json([
            'message' => 'Klarifikasi terkirim. Hitungan SLA tidak berhenti.',
            'notes' => $this->notes($id),
        ], 201);
    }

    private function notes(int $id): array
    {
        return DB::table('dispute_notes')->where('dispute_id', $id)->orderBy('id')->get()
            ->map(fn ($n) => [
                'id' => (int) $n->id,
                'author_role' => $n->author_role,
                'kind' => $n->kind,
                'body' => $n->body,
                'created_at' => $this->disputes->iso($n->created_at),
            ])->all();
    }
}
