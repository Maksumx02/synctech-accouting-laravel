<?php

namespace App\Enums;

enum ItemEntityType: string
{
    case BARANG_DAGANG = 'BARANG_DAGANG';
    case BARANG_OPERASIONAL = 'BARANG_OPERASIONAL';
    case BARANG_SERVIS = 'BARANG_SERVIS';
}
