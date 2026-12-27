<?php

namespace App\Models;

use App\Enums\PartCostBearer;
use App\Enums\PartUsageStatus;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketPartUsage extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_hpp_snapshot' => 'decimal:2',
            'unit_sell_price' => 'decimal:2',
            'cost_bearer' => PartCostBearer::class,
            'warranty_days' => 'integer',
            'usage_status' => PartUsageStatus::class,
            'reserved_at' => 'datetime',
            'unreserved_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(ServiceTicket::class, 'ticket_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function sparepartUnitQr(): BelongsTo
    {
        return $this->belongsTo(SparepartUnitQR::class, 'sparepart_unit_qr_id');
    }

    public function reservedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by_id');
    }

    public function unreservedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unreserved_by_id');
    }

    public function deductedPayrollRecord(): BelongsTo
    {
        return $this->belongsTo(PayrollRecord::class, 'deducted_payroll_record_id');
    }
}
