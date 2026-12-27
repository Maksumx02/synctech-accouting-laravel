<?php

namespace App\Enums;

enum PartUsageStatus: string
{
    case RESERVED = 'RESERVED';
    case INSTALLED = 'INSTALLED';
    case UNRESERVED = 'UNRESERVED';
    case INVOICED = 'INVOICED';
}
