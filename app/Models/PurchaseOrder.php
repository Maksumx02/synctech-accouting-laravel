<?php

namespace App\Models;

use App\Enums\PartCostBearer;
use App\Enums\PurchaseOrderStatus;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'expected_arrival_date' => 'date',
            'cost_bearer' => PartCostBearer::class,
            'synced_at' => 'datetime',
        ];
    }

    public function partRequest(): BelongsTo
    {
        return $this->belongsTo(TicketPartRequest::class, 'ticket_part_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class, 'purchase_order_id');
    }
}
