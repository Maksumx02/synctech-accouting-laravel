<?php

namespace App\Models;

use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceTicket extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'ticket_type' => TicketType::class,
            'status' => TicketStatus::class,
            'is_under_warranty' => 'boolean',
            'unit_left_at_shop' => 'boolean',
            'is_interrupted_finish' => 'boolean',
            'estimated_service_fee' => 'decimal:2',
            'estimated_part_cost' => 'decimal:2',
            'running_test_duration_minutes' => 'integer',
            'claimed_at' => 'datetime',
            'diagnosed_at' => 'datetime',
            'estimated_due_at' => 'datetime',
            'customer_confirmed_at' => 'datetime',
            'running_test_started_at' => 'datetime',
            'running_test_completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(CustomerDevice::class, 'device_id');
    }

    public function deviceType(): BelongsTo
    {
        return $this->belongsTo(MasterDeviceType::class, 'device_type_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(MasterBrand::class, 'brand_id');
    }

    public function parentSalesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'parent_sales_invoice_id');
    }

    public function interruptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interrupted_by_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class, 'ticket_id')->orderBy('changed_at');
    }

    public function partRequests(): HasMany
    {
        return $this->hasMany(TicketPartRequest::class, 'ticket_id');
    }

    public function partUsages(): HasMany
    {
        return $this->hasMany(TicketPartUsage::class, 'ticket_id');
    }

    public function downPaymentNotes(): HasMany
    {
        return $this->hasMany(DownPaymentNote::class, 'ticket_id');
    }

    public function salesInvoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class, 'ticket_id');
    }
}
