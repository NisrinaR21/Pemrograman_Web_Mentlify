<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesRuleErrors;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Moderasi ulasan: admin verifikator dan super admin (proposal tidak menyebut peran khusus). */
class AdminReviewController extends Controller
{
    use HandlesRuleErrors;

    public function __construct(private ReviewService $reviews)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:tampil,disembunyikan'],
            'mentor_id' => ['nullable', 'integer'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $q = DB::table('reviews')->orderByDesc('id');

        foreach (['status', 'mentor_id', 'rating'] as $f) {
            if (! empty($data[$f])) {
                $q->where($f, $data[$f]);
            }
        }

        $page = $q->paginate(20);
        $names = DB::table('users')->whereIn('id', collect($page->items())->flatMap(fn ($r) => [$r->mentor_id, $r->mentee_id])->unique())->pluck('name', 'id');

        return response()->json([
            'data' => collect($page->items())->map(fn ($r) => $this->reviews->present($r, false) + [
                'mentor' => ['id' => (int) $r->mentor_id, 'name' => $names[$r->mentor_id] ?? null],
                'mentee' => ['id' => (int) $r->mentee_id, 'name' => $names[$r->mentee_id] ?? null],
                'moderation_note' => $r->moderation_note,
            ])->values(),
            'meta' => $this->pageMeta($page),
        ]);
    }

    public function hide(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->run(fn () => response()->json([
            'message' => 'Ulasan disembunyikan.',
            'review' => $this->reviews->present($this->reviews->moderate($request->user(), $id, 'disembunyikan', $data['note']), false),
        ]));
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->run(fn () => response()->json([
            'message' => 'Ulasan ditampilkan kembali.',
            'review' => $this->reviews->present($this->reviews->moderate($request->user(), $id, 'tampil', $data['note'] ?? null), false),
        ]));
    }
}
