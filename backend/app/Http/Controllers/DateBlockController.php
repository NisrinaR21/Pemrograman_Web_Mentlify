<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\DateBlock;
use App\Models\MentorProfile;
use App\Services\SlotService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Blokir tanggal mentor (libur, ujian, dll). Slot di tanggal itu tidak muncul di pencarian. */
class DateBlockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            DateBlock::where('mentor_id', $request->user()->id)
                ->where('date', '>=', now()->subDay()->toDateString())
                ->orderBy('date')
                ->get()
        );
    }

    public function store(Request $request, SlotService $slots): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()],
            'reason' => ['nullable', 'string', 'max:200'],
        ], [
            'date.after_or_equal' => 'Tanggal blokir tidak boleh di masa lalu.',
            'date.before_or_equal' => 'Tanggal blokir maksimal satu tahun ke depan.',
        ]);

        $mentorId = $request->user()->id;

        if (DateBlock::where('mentor_id', $mentorId)->where('date', $data['date'])->exists()) {
            throw ValidationException::withMessages(['date' => 'Tanggal ini sudah diblokir.']);
        }

        // Sesi aktif di tanggal itu (menurut zona waktu mentor) harus diselesaikan atau dibatalkan dulu.
        $tz = $slots->mentorTimezone(MentorProfile::with('availabilities')->findOrFail($mentorId));
        $from = Carbon::parse($data['date'], $tz)->startOfDay()->utc();
        $to = $from->copy()->addDay();

        $hasSession = Booking::where('mentor_id', $mentorId)
            ->whereIn('status', Booking::ACTIVE)
            ->where('start_at', '>=', $from)
            ->where('start_at', '<', $to)
            ->exists();

        if ($hasSession) {
            throw ValidationException::withMessages(['date' => 'Ada sesi aktif di tanggal ini. Selesaikan atau batalkan dulu.']);
        }

        $block = DateBlock::create([
            'mentor_id' => $mentorId,
            'date' => $data['date'],
            'reason' => $data['reason'] ?? null,
        ]);

        return response()->json(['message' => 'Tanggal diblokir.', 'date_block' => $block], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        DateBlock::where('mentor_id', $request->user()->id)->findOrFail($id)->delete();

        return response()->json(['message' => 'Blokir tanggal dihapus.']);
    }
}
