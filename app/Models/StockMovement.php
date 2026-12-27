<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\HasAppendOnlySync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasAppendOnlySync;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'movement_type' => StockMovementType::class,
            'qty_delta' => 'integer',
            'reserved_delta' => 'integer',
            'unit_cost_hpp' => 'decimal:2',
            'synced_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
