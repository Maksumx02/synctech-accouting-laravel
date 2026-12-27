<?php

namespace App\Enums;

enum DocumentStatus: string
{
    case POSTED = 'POSTED';
    case VOIDED = 'VOIDED';
}
