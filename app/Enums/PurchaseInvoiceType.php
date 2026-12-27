<?php

namespace App\Enums;

enum PurchaseInvoiceType: string
{
    case SPAREPART_INVENTORY = 'SPAREPART_INVENTORY';
    case OPERATIONAL_EXPENSE = 'OPERATIONAL_EXPENSE';
}
