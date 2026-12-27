<?php

namespace App\Models;

use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerDevice extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(MasterBrand::class, 'brand_id');
    }

    public function deviceType(): BelongsTo
    {
        return $this->belongsTo(MasterDeviceType::class, 'device_type_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(ServiceTicket::class, 'device_id');
    }
}
