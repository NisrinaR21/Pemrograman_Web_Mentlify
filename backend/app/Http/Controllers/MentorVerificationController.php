<?php

namespace App\Http\Controllers;

use App\Models\VerificationSubmission;
use App\Support\EncryptedDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MentorVerificationController extends Controller
{
    private const MAX_SUBMISSIONS = 3;

    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->mentorProfile;

        if (! $profile) {
            return response()->json([
                'verification_status' => 'belum',
                'submission_count' => 0,
                'remaining_submissions' => self::MAX_SUBMISSIONS,
                'latest_submission' => null,
            ]);
        }

        $latest = VerificationSubmission::where('mentor_id', $profile->user_id)
            ->latest('id')
            ->first();

        $status = ($latest === null && (int) $profile->submission_count === 0 && $profile->verification_status === 'menunggu')
            ? 'belum'
            : $profile->verification_status;

        return response()->json([
            'verification_status' => $status,
            'submission_count' => $profile->submission_count,
            'remaining_submissions' => max(0, self::MAX_SUBMISSIONS - $profile->submission_count),
            'latest_submission' => $latest ? [
                'id' => $latest->id,
                'document_type' => $latest->document_type,
                'status' => $latest->status,
                'review_note' => $latest->review_note,
                'submitted_at' => $latest->created_at,
                'reviewed_at' => $latest->reviewed_at,
            ] : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mentor_type' => ['required', 'in:mahasiswa,alumni'],
            'document_type' => ['required', 'in:ktm,ijazah'],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'document.mimes' => 'Berkas harus berformat PDF, JPG, atau PNG.',
            'document.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        $profile = $request->user()->mentorProfile()->firstOrCreate([]);
        $profile->refresh();

        if ($profile->verification_status === 'disetujui') {
            return response()->json(['message' => 'Akun mentor kamu sudah terverifikasi.'], 409);
        }

        $hasPending = VerificationSubmission::where('mentor_id', $profile->user_id)
            ->where('status', 'menunggu')
            ->exists();

        if ($hasPending) {
            return response()->json(['message' => 'Pengajuan kamu masih menunggu tinjauan admin.'], 409);
        }

        if ($profile->submission_count >= self::MAX_SUBMISSIONS) {
            return response()->json([
                'message' => 'Batas pengajuan habis. Hanya System Administrator yang dapat membukanya kembali.',
            ], 403);
        }

        $path = EncryptedDocument::storeUploaded($request->file('document'), 'verification/'.$profile->user_id);

        $submission = DB::transaction(function () use ($profile, $data, $path) {
            $submission = VerificationSubmission::create([
                'mentor_id' => $profile->user_id,
                'document_type' => $data['document_type'],
                'document_path' => $path,
            ]);

            $profile->mentor_type = $data['mentor_type'];
            $profile->verification_status = 'menunggu';
            $profile->submission_count = $profile->submission_count + 1;
            $profile->save();

            return $submission;
        });

        return response()->json([
            'message' => 'Berkas terkirim. Menunggu tinjauan admin.',
            'submission' => [
                'id' => $submission->id,
                'document_type' => $submission->document_type,
                'status' => $submission->fresh()->status,
            ],
            'remaining_submissions' => max(0, self::MAX_SUBMISSIONS - $profile->submission_count),
        ], 201);
    }
}
