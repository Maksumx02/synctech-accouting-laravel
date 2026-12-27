<?php

namespace App\Enums;

enum PartRequestStatus: string
{
    case REQUESTED = 'REQUESTED';
    case CUSTOMER_CONFIRMED = 'CUSTOMER_CONFIRMED';
    case APPROVED_SPV = 'APPROVED_SPV';
    case REJECTED = 'REJECTED';
    case PO_CREATED = 'PO_CREATED';
    case RECEIVED = 'RECEIVED';
    case CANCELLED = 'CANCELLED';
}
