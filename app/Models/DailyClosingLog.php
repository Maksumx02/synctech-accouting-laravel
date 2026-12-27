<?php

namespace App\Models;

use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;

class DailyClosingLog extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'closing_date' => 'date',
            'total_revenue' => 'decimal:2',
            'total_cogs' => 'decimal:2',
            'total_operating_expense' => 'decimal:2',
            'net_profit' => 'decimal:2',
            'total_dp_received' => 'decimal:2',
            'total_dp_refunded' => 'decimal:2',
            'tickets_closed_count' => 'integer',
            'summary_payload' => 'array',
            'sent_to_owner_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
