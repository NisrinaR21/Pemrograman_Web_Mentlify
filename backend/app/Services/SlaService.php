<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Hitung batas waktu sengketa dalam hari kerja WIB (Senin-Jumat, di luar tabel `holidays`).
 * Jam dalam hari dipertahankan: dibuka Senin 10:00 WIB, SLA 3 hari kerja jatuh Kamis 10:00 WIB.
 */
class SlaService
{
    public function addWorkingDays(CarbonInterface $from, int $days): Carbon
    {
        $cursor = Carbon::instance($from)->setTimezone(config('mentlify.dispute.timezone'));
        $holidays = $this->holidays();
        $added = 0;

        while ($added < $days) {
            $cursor->addDay();

            if ($this->isWorkingDay($cursor, $holidays)) {
                $added++;
            }
        }

        return $cursor->utc();
    }

    public function isWorkingDay(CarbonInterface $wib, ?array $holidays = null): bool
    {
        $holidays ??= $this->holidays();

        return $wib->isWeekday() && ! in_array($wib->format('Y-m-d'), $holidays, true);
    }

    /** @return string[] daftar tanggal libur (Y-m-d) */
    private function holidays(): array
    {
        return DB::table('holidays')->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }
}
