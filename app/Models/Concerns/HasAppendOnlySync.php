<?php

namespace App\Models\Concerns;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use RuntimeException;

trait HasAppendOnlySync
{
    use HasUuids;

    public static function bootHasAppendOnlySync(): void
    {
        static::creating(function ($model): void {
            if (empty($model->node_origin)) {
                $model->node_origin = config('synchtech.node_origin', 'PC');
            }
            if (empty($model->sync_status)) {
                $model->sync_status = SyncStatus::PENDING->value;
            }
            if (empty($model->created_at)) {
                $model->created_at = now();
            }
        });

        static::updating(function ($model): void {
            $dirty = array_keys($model->getDirty());
            $allowed = ['sync_status', 'synced_at'];
            $disallowed = array_diff($dirty, $allowed);

            if (! empty($disallowed)) {
                throw new RuntimeException(
                    sprintf(
                        'Tabel append-only %s bersifat immutable; kolom [%s] tidak boleh diubah.',
                        $model->getTable(),
                        implode(', ', $disallowed)
                    )
                );
            }
        });

        static::deleting(function ($model): void {
            throw new RuntimeException(
                sprintf('Tabel append-only %s bersifat immutable dan tidak dapat dihapus.', $model->getTable())
            );
        });
    }
}
