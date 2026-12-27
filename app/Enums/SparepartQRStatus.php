<?php

namespace App\Enums;

enum SparepartQRStatus: string
{
    case ORDERED = 'ORDERED';
    case AVAILABLE = 'AVAILABLE';
    case RESERVED = 'RESERVED';
    case INSTALLED = 'INSTALLED';
    case RETURNED_TO_STOCK = 'RETURNED_TO_STOCK';
    case DEFECTIVE = 'DEFECTIVE';
}
