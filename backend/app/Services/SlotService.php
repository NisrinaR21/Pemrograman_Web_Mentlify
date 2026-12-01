<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\MenteeAvailability;
use App\Models\MentorProfile;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mengembangkan jadwal mingguan menjadi slot 60 menit (mulai tepat jam penuh) pada horizon 14 hari,
 * minimal 3 jam dari sekarang. Hasil berupa Carbon UTC.
 */
class SlotService
{
    public const TIMEZONES = [
        'WIB' => 'Asia/Jakarta',
        'WITA' => 'Asia/Makassar',
        'WIT' => 'Asia/Jayapura',
    ];

    /** Zona waktu IANA milik mentor (satu mentor memakai satu zona), default WIB. */
    public function mentorTimezone(MentorProfile $m): string
    {
        $code = $m->availabilities->first()?->timezone
            ?? DB::table('availabilities')->where('mentor_id', $m->user_id)->value('timezone')
            ?? 'WIB';

        return self::TIMEZONES[$code] ?? 'Asia/Jakarta';
    }

    /**
     * Slot mentor yang masih bisa dipesan: bukan tanggal yang diblokir dan belum dibooking.
     *
     * @return Collection<int, CarbonInterface>
     */
    public function mentorSlots(MentorProfile $m): Collection
    {
        $slots = $this->expand($m->availabilities);

        $blockedDates = DB::table('date_blocks')
            ->where('mentor_id', $m->user_id)
            ->where('date', '>=', now()->subDays(2)->toDateString())
            ->pluck('date')
            ->map(fn ($d) => substr((string) $d, 0, 10))
            ->all();

        $booked = Booking::where('mentor_id', $m->user_id)
            ->where('active_slot', 1)
            ->where('start_at', '>=', now()->utc()->subHours(2))
            ->pluck('start_at')
            ->map(fn ($d) => $d->timestamp)
            ->all();

        return $slots
            ->reject(fn ($x) => in_array($x['local_date'], $blockedDates, true) || in_array($x['start']->timestamp, $booked, true))
            ->map(fn ($x) => $x['start'])
            ->sortBy(fn ($s) => $s->timestamp)
            ->values();
    }

    /**
     * Slot dari jadwal luang mentee (preferensi, dipakai untuk skor jadwal).
     *
     * @return Collection<int, CarbonInterface>
     */
    public function menteeSlots(int $userId): Collection
    {
        $rows = MenteeAvailability::where('mentee_id', $userId)->get();

        return $this->expand($rows)
            ->map(fn ($x) => $x['start'])
            ->sortBy(fn ($s) => $s->timestamp)
            ->values();
    }

    /** Irisan slot mentor dan mentee berdasarkan waktu mulai. */
    public function intersect(Collection $mentorSlots, Collection $menteeSlots): Collection
    {
        $set = $menteeSlots->map(fn ($s) => $s->timestamp)->flip();

        return $mentorSlots->filter(fn ($s) => $set->has($s->timestamp))->values();
    }

    /**
     * @param  iterable  $availabilities  baris dengan day_of_week, start_time, end_time, timezone
     * @return Collection<int, array{start: CarbonInterface, local_date: string}>
     */
    private function expand(iterable $availabilities): Collection
    {
        $cfg = config('mentlify.recommendation');
        $minStart = now()->addHours((int) $cfg['min_lead_hours'])->utc();
        $maxStart = now()->addDays((int) $cfg['horizon_days'])->utc();

        $out = collect();

        foreach ($availabilities as $a) {
            $tz = self::TIMEZONES[$a->timezone] ?? 'Asia/Jakarta';

            [$sh, $sm] = array_map('intval', explode(':', substr($a->start_time, 0, 5)));
            [$eh, $em] = array_map('intval', explode(':', substr($a->end_time, 0, 5)));

            $startMin = (int) (ceil(($sh * 60 + $sm) / 60) * 60);
            $endMin = $eh * 60 + $em;

            for ($d = 0; $d <= (int) $cfg['horizon_days'] + 1; $d++) {
                $day = now($tz)->startOfDay()->addDays($d);

                if ($day->dayOfWeekIso !== (int) $a->day_of_week) {
                    continue;
                }

                for ($t = $startMin; $t + 60 <= $endMin; $t += 60) {
                    $start = $day->copy()->addMinutes($t)->utc();

                    if ($start->gte($minStart) && $start->lt($maxStart)) {
                        $out->push(['start' => $start, 'local_date' => $day->toDateString()]);
                    }
                }
            }
        }

        return $out;
    }
}
