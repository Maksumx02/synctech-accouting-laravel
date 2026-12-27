<?php

namespace App\Models;

use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringExpenseSchedule extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'due_day_of_month' => 'integer',
            'reminder_days_before' => 'integer',
            'estimated_amount' => 'decimal:2',
            'last_reminded_at' => 'datetime',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'expense_account_id');
    }
}
