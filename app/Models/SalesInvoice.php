<?php

namespace App\Models;

use App\Enums\SalesInvoiceStatus;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesInvoice extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'service_subtotal' => 'decimal:2',
            'parts_subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'is_pkp' => 'boolean',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'dp_deducted_amount' => 'decimal:2',
            'net_payable_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'receivable_amount' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'due_date' => 'date',
            'total_hpp' => 'decimal:2',
            'status' => SalesInvoiceStatus::class,
            'voided_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(ServiceTicket::class, 'ticket_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class, 'sales_invoice_id');
    }

    public function paymentSplits(): HasMany
    {
        return $this->hasMany(PaymentSplit::class, 'sales_invoice_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class, 'sales_invoice_id')->latest('return_date');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function voidJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'void_journal_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
