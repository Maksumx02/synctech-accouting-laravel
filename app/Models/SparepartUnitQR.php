<?php

namespace App\Models;

use App\Enums\SparepartQRStatus;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SparepartUnitQR extends Model
{
    use HasUuidAndSync;

    protected $table = 'sparepart_unit_qrs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unit_hpp' => 'decimal:2',
            'status' => SparepartQRStatus::class,
            'synced_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function purchaseInvoiceItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceItem::class, 'purchase_invoice_item_id');
    }

    public function currentTicket(): BelongsTo
    {
        return $this->belongsTo(ServiceTicket::class, 'current_ticket_id');
    }
}
