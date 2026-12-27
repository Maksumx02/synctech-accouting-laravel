<?php

namespace App\Enums;

enum TicketStatus: string
{
    case MASUK = 'MASUK';
    case DIKERJAKAN = 'DIKERJAKAN';
    case DIAGNOSA = 'DIAGNOSA';
    case MENUNGGU_PART = 'MENUNGGU_PART';
    case PERBAIKAN = 'PERBAIKAN';
    case RUNNING_TEST = 'RUNNING_TEST';
    case SELESAI = 'SELESAI';
    case LUNAS = 'LUNAS';
    case BATAL = 'BATAL';

    public function portalLabel(): string
    {
        return match ($this) {
            self::MASUK => 'Diterima',
            self::DIKERJAKAN, self::DIAGNOSA => 'Sedang Dicek',
            self::MENUNGGU_PART => 'Menunggu Part',
            self::PERBAIKAN => 'Perbaikan',
            self::RUNNING_TEST => 'Quality Control Akhir',
            self::SELESAI => 'Selesai Siap Diambil',
            self::LUNAS => 'Sudah Diambil',
            self::BATAL => 'Dibatalkan',
        };
    }

    public function adminLabel(): string
    {
        return match ($this) {
            self::MASUK => 'Order Masuk',
            self::DIKERJAKAN => 'Proses Teknisi',
            self::DIAGNOSA => 'Diagnosa',
            self::MENUNGGU_PART => 'Menunggu Part',
            self::PERBAIKAN => 'Perbaikan',
            self::RUNNING_TEST => 'Uji QC',
            self::SELESAI => 'Siap Ditagih',
            self::LUNAS => 'Lunas',
            self::BATAL => 'Dibatalkan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MASUK => 'bg-slate-100 text-slate-700',
            self::DIKERJAKAN => 'bg-blue-100 text-blue-700',
            self::DIAGNOSA => 'bg-indigo-100 text-indigo-700',
            self::MENUNGGU_PART => 'bg-amber-100 text-amber-800',
            self::PERBAIKAN => 'bg-sky-100 text-sky-700',
            self::RUNNING_TEST => 'bg-purple-100 text-purple-700',
            self::SELESAI => 'bg-emerald-100 text-emerald-700',
            self::LUNAS => 'bg-green-100 text-green-800',
            self::BATAL => 'bg-rose-100 text-rose-700',
        };
    }
}
