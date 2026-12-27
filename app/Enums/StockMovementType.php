<?php

namespace App\Enums;

enum StockMovementType: string
{
    case PURCHASE_IN = 'PURCHASE_IN';
    case RESERVE_TO_TICKET = 'RESERVE_TO_TICKET';
    case UNRESERVE_TO_STOCK = 'UNRESERVE_TO_STOCK';
    case SALE_OUT = 'SALE_OUT';
    case VOID_RESTORE = 'VOID_RESTORE';
    case OPNAME_ADJUSTMENT = 'OPNAME_ADJUSTMENT';
    case RMA_REPLACEMENT = 'RMA_REPLACEMENT';
}
