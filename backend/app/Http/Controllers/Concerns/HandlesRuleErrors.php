<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\BookingException;
use Illuminate\Http\JsonResponse;

/** Mengubah pelanggaran aturan bisnis (BookingException) menjadi respons JSON dengan kode HTTP yang tepat. */
trait HandlesRuleErrors
{
    protected function run(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (BookingException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->status);
        }
    }

    protected function pageMeta($page): array
    {
        return [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ];
    }
}
