<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SyncWatermark extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'last_synced_timestamp' => 'datetime',
            'last_push_at' => 'datetime',
            'last_pull_at' => 'datetime',
        ];
    }
}
