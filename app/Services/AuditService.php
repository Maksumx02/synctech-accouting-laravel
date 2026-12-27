<?php

namespace App\Services;

use App\Enums\SyncStatus;
use App\Models\AuditLog;
use App\Models\User;

class AuditService
{
    /**
     * @param  array<string, mixed>|null  $beforeData
     * @param  array<string, mixed>|null  $afterData
     */
    public function log(
        ?User $actor,
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?string $reason = null,
        ?array $beforeData = null,
        ?array $afterData = null,
        ?string $ipAddress = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'actor_role' => $actor ? $actor->role->value : 'SYSTEM',
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'reason' => $reason,
            'before_data' => $beforeData,
            'after_data' => $afterData,
            'ip_address' => $ipAddress,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);
    }
}
