<?php

namespace App\Enums;

enum DPStatus: string
{
    case ACTIVE = 'ACTIVE';
    case APPLIED = 'APPLIED';
    case REFUNDED_FULL = 'REFUNDED_FULL';
    case PARTIAL_CHECK_FEE = 'PARTIAL_CHECK_FEE';
    case FORFEITED_CHECK_FEE = 'FORFEITED_CHECK_FEE';
    case VOIDED = 'VOIDED';
}
