<?php

namespace App\Models;

use App\Enums\AIProvider;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AIResponseCache extends Model
{
    use HasUuids;

    protected $table = 'ai_response_caches';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'ai_provider' => AIProvider::class,
            'hit_count' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
