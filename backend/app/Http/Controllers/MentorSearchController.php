<?php

namespace App\Http\Controllers;

use App\Models\MentorProfile;
use App\Services\SlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class MentorSearchController extends Controller
{
    public function __construct(private SlotService $slots)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'topic' => ['nullable', 'string', 'max:100'], // nama topik atau kategori
            'day' => ['nullable', 'integer', 'between:1,7'], // 1 = Senin ... 7 = Minggu
            'max_rate' => ['nullable', 'integer', 'min:5', 'max:100'],
            'sort' => ['nullable', 'in:kecocokan,rating,tarif'],
            'all' => ['nullable', 'boolean'], // true = jangan saring berdasarkan topik mentee
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $user = $request->user();

        $query = $this->approvedMentors()->with(['user:id,name,campus,prodi,avatar_id', 'topics', 'availabilities']);

        if (! empty($data['q'])) {
            $q = '%'.$data['q'].'%';
            $query->where(function ($w) use ($q) {
                $w->whereHas('user', fn ($u) => $u->where('name', 'like', $q))
                    ->orWhereHas('topics', fn ($t) => $t->where('name', 'like', $q))
                    ->orWhere('bio', 'like', $q);
            });
        }

        if (! empty($data['topic'])) {
            $topic = $data['topic'];
            $query->whereHas('topics', fn ($t) => $t->where(fn ($x) => $x->where('name', $topic)->orWhere('category', $topic)));
        }

        if (! empty($data['day'])) {
            $day = (int) $data['day'];
            $query->whereHas('availabilities', fn ($a) => $a->where('day_of_week', $day));
        }

        if (! empty($data['max_rate'])) {
            $query->where('rate_per_session', '<=', (int) $data['max_rate']);
        }

        // Topik yang diminati pengguna (mentee, atau mentor yang juga punya profil mentee).
        $menteeTopicIds = $this->menteeTopicIds($request);
        $menteeSlots = $this->slots->menteeSlots($user->id);
        $filterByTopic = ! empty($menteeTopicIds) && ! $request->boolean('all');

        $items = $query->get()
            // Tidak boleh memesan diri sendiri.
            ->reject(fn ($m) => (int) $m->user_id === (int) $user->id)
            ->map(fn ($m) => ['mentor' => $m, 'slots' => $this->upcomingSlots($m)])
            // Buang mentor tanpa slot di horizon 14 hari (min. 3 jam dari sekarang).
            ->filter(fn ($x) => $x['slots']->isNotEmpty())
            // Buang mentor yang topiknya tidak cocok dengan topik mentee.
            ->filter(fn ($x) => ! $filterByTopic || $x['mentor']->topics->whereIn('id', $menteeTopicIds)->isNotEmpty())
            ->map(fn ($x) => $this->payload(
                $x['mentor'],
                $x['slots'],
                $this->score($x['mentor'], $menteeTopicIds, $this->scheduleCount($x['slots'], $menteeSlots))
            ));

        $sort = $data['sort'] ?? 'kecocokan';

        $items = match ($sort) {
            'rating' => $items->sort(fn ($a, $b) => [$b['rating_avg'], $b['rating_count']] <=> [$a['rating_avg'], $a['rating_count']]),
            'tarif' => $items->sort(fn ($a, $b) => [$a['rate_per_session'], $b['match']] <=> [$b['rate_per_session'], $a['match']]),
            default => $items->sort(fn ($a, $b) => [$b['match'], $b['rating_avg']] <=> [$a['match'], $a['rating_avg']]),
        };

        $perPage = (int) ($data['per_page'] ?? config('mentlify.recommendation.per_page'));
        $page = (int) ($data['page'] ?? 1);

        $paginator = new LengthAwarePaginator(
            $items->values()->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $body = $paginator->toArray();

        if ($items->isEmpty()) {
            $body['message'] = 'Belum ada mentor yang cocok. Coba perluas pilihan topik atau jadwal.';
        }

        return response()->json($body);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $mentor = $this->approvedMentors()
            ->with(['user:id,name,campus,prodi,avatar_id', 'topics', 'availabilities'])
            ->find($id);

        if (! $mentor) {
            return response()->json(['message' => 'Mentor tidak ditemukan.'], 404);
        }

        $slots = $this->upcomingSlots($mentor);
        $score = $this->score(
            $mentor,
            $this->menteeTopicIds($request),
            $this->scheduleCount($slots, $this->slots->menteeSlots($request->user()->id))
        );

        return response()->json(['mentor' => $this->payload($mentor, $slots, $score)]);
    }

    /** Hanya mentor yang disetujui admin dan akunnya aktif. */
    private function approvedMentors()
    {
        return MentorProfile::query()
            ->where('verification_status', 'disetujui')
            ->whereHas('user', fn ($u) => $u->where('account_status', 'active'));
    }

    private function menteeTopicIds(Request $request): array
    {
        return $request->user()->menteeProfile?->topics()->pluck('topics.id')->all() ?? [];
    }

    /** Slot mentor yang masih bisa dipesan (tanpa tanggal blokir dan tanpa slot yang sudah dibooking). */
    private function upcomingSlots(MentorProfile $m): Collection
    {
        return $this->slots->mentorSlots($m);
    }

    /**
     * Jumlah slot untuk skor jadwal: irisan slot mentor dan jadwal luang mentee (14 hari, min. 3 jam dari sekarang).
     * Kalau mentee belum mengisi jadwal luang, dipakai jumlah slot mentor (netral).
     */
    private function scheduleCount(Collection $mentorSlots, Collection $menteeSlots): int
    {
        if ($menteeSlots->isEmpty()) {
            return $mentorSlots->count();
        }

        return $this->slots->intersect($mentorSlots, $menteeSlots)->count();
    }

    /**
     * Skor kecocokan 0-100 (proposal bagian 2.1.2):
     * 0,40 S_topik + 0,30 S_jadwal + 0,20 S_rating + 0,10 S_tarif (bobot di config/mentlify.php).
     */
    private function score(MentorProfile $m, array $menteeTopicIds, int $slotCount): int
    {
        $w = config('mentlify.match_weights');

        // Topik: berapa banyak topik mentee yang diajar mentor ini. Netral 0,5 kalau mentee belum memilih.
        if (empty($menteeTopicIds)) {
            $topik = 0.5;
        } else {
            $shared = $m->topics->whereIn('id', $menteeTopicIds)->count();
            $topik = $shared / count($menteeTopicIds);
        }

        // Jadwal: makin banyak irisan slot mentor dan mentee, makin tinggi (maksimal di full_schedule_slots).
        $full = max(1, (int) config('mentlify.recommendation.full_schedule_slots'));
        $jadwal = min($slotCount, $full) / $full;

        // Rating: dicampur nilai awal 4,0 (bobot 3 ulasan) supaya mentor baru tidak
        // menang atau kalah hanya karena satu ulasan.
        $rating = (($m->rating_avg * $m->rating_count) + (4.0 * 3)) / ($m->rating_count + 3) / 5;

        // Tarif: makin murah makin tinggi dalam rentang 5-100 koin.
        $tarif = 1 - (min(max($m->rate_per_session, 5), 100) - 5) / 95;

        $score = $topik * $w['topik']
            + $jadwal * $w['jadwal']
            + $rating * $w['rating']
            + $tarif * $w['tarif'];

        return (int) round($score * 100);
    }

    private function payload(MentorProfile $m, Collection $upcoming, int $match): array
    {
        $weekly = $m->availabilities
            ->sortBy([['day_of_week', 'asc'], ['start_time', 'asc']])
            ->values()
            ->map(fn ($a) => [
                'day_of_week' => $a->day_of_week,
                'start_time' => substr($a->start_time, 0, 5),
                'end_time' => substr($a->end_time, 0, 5),
                'timezone' => $a->timezone,
            ]);

        $isNew = $m->rating_count < (int) config('mentlify.recommendation.new_mentor_reviews');

        return [
            'id' => $m->user_id,
            'name' => $m->user->name,
            'campus' => $m->user->campus,
            'prodi' => $m->user->prodi,
            'avatar_id' => $m->user->avatar_id,
            'mentor_type' => $m->mentor_type,
            'bio' => $m->bio,
            'rate_per_session' => $m->rate_per_session,
            'rating_avg' => (float) $m->rating_avg,
            'rating_count' => $m->rating_count,
            'is_new' => $isNew,
            'label' => $isNew ? 'Mentor Baru' : null,
            'completed_sessions' => $m->completed_sessions,
            'match' => $match,
            'topics' => $m->topics->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'category' => $t->category])->values(),
            'days' => $weekly->pluck('day_of_week')->unique()->values(),
            'slots' => $weekly,
            // Slot konkret (UTC) yang bisa dipesan, dipakai langkah booking.
            'available_slots_count' => $upcoming->count(),
            'next_slots' => $upcoming->take(5)->map(fn ($s) => $s->format('Y-m-d\TH:i:s\Z'))->values(),
        ];
    }
}
