<?php

namespace App\Http\Controllers;

use App\Models\Availability;
use App\Services\GamificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AvailabilityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $slots = Availability::where('mentor_id', $request->user()->id)
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();

        return response()->json($slots);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'day_of_week' => ['required', 'integer', 'between:1,7'], // 1 = Senin ... 7 = Minggu
            'start_time' => ['required', 'regex:/^([01]\d|2[0-3]):00$/'],
            'end_time' => ['required', 'regex:/^(0[1-9]|1\d|2[0-3]|24):00$/'],
            'is_recurring' => ['sometimes', 'boolean'],
            'timezone' => ['required', 'in:WIB,WITA,WIT'],
        ], [
            'start_time.regex' => 'Jam mulai harus berformat HH:00 (menit harus 00).',
            'end_time.regex' => 'Jam selesai harus berformat HH:00 (menit harus 00), maksimal 24:00.',
        ]);

        // Format HH:MM berpadding nol, jadi perbandingan string sama dengan perbandingan waktu.
        if (strcmp($data['end_time'], $data['start_time']) <= 0) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai harus setelah jam mulai dan tidak melewati tengah malam.',
            ]);
        }

        $mentorId = $request->user()->id;

        // Satu mentor memakai satu zona waktu untuk seluruh jadwalnya.
        $otherTimezone = Availability::where('mentor_id', $mentorId)
            ->where('timezone', '!=', $data['timezone'])
            ->exists();

        if ($otherTimezone) {
            throw ValidationException::withMessages([
                'timezone' => 'Semua jadwal harus memakai zona waktu yang sama.',
            ]);
        }

        $start = $data['start_time'].':00';
        $end = $data['end_time'].':00';

        $overlap = Availability::where('mentor_id', $mentorId)
            ->where('day_of_week', $data['day_of_week'])
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_time' => 'Jadwal bertumpuk dengan slot yang sudah ada di hari yang sama.',
            ]);
        }

        $slot = Availability::create([
            'mentor_id' => $mentorId,
            'day_of_week' => $data['day_of_week'],
            'start_time' => $start,
            'end_time' => $end,
            'is_recurring' => $data['is_recurring'] ?? true,
            'timezone' => $data['timezone'],
        ]);

        app(GamificationService::class)->syncMissions($request->user());

        return response()->json([
            'message' => 'Jadwal ditambahkan.',
            'availability' => $slot,
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        // Dibatasi ke milik mentor sendiri agar tidak bisa menghapus jadwal orang lain.
        $slot = Availability::where('mentor_id', $request->user()->id)->findOrFail($id);
        $slot->delete();

        return response()->json(['message' => 'Jadwal dihapus.']);
    }
}
