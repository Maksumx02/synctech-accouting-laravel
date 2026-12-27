<?php

namespace App\Models\Concerns;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

trait HasUuidAndSync
{
    use HasUuids;

    public static function bootHasUuidAndSync(): void
    {
        static::creating(function ($model): void {
            if (empty($model->node_origin)) {
                $model->node_origin = config('synchtech.node_origin', 'PC');
            }
            if (empty($model->sync_status)) {
                $model->sync_status = SyncStatus::PENDING->value;
            }
        });
    }
}
