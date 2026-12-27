<?php

namespace App\Enums;

enum SalesInvoiceStatus: string
{
    case UNPAID = 'UNPAID';
    case PARTIAL = 'PARTIAL';
    case PAID = 'PAID';
    case VOIDED = 'VOIDED';
}
