<?php

namespace App\Http\Controllers;

use App\Services\GamificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MentorProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->mentorProfile->load(['topics', 'user:id,name,email,campus,prodi,avatar_id']);

        return response()->json($profile);
    }

    public function update(Request $request, GamificationService $game): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'prodi' => ['sometimes', 'nullable', 'string', 'max:120'],
            'avatar_id' => ['sometimes', 'nullable', 'integer', 'between:1,12'],
            'mentor_type' => ['sometimes', 'in:mahasiswa,alumni'],
            'rate_per_session' => ['sometimes', 'integer', 'between:5,100'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $userFields = array_intersect_key($data, array_flip(['name', 'prodi', 'avatar_id']));
        if (! empty($userFields)) {
            $user->update($userFields);
        }

        $profileFields = array_intersect_key($data, array_flip(['mentor_type', 'rate_per_session', 'bio']));
        $profile = $user->mentorProfile;
        if (! empty($profileFields)) {
            $profile->update($profileFields);
        }

        $game->syncMissions($user->fresh());

        return response()->json([
            'message' => 'Profil mentor diperbarui.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'campus' => $user->campus,
                'prodi' => $user->prodi,
                'avatar_id' => $user->avatar_id,
            ],
            'profile' => $profile->fresh()->load('topics'),
        ]);
    }
}
