<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Helper aritmetika moneter presisi tinggi berbasis bcmath (skala 2, ROUND_HALF_UP).
 */
final class Money
{
    public const ZERO = '0.00';

    public static function normalize(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return self::ZERO;
        }

        if (is_int($value)) {
            return number_format($value, 2, '.', '');
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                throw new InvalidArgumentException('Nilai nominal tidak valid.');
            }

            return self::roundHalfUp(sprintf('%.8F', $value), 2);
        }

        $trimmed = trim($value);
        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed)) {
            throw new InvalidArgumentException("Format nominal tidak valid: {$value}");
        }

        return self::roundHalfUp($trimmed, 2);
    }

    public static function roundHalfUp(string $number, int $scale = 2): string
    {
        $negative = str_starts_with($number, '-');
        $abs = $negative ? substr($number, 1) : $number;
        $factor = '0.'.str_repeat('0', $scale).'5';
        $rounded = bcadd($abs, $factor, $scale);

        if ($negative && bccomp($rounded, '0', $scale) !== 0) {
            return '-'.$rounded;
        }

        return $rounded;
    }

    public static function add(string|int|float|null $a, string|int|float|null $b): string
    {
        return bcadd(self::normalize($a), self::normalize($b), 2);
    }

    public static function sub(string|int|float|null $a, string|int|float|null $b): string
    {
        return bcsub(self::normalize($a), self::normalize($b), 2);
    }

    public static function mul(string|int|float|null $a, string|int|float|null $b): string
    {
        $raw = bcmul(self::normalize($a), self::normalize($b), 6);

        return self::roundHalfUp($raw, 2);
    }

    public static function div(string|int|float|null $a, string|int|float|null $b): string
    {
        $normB = self::normalize($b);
        if (bccomp($normB, self::ZERO, 2) === 0) {
            throw new InvalidArgumentException('Pembagian dengan nol tidak diperbolehkan.');
        }
        $raw = bcdiv(self::normalize($a), $normB, 8);

        return self::roundHalfUp($raw, 2);
    }

    public static function compare(string|int|float|null $a, string|int|float|null $b): int
    {
        return bccomp(self::normalize($a), self::normalize($b), 2);
    }

    public static function isZero(string|int|float|null $value): bool
    {
        return bccomp(self::normalize($value), self::ZERO, 2) === 0;
    }

    public static function isPositive(string|int|float|null $value): bool
    {
        return bccomp(self::normalize($value), self::ZERO, 2) > 0;
    }

    public static function isNegative(string|int|float|null $value): bool
    {
        return bccomp(self::normalize($value), self::ZERO, 2) < 0;
    }

    public static function min(string|int|float|null $a, string|int|float|null $b): string
    {
        $normA = self::normalize($a);
        $normB = self::normalize($b);

        return bccomp($normA, $normB, 2) <= 0 ? $normA : $normB;
    }

    public static function abs(string|int|float|null $value): string
    {
        $norm = self::normalize($value);

        return str_starts_with($norm, '-') ? substr($norm, 1) : $norm;
    }

    public static function formatRp(string|int|float|null $value): string
    {
        $float = (float) self::normalize($value);
        $prefix = $float < 0 ? '-Rp ' : 'Rp ';

        return $prefix.number_format(abs($float), 0, ',', '.');
    }
}
