<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Str;

class FormTemplateService
{
    public const SETTINGS_KEY = 'form_templates';

    /**
     * @return array<string, mixed>
     */
    public function getCompanyProfile(): array
    {
        $defaults = [
            'name' => 'Synctech Solution',
            'tagline' => 'Spesialis Servis Laptop, Komputer & Sparepart',
            'npwp' => '',
            'address' => 'Jl Arif Rahman Hakim No122B, Gresik',
            'city' => 'Gresik',
            'cp1' => '089528053990',
            'cp2' => '089699810815',
            'email' => '',
            'website' => '',
            'bank_name' => '',
            'bank_account_no' => '',
            'bank_account_holder' => '',
            'qris_label' => 'QRIS Pembayaran',
            'logo_path' => null,
            'qris_image_path' => null,
        ];

        $stored = AppSetting::getValue('company_profile', []);

        return array_merge($defaults, is_array($stored) ? $stored : []);
    }

    public function imageToBase64(?string $relativePath): ?string
    {
        if (! $relativePath) {
            return null;
        }
        $clean = ltrim(str_replace(['\\', '..'], ['/', ''], $relativePath), '/');
        $fullPath = public_path($clean);
        if (! is_file($fullPath)) {
            return null;
        }
        $mime = mime_content_type($fullPath) ?: 'image/png';
        $bytes = @file_get_contents($fullPath);
        if ($bytes === false) {
            return null;
        }

        return "data:{$mime};base64,".base64_encode($bytes);
    }

    /**
     * @return array{width_mm: float, height_mm: float}
     */
    public function paperDimensionsMm(string $paperSize, string $orientation): array
    {
        $size = strtoupper($paperSize);
        $orient = strtolower($orientation) === 'portrait' ? 'portrait' : 'landscape';

        if ($size === '80MM') {
            return ['width_mm' => 80.0, 'height_mm' => 200.0];
        }

        if ($size === 'A4') {
            return $orient === 'landscape'
                ? ['width_mm' => 297.0, 'height_mm' => 210.0]
                : ['width_mm' => 210.0, 'height_mm' => 297.0];
        }

        // Default A5
        return $orient === 'landscape'
            ? ['width_mm' => 210.0, 'height_mm' => 148.0]
            : ['width_mm' => 148.0, 'height_mm' => 210.0];
    }

    /**
     * @param  array<string, mixed>  $template
     * @return array{0: mixed, 1: string}
     */
    public function domPdfPaper(array $template): array
    {
        $size = strtolower((string) ($template['paper_size'] ?? 'a5'));
        $orient = strtolower((string) ($template['orientation'] ?? 'landscape')) === 'portrait' ? 'portrait' : 'landscape';

        if ($size === '80mm') {
            // 80mm x 200mm in points (1mm = 2.83465pt)
            return [[0, 0, 226.77, 566.93], 'portrait'];
        }

        if (! in_array($size, ['a4', 'a5'], true)) {
            $size = 'a5';
        }

        return [$size, $orient];
    }

    public function terbilang(float|int|string $amount): string
    {
        $num = (int) round(abs((float) $amount));
        if ($num === 0) {
            return 'Nol Rupiah';
        }

        $prefix = ((float) $amount) < 0 ? 'Minus ' : '';

        return trim($prefix.$this->terbilangWords($num)).' Rupiah';
    }

    private function terbilangWords(int $num): string
    {
        $words = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
        if ($num < 12) {
            return $words[$num];
        }
        if ($num < 20) {
            return $this->terbilangWords($num - 10).' Belas';
        }
        if ($num < 100) {
            return trim($this->terbilangWords(intdiv($num, 10)).' Puluh '.$this->terbilangWords($num % 10));
        }
        if ($num < 200) {
            return trim('Seratus '.$this->terbilangWords($num - 100));
        }
        if ($num < 1000) {
            return trim($this->terbilangWords(intdiv($num, 100)).' Ratus '.$this->terbilangWords($num % 100));
        }
        if ($num < 2000) {
            return trim('Seribu '.$this->terbilangWords($num - 1000));
        }
        if ($num < 1000000) {
            return trim($this->terbilangWords(intdiv($num, 1000)).' Ribu '.$this->terbilangWords($num % 1000));
        }
        if ($num < 1000000000) {
            return trim($this->terbilangWords(intdiv($num, 1000000)).' Juta '.$this->terbilangWords($num % 1000000));
        }

        return trim($this->terbilangWords(intdiv($num, 1000000000)).' Miliar '.$this->terbilangWords($num % 1000000000));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function defaultTemplates(): array
    {
        $design = AppSetting::getValue('invoice_design', []);
        $terms = $design['footer_terms'] ?? 'Barang yang sudah dibeli tidak dapat dikembalikan kecuali klaim garansi sesuai masa berlaku.';

        return [
            [
                'id' => 'sales-a5-default',
                'name' => 'Faktur A5 Landscape (Standar Accurate)',
                'doc_type' => 'sales_invoice',
                'is_default' => true,
                'paper_size' => 'A5',
                'orientation' => 'landscape',
                'margin_mm' => 7,
                'header_height_mm' => 46,
                'footer_height_mm' => 44,
                'base_font_px' => 9,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 20, 'h' => 18, 'font_size' => 9, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 22, 'y' => 0, 'w' => 86, 'h' => 20, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Faktur / Garansi', 'x' => 116, 'y' => 0, 'w' => 18, 'h' => 18, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Sales Invoice', 'x' => 136, 'y' => 0, 'w' => 60, 'h' => 8, 'font_size' => 14, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl / Status', 'x' => 136, 'y' => 8, 'w' => 60, 'h' => 12, 'font_size' => 8.5, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 0, 'y' => 23, 'w' => 15, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Kepada', 'x' => 0, 'y' => 23, 'w' => 102, 'h' => 19, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'ref_ticket', 'type' => 'ref_ticket', 'label' => 'Ref Servis', 'x' => 104, 'y' => 23, 'w' => 92, 'h' => 21, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                ],
                'table_columns' => [
                    ['key' => 'no', 'label' => 'No', 'width_pct' => 6, 'align' => 'left', 'visible' => true],
                    ['key' => 'item_qr', 'label' => 'QR', 'width_pct' => 8, 'align' => 'center', 'visible' => false],
                    ['key' => 'description', 'label' => 'Deskripsi Barang / Jasa', 'width_pct' => 49, 'align' => 'left', 'visible' => true],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'right', 'visible' => true],
                    ['key' => 'price', 'label' => 'Harga', 'width_pct' => 14, 'align' => 'right', 'visible' => true],
                    ['key' => 'warranty', 'label' => 'Garansi', 'width_pct' => 9, 'align' => 'center', 'visible' => true],
                    ['key' => 'subtotal', 'label' => 'Subtotal', 'width_pct' => 15, 'align' => 'right', 'visible' => true],
                ],
                'footer_elements' => [
                    ['id' => 'terbilang', 'type' => 'terbilang', 'label' => 'Terbilang', 'x' => 0, 'y' => 2, 'w' => 112, 'h' => 10, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'totals_box', 'type' => 'totals_box', 'label' => 'Ringkasan Total', 'x' => 118, 'y' => 0, 'w' => 78, 'h' => 26, 'font_size' => 8.5, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'warranty_qr', 'type' => 'warranty_qr', 'label' => 'QR Garansi', 'x' => 0, 'y' => 14, 'w' => 18, 'h' => 18, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'payment_qris', 'type' => 'payment_qris', 'label' => 'QRIS Bayar', 'x' => 20, 'y' => 14, 'w' => 18, 'h' => 18, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'bank_info', 'type' => 'bank_info', 'label' => 'Rekening Bank', 'x' => 0, 'y' => 14, 'w' => 112, 'h' => 12, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'terms', 'type' => 'terms', 'label' => $terms, 'x' => 0, 'y' => 27, 'w' => 112, 'h' => 12, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Penerima / Pelanggan', 'x' => 118, 'y' => 27, 'w' => 36, 'h' => 14, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Hormat Kami', 'x' => 144, 'y' => 27, 'w' => 52, 'h' => 14, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                ],
            ],
            [
                'id' => 'sales-80mm',
                'name' => 'Struk Thermal 80mm',
                'doc_type' => 'sales_invoice',
                'is_default' => false,
                'paper_size' => '80mm',
                'orientation' => 'portrait',
                'margin_mm' => 4,
                'header_height_mm' => 38,
                'footer_height_mm' => 46,
                'base_font_px' => 8,
                'accent_color' => '#0f172a',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 26, 'y' => 0, 'w' => 20, 'h' => 12, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 0, 'y' => 13, 'w' => 72, 'h' => 12, 'font_size' => 7.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'NOTA PENJUALAN', 'x' => 0, 'y' => 25, 'w' => 72, 'h' => 5, 'font_size' => 9, 'bold' => true, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl / Status', 'x' => 0, 'y' => 30, 'w' => 72, 'h' => 8, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Faktur / Garansi', 'x' => 56, 'y' => 0, 'w' => 14, 'h' => 14, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 12, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Kepada', 'x' => 0, 'y' => 0, 'w' => 72, 'h' => 8, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'ref_ticket', 'type' => 'ref_ticket', 'label' => 'Ref Servis', 'x' => 0, 'y' => 0, 'w' => 72, 'h' => 8, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => false],
                ],
                'table_columns' => [
                    ['key' => 'no', 'label' => 'No', 'width_pct' => 8, 'align' => 'left', 'visible' => false],
                    ['key' => 'item_qr', 'label' => 'QR', 'width_pct' => 10, 'align' => 'center', 'visible' => false],
                    ['key' => 'description', 'label' => 'Item', 'width_pct' => 54, 'align' => 'left', 'visible' => true],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 12, 'align' => 'right', 'visible' => true],
                    ['key' => 'price', 'label' => 'Harga', 'width_pct' => 18, 'align' => 'right', 'visible' => false],
                    ['key' => 'warranty', 'label' => 'Grs', 'width_pct' => 10, 'align' => 'center', 'visible' => false],
                    ['key' => 'subtotal', 'label' => 'Total', 'width_pct' => 34, 'align' => 'right', 'visible' => true],
                ],
                'footer_elements' => [
                    ['id' => 'totals_box', 'type' => 'totals_box', 'label' => 'Ringkasan Total', 'x' => 0, 'y' => 0, 'w' => 72, 'h' => 18, 'font_size' => 8, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'warranty_qr', 'type' => 'warranty_qr', 'label' => 'QR Garansi', 'x' => 14, 'y' => 19, 'w' => 18, 'h' => 18, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'payment_qris', 'type' => 'payment_qris', 'label' => 'QRIS Bayar', 'x' => 40, 'y' => 19, 'w' => 18, 'h' => 18, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Terima kasih atas kepercayaan Anda.', 'x' => 0, 'y' => 39, 'w' => 72, 'h' => 6, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'terbilang', 'type' => 'terbilang', 'label' => 'Terbilang', 'x' => 0, 'y' => 0, 'w' => 72, 'h' => 6, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'bank_info', 'type' => 'bank_info', 'label' => 'Rekening Bank', 'x' => 0, 'y' => 0, 'w' => 72, 'h' => 8, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Kasir', 'x' => 0, 'y' => 0, 'w' => 36, 'h' => 10, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Pelanggan', 'x' => 36, 'y' => 0, 'w' => 36, 'h' => 10, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
            ],
            [
                'id' => 'receipt-a5-default',
                'name' => 'Tanda Terima Servis A5 Landscape',
                'doc_type' => 'service_receipt',
                'is_default' => true,
                'paper_size' => 'A5',
                'orientation' => 'landscape',
                'margin_mm' => 7,
                'header_height_mm' => 42,
                'footer_height_mm' => 34,
                'base_font_px' => 9,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 20, 'h' => 18, 'font_size' => 9, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 22, 'y' => 0, 'w' => 86, 'h' => 20, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Lacak Servis', 'x' => 116, 'y' => 0, 'w' => 18, 'h' => 18, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Tanda Terima Servis', 'x' => 136, 'y' => 0, 'w' => 60, 'h' => 8, 'font_size' => 13, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl / Status', 'x' => 136, 'y' => 8, 'w' => 60, 'h' => 12, 'font_size' => 8.5, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 0, 'y' => 23, 'w' => 15, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Pelanggan', 'x' => 0, 'y' => 23, 'w' => 94, 'h' => 16, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'unit_qr', 'type' => 'unit_qr', 'label' => 'QR Unit', 'x' => 98, 'y' => 23, 'w' => 15, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'unit_info', 'type' => 'unit_info', 'label' => 'Perangkat / Unit', 'x' => 98, 'y' => 23, 'w' => 98, 'h' => 16, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                ],
                'table_columns' => [
                    ['key' => 'field', 'label' => 'Keterangan', 'width_pct' => 28, 'align' => 'left', 'visible' => true],
                    ['key' => 'value', 'label' => 'Rincian', 'width_pct' => 72, 'align' => 'left', 'visible' => true],
                ],
                'footer_elements' => [
                    ['id' => 'tracking_qr', 'type' => 'tracking_qr', 'label' => 'QR Lacak Online', 'x' => 0, 'y' => 2, 'w' => 20, 'h' => 22, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Scan QR di atas atau stiker pada barang untuk memantau status servis & garansi. Harap bawa tanda terima saat pengambilan unit.', 'x' => 0, 'y' => 4, 'w' => 82, 'h' => 22, 'font_size' => 7.2, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Diserahkan', 'x' => 86, 'y' => 3, 'w' => 34, 'h' => 24, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Diterima', 'x' => 124, 'y' => 3, 'w' => 34, 'h' => 24, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_3', 'type' => 'signature', 'label' => 'Diambil', 'x' => 162, 'y' => 3, 'w' => 34, 'h' => 24, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTemplates(?string $docType = null): array
    {
        $stored = AppSetting::getValue(self::SETTINGS_KEY, null);
        if (! is_array($stored) || empty($stored)) {
            $stored = $this->defaultTemplates();
        }

        if ($docType !== null && $docType !== '') {
            return array_values(array_filter($stored, fn ($t) => ($t['doc_type'] ?? '') === $docType));
        }

        return array_values($stored);
    }

    /**
     * @return array<string, mixed>
     */
    public function getActiveTemplate(string $docType, ?string $templateId = null): array
    {
        $list = $this->listTemplates($docType);
        if (empty($list)) {
            $defaults = array_values(array_filter($this->defaultTemplates(), fn ($t) => $t['doc_type'] === $docType));

            return $defaults[0] ?? $this->defaultTemplates()[0];
        }

        if ($templateId) {
            foreach ($list as $tpl) {
                if (($tpl['id'] ?? '') === $templateId) {
                    return $tpl;
                }
            }
        }

        foreach ($list as $tpl) {
            if (! empty($tpl['is_default'])) {
                return $tpl;
            }
        }

        return $list[0];
    }

    /**
     * @param  array<string, mixed>  $template
     * @return array<string, mixed>
     */
    public function saveTemplate(array $template, ?string $userId = null): array
    {
        $all = $this->listTemplates();
        $id = trim((string) ($template['id'] ?? ''));
        if ($id === '') {
            $id = Str::slug(($template['doc_type'] ?? 'tpl').'-'.Str::random(6));
        }
        $template['id'] = $id;
        $docType = (string) ($template['doc_type'] ?? 'sales_invoice');
        $isDefault = ! empty($template['is_default']);

        if ($isDefault) {
            foreach ($all as &$item) {
                if (($item['doc_type'] ?? '') === $docType) {
                    $item['is_default'] = false;
                }
            }
            unset($item);
        }

        $found = false;
        foreach ($all as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                $all[$idx] = $template;
                $found = true;
                break;
            }
        }
        if (! $found) {
            $all[] = $template;
        }

        // Ensure at least one default per doc_type
        $hasDefault = false;
        foreach ($all as $item) {
            if (($item['doc_type'] ?? '') === $docType && ! empty($item['is_default'])) {
                $hasDefault = true;
                break;
            }
        }
        if (! $hasDefault) {
            foreach ($all as &$item) {
                if (($item['doc_type'] ?? '') === $docType) {
                    $item['is_default'] = true;
                    break;
                }
            }
            unset($item);
        }

        AppSetting::setValue(self::SETTINGS_KEY, array_values($all), $userId);

        return $template;
    }

    public function deleteTemplate(string $id, ?string $userId = null): bool
    {
        $all = $this->listTemplates();
        $target = collect($all)->firstWhere('id', $id);
        if (! $target) {
            return false;
        }

        $sameType = array_filter($all, fn ($t) => ($t['doc_type'] ?? '') === ($target['doc_type'] ?? ''));
        if (count($sameType) <= 1) {
            return false;
        }

        $remaining = array_values(array_filter($all, fn ($t) => ($t['id'] ?? '') !== $id));
        if (! empty($target['is_default'])) {
            foreach ($remaining as &$item) {
                if (($item['doc_type'] ?? '') === ($target['doc_type'] ?? '')) {
                    $item['is_default'] = true;
                    break;
                }
            }
            unset($item);
        }

        AppSetting::setValue(self::SETTINGS_KEY, $remaining, $userId);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function resetDocTypeDefaults(string $docType, ?string $userId = null): array
    {
        $all = array_values(array_filter($this->listTemplates(), fn ($t) => ($t['doc_type'] ?? '') !== $docType));
        $defaults = array_values(array_filter($this->defaultTemplates(), fn ($t) => ($t['doc_type'] ?? '') === $docType));
        $merged = array_merge($all, $defaults);
        AppSetting::setValue(self::SETTINGS_KEY, $merged, $userId);

        return $defaults[0] ?? $this->defaultTemplates()[0];
    }
}
