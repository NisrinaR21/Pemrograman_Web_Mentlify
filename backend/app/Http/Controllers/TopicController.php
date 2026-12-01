<?php

namespace App\Http\Controllers;

use App\Models\Topic;
use App\Models\User;
use App\Services\GamificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TopicController extends Controller
{
    // Daftar semua topik (publik).
    public function index(): JsonResponse
    {
        return response()->json(
            Topic::orderBy('category')->orderBy('name')->get(['id', 'name', 'category'])
        );
    }

    // Topik milik pengguna yang sedang login (mentor = keahlian, mentee = minat).
    public function mine(Request $request): JsonResponse
    {
        $profile = $this->profileFor($request->user());

        if (! $profile) {
            return $this->noProfile();
        }

        return response()->json($profile->topics()->orderBy('name')->get());
    }

    public function syncMine(Request $request): JsonResponse
    {
        $profile = $this->profileFor($request->user());

        if (! $profile) {
            return $this->noProfile();
        }

        $data = $request->validate([
            'topic_ids' => ['present', 'array'],
            'topic_ids.*' => ['integer', 'distinct', 'exists:topics,id'],
        ]);

        $profile->topics()->sync($data['topic_ids']);
        app(GamificationService::class)->syncMissions($request->user());

        return response()->json([
            'message' => 'Topik tersimpan.',
            'topics' => $profile->topics()->orderBy('name')->get(),
        ]);
    }

    private function profileFor(User $user)
    {
        return match ($user->role) {
            'mentor' => $user->mentorProfile,
            'mentee' => $user->menteeProfile,
            default => null,
        };
    }

    private function noProfile(): JsonResponse
    {
        return response()->json(['message' => 'Akun ini tidak memiliki profil topik.'], 403);
    }
}
