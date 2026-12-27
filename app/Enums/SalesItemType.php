<?php

namespace App\Enums;

enum SalesItemType: string
{
    case SERVICE_FEE = 'SERVICE_FEE';
    case SPAREPART = 'SPAREPART';
    case CHECK_FEE = 'CHECK_FEE';
}
