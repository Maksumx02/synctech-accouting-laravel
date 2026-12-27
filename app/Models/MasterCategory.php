<?php

namespace App\Models;

use App\Enums\ItemEntityType;
use App\Enums\OperationalSubType;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterCategory extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entity_type' => ItemEntityType::class,
            'operational_subtype' => OperationalSubType::class,
            'is_sparepart' => 'boolean',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function parameterDefinitions(): HasMany
    {
        return $this->hasMany(CategoryParameterDefinition::class, 'category_id')->orderBy('param_order');
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'category_id');
    }
}
