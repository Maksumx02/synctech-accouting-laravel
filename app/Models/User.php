<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasUuidAndSync, Notifiable;

    protected $fillable = [
        'username',
        'full_name',
        'role',
        'password',
        'qr_card_token',
        'pin_hash',
        'telegram_chat_id',
        'is_active',
        'last_login_at',
        'node_origin',
        'sync_status',
        'synced_at',
    ];

    protected $hidden = [
        'password',
        'pin_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(ServiceTicket::class, 'technician_id');
    }

    public function receivedTickets(): HasMany
    {
        return $this->hasMany(ServiceTicket::class, 'received_by_id');
    }
}
