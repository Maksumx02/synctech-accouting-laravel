<?php

namespace App\Models;

use App\Enums\SalesItemType;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesInvoiceItem extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'item_type' => SalesItemType::class,
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'unit_hpp' => 'decimal:2',
            'line_total' => 'decimal:2',
            'warranty_days' => 'integer',
            'warranty_expires_at' => 'date',
            'synced_at' => 'datetime',
        ];
    }

    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function ticketPartUsage(): BelongsTo
    {
        return $this->belongsTo(TicketPartUsage::class, 'ticket_part_usage_id');
    }
}
