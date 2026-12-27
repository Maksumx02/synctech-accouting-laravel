<?php

namespace App\Enums;

enum UserRole: string
{
    case TEKNISI = 'TEKNISI';
    case ADMIN_KASIR = 'ADMIN_KASIR';
    case SPV = 'SPV';
    case MANAGER = 'MANAGER';
    case OWNER = 'OWNER';
    case DEVELOPER = 'DEVELOPER';

    public function label(): string
    {
        return match ($this) {
            self::TEKNISI => 'Teknisi',
            self::ADMIN_KASIR => 'Admin / Kasir',
            self::SPV => 'SPV',
            self::MANAGER => 'Manager',
            self::OWNER => 'Owner',
            self::DEVELOPER => 'Developer (Audit)',
        };
    }
}
