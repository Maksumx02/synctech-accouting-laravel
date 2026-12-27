<?php

namespace App\Enums;

enum PartCostBearer: string
{
    case CUSTOMER = 'CUSTOMER';
    case WARRANTY_SHOP = 'WARRANTY_SHOP';
    case SHOP_INTERNAL = 'SHOP_INTERNAL';
    case TECHNICIAN_DEDUCTION = 'TECHNICIAN_DEDUCTION';

    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER => 'Pelanggan (Tagihan Servis)',
            self::WARRANTY_SHOP => 'Garansi Toko (RMA)',
            self::SHOP_INTERNAL => 'Tanggungan Toko (Internal)',
            self::TECHNICIAN_DEDUCTION => 'Tanggungan Teknisi (Potong Honor/Gaji)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::CUSTOMER => 'Pelanggan',
            self::WARRANTY_SHOP => 'Garansi Toko',
            self::SHOP_INTERNAL => 'Tanggungan Toko',
            self::TECHNICIAN_DEDUCTION => 'Potong Teknisi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::CUSTOMER => 'bg-blue-50 text-blue-800 border-blue-200',
            self::WARRANTY_SHOP => 'bg-purple-50 text-purple-800 border-purple-200',
            self::SHOP_INTERNAL => 'bg-amber-50 text-amber-800 border-amber-200',
            self::TECHNICIAN_DEDUCTION => 'bg-rose-50 text-rose-800 border-rose-200',
        };
    }
}
