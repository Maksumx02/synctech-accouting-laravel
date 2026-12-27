<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case CASH = 'CASH';
    case BANK_TRANSFER = 'BANK_TRANSFER';
    case QRIS = 'QRIS';
    case CREDIT_AP = 'CREDIT_AP';
    case RECEIVABLE_AR = 'RECEIVABLE_AR';
}
