<?php

namespace App\Http\Controllers;

use App\Models\MentorProfile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Models\VerificationSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AdminVerificationController extends Controller
{
    public function __construct(private AuditLogger $audit)
    {
    }

    /** Antrean pengajuan. Default: yang masih menunggu, terlama dulu. */
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu');

        abort_unless(in_array($status, ['menunggu', 'disetujui', 'ditolak', 'semua'], true), 422, 'Status tidak valid.');

        $query = VerificationSubmission::query()
            ->join('users', 'users.id', '=', 'verification_submissions.mentor_id')
            ->join('mentor_profiles', 'mentor_profiles.user_id', '=', 'verification_submissions.mentor_id')
            ->select([
                'verification_submissions.id',
                'verification_submissions.mentor_id',
                'users.name as mentor_name',
                'users.email as mentor_email',
                'users.campus',
                'mentor_profiles.mentor_type',
                'verification_submissions.document_type',
                'verification_submissions.status',
                'verification_submissions.review_note',
                'verification_submissions.created_at as submitted_at',
                'verification_submissions.reviewed_at',
            ])
            ->orderBy('verification_submissions.created_at');

        if ($status !== 'semua') {
            $query->where('verification_submissions.status', $status);
        }

        return response()->json($query->paginate(20));
    }

    /** Menampilkan berkas privat (hanya admin). */
    public function document(int $id): Response
    {
        $submission = VerificationSubmission::findOrFail($id);

        abort_unless(Storage::exists($submission->document_path), 404, 'Berkas tidak ditemukan.');

        return Storage::response($submission->document_path);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->review($request, $id, 'disetujui', null);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'review_note' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'review_note.required' => 'Catatan penolakan wajib diisi.',
            'review_note.min' => 'Catatan penolakan minimal 10 karakter.',
        ]);

        return $this->review($request, $id, 'ditolak', $data['review_note']);
    }

    private function review(Request $request, int $id, string $result, ?string $note): JsonResponse
    {
        $outcome = DB::transaction(function () use ($request, $id, $result, $note) {
            $submission = VerificationSubmission::lockForUpdate()->find($id);

            if (! $submission) {
                return 404;
            }

            if ($submission->status !== 'menunggu') {
                return 409;
            }

            $submission->status = $result;
            $submission->review_note = $note;
            $submission->reviewed_by = $request->user()->id;
            $submission->reviewed_at = now();
            $submission->save();

            DB::table('mentor_profiles')
                ->where('user_id', $submission->mentor_id)
                ->update(['verification_status' => $result, 'updated_at' => now()]);

            // Mentor yang disetujui otomatis mendapat profil mentee dan dompet (proposal 3.4.2).
            if ($result === 'disetujui') {
                User::find($submission->mentor_id)?->menteeProfile()->firstOrCreate([]);
            }

            $this->audit->record(
                $request->user(),
                $result === 'disetujui' ? 'verifikasi.setujui' : 'verifikasi.tolak',
                'verification_submission',
                $submission->id,
                ['mentor_id' => $submission->mentor_id, 'note' => $note]
            );

            return 200;
        });

        return match ($outcome) {
            404 => response()->json(['message' => 'Pengajuan tidak ditemukan.'], 404),
            409 => response()->json(['message' => 'Pengajuan ini sudah ditinjau.'], 409),
            default => response()->json([
                'message' => $result === 'disetujui' ? 'Mentor disetujui.' : 'Pengajuan ditolak.',
                'submission_id' => $id,
                'status' => $result,
            ]),
        };
    }

    /**
     * Super admin membuka kembali verifikasi mentor yang sudah 3 kali ditolak (batas 3 kali di proposal).
     * Hitungan pengajuan di-reset dan mentor boleh mengunggah lagi.
     */
    public function reopen(Request $request, int $mentorId): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'reason.required' => 'Alasan membuka kembali verifikasi wajib diisi.',
            'reason.min' => 'Alasan minimal 10 karakter.',
        ]);

        $outcome = DB::transaction(function () use ($request, $mentorId, $data) {
            $profile = MentorProfile::lockForUpdate()->find($mentorId);

            if (! $profile) {
                return 404;
            }

            if ($profile->verification_status !== 'ditolak' || $profile->submission_count < 3) {
                return 409;
            }

            $before = $profile->submission_count;
            $profile->submission_count = 0;
            $profile->save();

            $this->audit->record($request->user(), 'verifikasi.buka_kembali', 'mentor_profile', $mentorId, [
                'reason' => $data['reason'],
                'submission_count_before' => $before,
            ]);

            return 200;
        });

        return match ($outcome) {
            404 => response()->json(['message' => 'Mentor tidak ditemukan.'], 404),
            409 => response()->json(['message' => 'Verifikasi hanya bisa dibuka kembali untuk mentor yang sudah 3 kali ditolak.'], 409),
            default => response()->json(['message' => 'Verifikasi dibuka kembali. Mentor bisa mengunggah dokumen lagi.']),
        };
    }
}
