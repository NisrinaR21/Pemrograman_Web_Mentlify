<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Hanya super admin. */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'target_type' => ['nullable', 'string', 'max:100'],
        ]);

        $q = AuditLog::query()->orderByDesc('id');

        if (! empty($data['action'])) {
            $q->where('action', $data['action']);
        }

        if (! empty($data['target_type'])) {
            $q->where('target_type', $data['target_type']);
        }

        return response()->json($q->paginate(50));
    }

    public function verify(AuditLogger $audit): JsonResponse
    {
        return response()->json($audit->verify());
    }
}
