<?php

namespace App\Http\Controllers;

use App\Services\InternalSyncService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncApiController extends Controller
{
    public function __construct(private readonly InternalSyncService $sync) {}

    public function pending(Request $request): JsonResponse
    {
        $limit = max(1, min(500, (int) $request->query('limit', 200)));

        return response()->json($this->sync->getPendingRecords($limit));
    }

    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'records' => ['required', 'array'],
        ]);

        return response()->json($this->sync->applyRecords($data['records']));
    }

    public function markSynced(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
        ]);

        return response()->json([
            'marked' => $this->sync->markSynced($data['ids']),
        ]);
    }

    public function delta(Request $request): JsonResponse
    {
        $sinceRaw = $request->query('since');
        $since = $sinceRaw ? Carbon::parse((string) $sinceRaw) : null;
        $limit = max(1, min(500, (int) $request->query('limit', 200)));

        return response()->json($this->sync->getDeltaSince($since, $limit));
    }
}
