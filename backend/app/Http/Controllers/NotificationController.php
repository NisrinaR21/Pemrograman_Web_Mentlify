<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesRuleErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    use HandlesRuleErrors;

    public function index(Request $request): JsonResponse
    {
        $uid = $request->user()->id;
        $q = DB::table('app_notifications')->where('user_id', $uid)->orderByDesc('id');

        if ($request->boolean('unread')) {
            $q->whereNull('read_at');
        }

        $page = $q->paginate(20);

        return response()->json([
            'unread_count' => DB::table('app_notifications')->where('user_id', $uid)->whereNull('read_at')->count(),
            'data' => collect($page->items())->map(fn ($n) => $this->present($n))->values(),
            'meta' => $this->pageMeta($page),
        ]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $n = DB::table('app_notifications')->where('user_id', $request->user()->id)->find($id);

        if (! $n) {
            return response()->json(['message' => 'Notifikasi tidak ditemukan.'], 404);
        }

        if (! $n->read_at) {
            DB::table('app_notifications')->where('id', $id)->update(['read_at' => now()]);
        }

        return response()->json(['notification' => $this->present(DB::table('app_notifications')->find($id))]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $n = DB::table('app_notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'Semua notifikasi ditandai sudah dibaca.', 'updated' => $n]);
    }

    private function present(object $n): array
    {
        return [
            'id' => (int) $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'data' => $n->data ? json_decode($n->data, true) : null,
            'read' => $n->read_at !== null,
            'created_at' => \Carbon\Carbon::parse($n->created_at)->utc()->toIso8601String(),
        ];
    }
}
