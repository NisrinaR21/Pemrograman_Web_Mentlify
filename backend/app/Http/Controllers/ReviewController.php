<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesRuleErrors;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    use HandlesRuleErrors;

    public function __construct(private ReviewService $reviews)
    {
    }

    /** Mentee memberi ulasan untuk sesi yang sudah selesai (satu ulasan per sesi). */
    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:'.(int) config('mentlify.review.comment_max')],
        ]);

        return $this->run(function () use ($request, $id, $data) {
            $r = $this->reviews->create($request->user(), $id, (int) $data['rating'], $data['comment'] ?? null);

            return response()->json(['message' => 'Terima kasih, ulasanmu tersimpan.', 'review' => $this->reviews->present($r)], 201);
        });
    }

    /** Ulasan yang tampil untuk seorang mentor (publik bagi pengguna yang login). */
    public function forMentor(int $id): JsonResponse
    {
        $m = DB::table('mentor_profiles')->where('user_id', $id)->where('verification_status', 'disetujui')->first();

        if (! $m) {
            return response()->json(['message' => 'Mentor tidak ditemukan.'], 404);
        }

        return $this->listFor($id, $m);
    }

    /** Ulasan milik mentor yang sedang login. */
    public function mine(Request $request): JsonResponse
    {
        $m = DB::table('mentor_profiles')->where('user_id', $request->user()->id)->first();

        return $this->listFor((int) $request->user()->id, $m);
    }

    private function listFor(int $mentorId, $m): JsonResponse
    {
        $page = DB::table('reviews')->where('mentor_id', $mentorId)->where('status', 'tampil')->orderByDesc('id')->paginate(20);

        return response()->json([
            'summary' => [
                'rating_avg' => (float) ($m->rating_avg ?? 0),
                'rating_count' => (int) ($m->rating_count ?? 0),
                'is_new' => (int) ($m->rating_count ?? 0) < (int) config('mentlify.recommendation.new_mentor_reviews'),
            ],
            'data' => collect($page->items())->map(fn ($r) => $this->reviews->present($r))->values(),
            'meta' => $this->pageMeta($page),
        ]);
    }
}
