<?php

namespace App\Services;

/**
 * Filter sanitasi PII wajib sebelum prompt dikirim ke API Cloud Google Gemini.
 * Menghapus nama berlabel, alamat, HPP/nominal keuangan, email, nomor HP & nominal uang.
 */
final class PIISanitizer
{
    /**
     * @param  list<string>  $extraRedactions
     */
    public static function sanitize(string $text, array $extraRedactions = []): string
    {
        $result = $text;

        foreach ($extraRedactions as $item) {
            $cleaned = trim($item);
            if (strlen($cleaned) >= 3) {
                $result = preg_replace('/'.preg_quote($cleaned, '/').'/iu', '[DIHAPUS]', $result) ?? $result;
            }
        }

        // Nama berlabel
        $result = preg_replace(
            '/\b(nama(?:\s+pelanggan|\s+customer|\s+user|\s+teknisi)?|pelanggan|customer|a\/n)\s*[:=]\s*[^\n,;]+/iu',
            '$1: [NAMA_DIHAPUS]',
            $result
        ) ?? $result;

        // Alamat
        $result = preg_replace(
            '/\b(alamat|address|jl\.|jalan|rt\s*\d+|rw\s*\d+)\s*[:=]?\s*[^\n,;]+/iu',
            '[ALAMAT_DIHAPUS]',
            $result
        ) ?? $result;

        // HPP / modal / margin / laba / omzet
        $result = preg_replace(
            '/\b(hpp|harga\s+modal|harga\s+beli|modal|margin\s+kotor|laba\s+bersih|omzet)\s*[:=]?\s*(?:rp\.?\s*)?[\d.,]+\s*(?:rb|ribu|jt|juta|k)?/iu',
            '[DATA_KEUANGAN_DIHAPUS]',
            $result
        ) ?? $result;

        // Email
        $result = preg_replace(
            '/\b[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}\b/',
            '[EMAIL_DIHAPUS]',
            $result
        ) ?? $result;

        // Nomor HP Indonesia
        $result = preg_replace(
            '/(?:\+?62|0)[\s\-]?8(?:[\d][\s\-]?){7,12}\d/',
            '[NO_HP_DIHAPUS]',
            $result
        ) ?? $result;

        // Nominal uang
        $result = preg_replace(
            '/(?:rp\.?|idr)\s*[\d.,]+(?:\s*(?:rb|ribu|jt|juta|k))?\b|\b\d{1,3}(?:[.,]\d{3})+\s*(?:rupiah)?\b|\b\d+(?:[.,]\d+)?\s*(?:rb|ribu|jt|juta)\b/iu',
            '[NOMINAL_DIHAPUS]',
            $result
        ) ?? $result;

        $result = preg_replace('/[ \t]{2,}/', ' ', $result) ?? $result;

        return trim($result);
    }
}
