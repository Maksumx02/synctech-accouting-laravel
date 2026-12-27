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

        if ($size === '1_3_A4') {
            return $orient === 'landscape'
                ? ['width_mm' => 210.0, 'height_mm' => 99.0]
                : ['width_mm' => 99.0, 'height_mm' => 210.0];
        }

        if ($size === 'A6') {
            return $orient === 'landscape'
                ? ['width_mm' => 148.0, 'height_mm' => 105.0]
                : ['width_mm' => 105.0, 'height_mm' => 148.0];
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

        if ($size === '1_3_a4') {
            // 1/3 A4 = 210mm x 99mm in points (use portrait so DomPDF does not double-rotate custom rect)
            return $orient === 'portrait'
                ? [[0, 0, 280.63, 595.28], 'portrait']
                : [[0, 0, 595.28, 280.63], 'portrait'];
        }

        if ($size === 'a6') {
            return ['a6', $orient];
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
     * @return array<string, mixed>
     */
    public function defaultTableStyle(string $docType = 'sales_invoice', string $paperSize = 'A5', string $variant = 'accurate'): array
    {
        $sizeUpper = strtoupper($paperSize);
        $isThermal = $sizeUpper === '80MM' || $variant === 'thermal';
        $isCompact = in_array($sizeUpper, ['1_3_A4', 'A6'], true);
        if ($variant === 'modern' && ! $isThermal) {
            return [
                'header_bg' => 'accent',
                'header_text_color' => '#ffffff',
                'header_bold' => true,
                'header_border_top' => false,
                'header_border_bottom' => true,
                'outer_border' => false,
                'row_border' => true,
                'col_border_mode' => 'none', // none | all | custom
                'border_color' => '#cbd5e1',
                'border_width_pt' => 0.5,
                'font_size' => $sizeUpper === 'A6' ? 7 : ($isCompact ? 7.5 : 8.5),
                'padding_y' => $isCompact ? 2 : 3.5,
                'min_body_height_mm' => 0, // 0 = auto fill remaining paper height
            ];
        }

        return [
            'header_bg' => $isThermal ? '#0f172a' : 'transparent',
            'header_text_color' => $isThermal ? '#ffffff' : '#111827',
            'header_bold' => $isThermal,
            'header_border_top' => false,
            'header_border_bottom' => true,
            'outer_border' => false,
            'row_border' => $isThermal,
            'col_border_mode' => 'none', // none | all | custom
            'border_color' => '#111827',
            'border_width_pt' => 0.6,
            'font_size' => $isThermal ? 7 : ($sizeUpper === 'A6' ? 7 : ($isCompact ? 7.5 : 8.5)),
            'padding_y' => ($isThermal || $isCompact) ? 2 : 3,
            'min_body_height_mm' => 0, // 0 = auto fill remaining paper height
        ];
    }

    /**
     * @param  array<string, mixed>  $tpl
     * @return array<string, mixed>
     */
    public function normalizeTemplate(array $tpl): array
    {
        $docType = (string) ($tpl['doc_type'] ?? 'sales_invoice');
        $paperSize = (string) ($tpl['paper_size'] ?? 'A5');
        $idLower = strtolower((string) ($tpl['id'] ?? ''));

        $variant = (string) ($tpl['style_variant'] ?? '');
        if (! in_array($variant, ['accurate', 'modern', 'thermal'], true)) {
            if (strtolower($paperSize) === '80mm') {
                $variant = 'thermal';
            } elseif (str_contains($idLower, 'modern')) {
                $variant = 'modern';
            } else {
                $variant = 'accurate';
            }
        }
        $tpl['style_variant'] = $variant;

        $defaults = $this->defaultTableStyle($docType, $paperSize, $variant);
        $tpl['table_style'] = array_merge($defaults, is_array($tpl['table_style'] ?? null) ? $tpl['table_style'] : []);

        $cols = [];
        foreach (($tpl['table_columns'] ?? []) as $col) {
            if (! is_array($col)) {
                continue;
            }
            $col['border_right'] = ! empty($col['border_right']);
            $cols[] = $col;
        }
        $tpl['table_columns'] = $cols;

        return $tpl;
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
                'name' => 'Faktur A5 Landscape (Accurate Klasik)',
                'doc_type' => 'sales_invoice',
                'style_variant' => 'accurate',
                'is_default' => true,
                'paper_size' => 'A5',
                'orientation' => 'landscape',
                'margin_mm' => 7,
                'header_height_mm' => 46,
                'footer_height_mm' => 28,
                'base_font_px' => 9,
                'accent_color' => '#111827',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 28, 'h' => 21, 'font_size' => 9, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 30, 'y' => 0, 'w' => 74, 'h' => 21, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Faktur / Garansi', 'x' => 110, 'y' => 1, 'w' => 18, 'h' => 20, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Sales Invoice', 'x' => 130, 'y' => 0, 'w' => 66, 'h' => 10, 'font_size' => 18, 'bold' => true, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl Faktur', 'x' => 130, 'y' => 12, 'w' => 66, 'h' => 12, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Customer', 'x' => 0, 'y' => 22, 'w' => 118, 'h' => 22, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 102, 'y' => 24, 'w' => 15, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('sales_invoice', 'A5'),
                'table_columns' => [
                    ['key' => 'no', 'label' => 'No', 'width_pct' => 5, 'align' => 'left', 'visible' => false, 'border_right' => false],
                    ['key' => 'item_qr', 'label' => 'QR', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'item', 'label' => 'Item / Unit', 'width_pct' => 25, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Item Description', 'width_pct' => 39, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'price', 'label' => 'Unit Price', 'width_pct' => 14, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'warranty', 'label' => 'Garansi', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'subtotal', 'label' => 'Amount', 'width_pct' => 15, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Harap sertakan nota / QR saat klaim garansi.', 'x' => 0, 'y' => 2, 'w' => 88, 'h' => 24, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Lunas', 'x' => 94, 'y' => 2, 'w' => 30, 'h' => 24, 'font_size' => 8.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'totals_box', 'type' => 'totals_box', 'label' => 'Ringkasan Total', 'x' => 128, 'y' => 1, 'w' => 68, 'h' => 25, 'font_size' => 9, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'terbilang', 'type' => 'terbilang', 'label' => 'Terbilang', 'x' => 0, 'y' => 0, 'w' => 88, 'h' => 8, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'bank_info', 'type' => 'bank_info', 'label' => 'Rekening Bank', 'x' => 0, 'y' => 0, 'w' => 88, 'h' => 10, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'warranty_qr', 'type' => 'warranty_qr', 'label' => 'QR Garansi', 'x' => 0, 'y' => 0, 'w' => 18, 'h' => 18, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'payment_qris', 'type' => 'payment_qris', 'label' => 'QRIS Bayar', 'x' => 20, 'y' => 0, 'w' => 18, 'h' => 18, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Penerima / Pelanggan', 'x' => 94, 'y' => 2, 'w' => 30, 'h' => 24, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
            ],
            [
                'id' => 'sales-a5-modern',
                'name' => 'Faktur A5 Landscape (Modern Berwarna)',
                'doc_type' => 'sales_invoice',
                'style_variant' => 'modern',
                'is_default' => false,
                'paper_size' => 'A5',
                'orientation' => 'landscape',
                'margin_mm' => 7,
                'header_height_mm' => 44,
                'footer_height_mm' => 38,
                'base_font_px' => 9,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 24, 'h' => 19, 'font_size' => 9, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 26, 'y' => 0, 'w' => 80, 'h' => 20, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Faktur', 'x' => 108, 'y' => 0, 'w' => 20, 'h' => 19, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Sales Invoice', 'x' => 130, 'y' => 0, 'w' => 66, 'h' => 9, 'font_size' => 15, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl / Status', 'x' => 130, 'y' => 10, 'w' => 66, 'h' => 12, 'font_size' => 8.5, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Kepada', 'x' => 0, 'y' => 23, 'w' => 118, 'h' => 19, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 122, 'y' => 23, 'w' => 15, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('sales_invoice', 'A5', 'modern'),
                'table_columns' => [
                    ['key' => 'no', 'label' => 'No', 'width_pct' => 5, 'align' => 'left', 'visible' => false, 'border_right' => false],
                    ['key' => 'item_qr', 'label' => 'QR', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'item', 'label' => 'Item / Unit', 'width_pct' => 25, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Deskripsi Barang / Jasa', 'width_pct' => 39, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'price', 'label' => 'Harga', 'width_pct' => 14, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'warranty', 'label' => 'Garansi', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'subtotal', 'label' => 'Subtotal', 'width_pct' => 15, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'terbilang', 'type' => 'terbilang', 'label' => 'Terbilang', 'x' => 0, 'y' => 0, 'w' => 112, 'h' => 9, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'bank_info', 'type' => 'bank_info', 'label' => 'Rekening Bank', 'x' => 0, 'y' => 10, 'w' => 60, 'h' => 11, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Harap sertakan nota / QR saat klaim garansi.', 'x' => 0, 'y' => 22, 'w' => 112, 'h' => 14, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'totals_box', 'type' => 'totals_box', 'label' => 'Ringkasan Total', 'x' => 120, 'y' => 0, 'w' => 76, 'h' => 19, 'font_size' => 8.5, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Hormat Kami', 'x' => 150, 'y' => 20, 'w' => 46, 'h' => 17, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Penerima / Pelanggan', 'x' => 118, 'y' => 20, 'w' => 30, 'h' => 17, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'warranty_qr', 'type' => 'warranty_qr', 'label' => 'QR Garansi', 'x' => 64, 'y' => 10, 'w' => 16, 'h' => 16, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'payment_qris', 'type' => 'payment_qris', 'label' => 'QRIS Bayar', 'x' => 82, 'y' => 10, 'w' => 16, 'h' => 16, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
            ],
            [
                'id' => 'sales-1_3_a4',
                'name' => 'Faktur 1/3 A4 (210×99 mm — Hemat 33%)',
                'doc_type' => 'sales_invoice',
                'style_variant' => 'modern',
                'is_default' => false,
                'paper_size' => '1_3_A4',
                'orientation' => 'landscape',
                'margin_mm' => 5,
                'header_height_mm' => 28,
                'footer_height_mm' => 22,
                'base_font_px' => 8,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 18, 'h' => 15, 'font_size' => 8, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 20, 'y' => 0, 'w' => 66, 'h' => 16, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Kepada', 'x' => 88, 'y' => 0, 'w' => 50, 'h' => 26, 'font_size' => 7.2, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Faktur', 'x' => 140, 'y' => 1, 'w' => 16, 'h' => 17, 'font_size' => 5.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Sales Invoice', 'x' => 158, 'y' => 0, 'w' => 42, 'h' => 7, 'font_size' => 12, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl / Status', 'x' => 158, 'y' => 8, 'w' => 42, 'h' => 12, 'font_size' => 7.2, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 0, 'y' => 16, 'w' => 12, 'h' => 12, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('sales_invoice', '1_3_A4', 'modern'),
                'table_columns' => [
                    ['key' => 'no', 'label' => 'No', 'width_pct' => 5, 'align' => 'left', 'visible' => false, 'border_right' => false],
                    ['key' => 'item_qr', 'label' => 'QR', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'item', 'label' => 'Item / Unit', 'width_pct' => 25, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Deskripsi Barang / Jasa', 'width_pct' => 39, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'price', 'label' => 'Harga', 'width_pct' => 14, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'warranty', 'label' => 'Garansi', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'subtotal', 'label' => 'Subtotal', 'width_pct' => 15, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Harap sertakan nota / QR saat klaim garansi.', 'x' => 0, 'y' => 1, 'w' => 86, 'h' => 19, 'font_size' => 7.2, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Hormat Kami', 'x' => 90, 'y' => 1, 'w' => 32, 'h' => 19, 'font_size' => 7.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'totals_box', 'type' => 'totals_box', 'label' => 'Ringkasan Total', 'x' => 126, 'y' => 0, 'w' => 74, 'h' => 21, 'font_size' => 8, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'terbilang', 'type' => 'terbilang', 'label' => 'Terbilang', 'x' => 0, 'y' => 0, 'w' => 86, 'h' => 7, 'font_size' => 6.8, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'bank_info', 'type' => 'bank_info', 'label' => 'Rekening Bank', 'x' => 0, 'y' => 0, 'w' => 60, 'h' => 9, 'font_size' => 6.8, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'warranty_qr', 'type' => 'warranty_qr', 'label' => 'QR Garansi', 'x' => 62, 'y' => 0, 'w' => 14, 'h' => 14, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'payment_qris', 'type' => 'payment_qris', 'label' => 'QRIS Bayar', 'x' => 78, 'y' => 0, 'w' => 14, 'h' => 14, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Penerima / Pelanggan', 'x' => 90, 'y' => 1, 'w' => 30, 'h' => 19, 'font_size' => 7.2, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
            ],
            [
                'id' => 'sales-a6-landscape',
                'name' => 'Faktur A6 Landscape (148×105 mm — 1/4 A4)',
                'doc_type' => 'sales_invoice',
                'style_variant' => 'modern',
                'is_default' => false,
                'paper_size' => 'A6',
                'orientation' => 'landscape',
                'margin_mm' => 5,
                'header_height_mm' => 30,
                'footer_height_mm' => 24,
                'base_font_px' => 7.5,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 15, 'h' => 13, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 17, 'y' => 0, 'w' => 58, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan QR', 'x' => 78, 'y' => 0, 'w' => 15, 'h' => 16, 'font_size' => 5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Sales Invoice', 'x' => 94, 'y' => 0, 'w' => 44, 'h' => 6, 'font_size' => 11, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl / Status', 'x' => 94, 'y' => 7, 'w' => 44, 'h' => 10, 'font_size' => 6.8, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Kepada', 'x' => 0, 'y' => 16, 'w' => 92, 'h' => 13, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 94, 'y' => 17, 'w' => 12, 'h' => 12, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('sales_invoice', 'A6', 'modern'),
                'table_columns' => [
                    ['key' => 'no', 'label' => 'No', 'width_pct' => 5, 'align' => 'left', 'visible' => false, 'border_right' => false],
                    ['key' => 'item_qr', 'label' => 'QR', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'item', 'label' => 'Item / Unit', 'width_pct' => 25, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Deskripsi', 'width_pct' => 38, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'price', 'label' => 'Harga', 'width_pct' => 14, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'warranty', 'label' => 'Grs', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'subtotal', 'label' => 'Total', 'width_pct' => 16, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Harap sertakan nota / QR saat klaim garansi.', 'x' => 0, 'y' => 1, 'w' => 56, 'h' => 21, 'font_size' => 6.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Hormat Kami', 'x' => 58, 'y' => 1, 'w' => 26, 'h' => 21, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'totals_box', 'type' => 'totals_box', 'label' => 'Ringkasan Total', 'x' => 86, 'y' => 0, 'w' => 52, 'h' => 23, 'font_size' => 7.2, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'terbilang', 'type' => 'terbilang', 'label' => 'Terbilang', 'x' => 0, 'y' => 0, 'w' => 56, 'h' => 6, 'font_size' => 6.2, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'bank_info', 'type' => 'bank_info', 'label' => 'Rekening Bank', 'x' => 0, 'y' => 0, 'w' => 56, 'h' => 8, 'font_size' => 6.2, 'bold' => false, 'align' => 'left', 'visible' => false],
                    ['id' => 'warranty_qr', 'type' => 'warranty_qr', 'label' => 'QR Garansi', 'x' => 58, 'y' => 1, 'w' => 14, 'h' => 14, 'font_size' => 5.5, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'payment_qris', 'type' => 'payment_qris', 'label' => 'QRIS Bayar', 'x' => 74, 'y' => 1, 'w' => 14, 'h' => 14, 'font_size' => 5.5, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Penerima / Pelanggan', 'x' => 58, 'y' => 1, 'w' => 26, 'h' => 21, 'font_size' => 6.8, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
            ],
            [
                'id' => 'sales-80mm',
                'name' => 'Struk Thermal 80mm',
                'doc_type' => 'sales_invoice',
                'style_variant' => 'thermal',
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
                ],
                'table_style' => $this->defaultTableStyle('sales_invoice', '80mm'),
                'table_columns' => [
                    ['key' => 'no', 'label' => 'No', 'width_pct' => 8, 'align' => 'left', 'visible' => false, 'border_right' => false],
                    ['key' => 'item_qr', 'label' => 'QR', 'width_pct' => 10, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'item', 'label' => 'Unit', 'width_pct' => 24, 'align' => 'left', 'visible' => false, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Item', 'width_pct' => 54, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 12, 'align' => 'right', 'visible' => true, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Sat', 'width_pct' => 10, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'price', 'label' => 'Harga', 'width_pct' => 18, 'align' => 'right', 'visible' => false, 'border_right' => false],
                    ['key' => 'warranty', 'label' => 'Grs', 'width_pct' => 10, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'subtotal', 'label' => 'Total', 'width_pct' => 34, 'align' => 'right', 'visible' => true, 'border_right' => false],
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
                'name' => 'Tanda Terima A5 Landscape (Recv.Item Accurate)',
                'doc_type' => 'service_receipt',
                'style_variant' => 'accurate',
                'is_default' => true,
                'paper_size' => 'A5',
                'orientation' => 'landscape',
                'margin_mm' => 8,
                'header_height_mm' => 42,
                'footer_height_mm' => 28,
                'base_font_px' => 9,
                'accent_color' => '#111827',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 28, 'h' => 22, 'font_size' => 9, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 30, 'y' => 0, 'w' => 72, 'h' => 22, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Lacak Servis', 'x' => 108, 'y' => 1, 'w' => 18, 'h' => 20, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Recv.Item', 'x' => 130, 'y' => 0, 'w' => 64, 'h' => 10, 'font_size' => 16, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl Terima', 'x' => 130, 'y' => 11, 'w' => 64, 'h' => 14, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Customer', 'x' => 0, 'y' => 24, 'w' => 112, 'h' => 16, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 116, 'y' => 24, 'w' => 15, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('service_receipt', 'A5'),
                'table_columns' => [
                    ['key' => 'item', 'label' => 'Perangkat / Unit', 'width_pct' => 24, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'accessories', 'label' => 'Kelengkapan & Kondisi', 'width_pct' => 27, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Keluhan & Estimasi', 'width_pct' => 31, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'amount', 'label' => 'Estimasi & DP', 'width_pct' => 18, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'tracking_qr', 'type' => 'tracking_qr', 'label' => 'QR Lacak Online', 'x' => 0, 'y' => 0, 'w' => 18, 'h' => 20, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Diserahkan', 'x' => 0, 'y' => 2, 'w' => 32, 'h' => 24, 'font_size' => 8.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Diterima', 'x' => 34, 'y' => 2, 'w' => 32, 'h' => 24, 'font_size' => 8.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Jika barang sudah dikonfirmasi dan tidak diambil dalam waktu 3 bulan, maka kita tidak bertanggung jawab atas barang tersebut.', 'x' => 70, 'y' => 1, 'w' => 86, 'h' => 22, 'font_size' => 8, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_3', 'type' => 'signature', 'label' => 'Diambil/Selesai', 'x' => 162, 'y' => 2, 'w' => 32, 'h' => 24, 'font_size' => 8.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                ],
            ],
            [
                'id' => 'receipt-a5-modern',
                'name' => 'Tanda Terima A5 Landscape (Modern Berwarna)',
                'doc_type' => 'service_receipt',
                'style_variant' => 'modern',
                'is_default' => false,
                'paper_size' => 'A5',
                'orientation' => 'landscape',
                'margin_mm' => 7,
                'header_height_mm' => 42,
                'footer_height_mm' => 32,
                'base_font_px' => 9,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 24, 'h' => 19, 'font_size' => 9, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 26, 'y' => 0, 'w' => 80, 'h' => 20, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Lacak', 'x' => 108, 'y' => 0, 'w' => 20, 'h' => 19, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Tanda Terima Servis', 'x' => 130, 'y' => 0, 'w' => 66, 'h' => 9, 'font_size' => 13.5, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl Terima', 'x' => 130, 'y' => 10, 'w' => 66, 'h' => 12, 'font_size' => 8.5, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Pelanggan', 'x' => 0, 'y' => 23, 'w' => 118, 'h' => 17, 'font_size' => 8.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 122, 'y' => 23, 'w' => 15, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('service_receipt', 'A5', 'modern'),
                'table_columns' => [
                    ['key' => 'item', 'label' => 'Perangkat / Unit', 'width_pct' => 24, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'accessories', 'label' => 'Kelengkapan & Kondisi', 'width_pct' => 27, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Keluhan & Estimasi', 'width_pct' => 31, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'amount', 'label' => 'Estimasi & DP', 'width_pct' => 18, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'tracking_qr', 'type' => 'tracking_qr', 'label' => 'QR Lacak Online', 'x' => 0, 'y' => 0, 'w' => 18, 'h' => 20, 'font_size' => 7, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Jika barang sudah dikonfirmasi dan tidak diambil dalam waktu 3 bulan, maka kita tidak bertanggung jawab atas barang tersebut.', 'x' => 0, 'y' => 3, 'w' => 82, 'h' => 24, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Diserahkan', 'x' => 86, 'y' => 3, 'w' => 34, 'h' => 24, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Diterima', 'x' => 124, 'y' => 3, 'w' => 34, 'h' => 24, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_3', 'type' => 'signature', 'label' => 'Diambil/Selesai', 'x' => 162, 'y' => 3, 'w' => 34, 'h' => 24, 'font_size' => 8, 'bold' => false, 'align' => 'center', 'visible' => true],
                ],
            ],
            [
                'id' => 'receipt-1_3_a4',
                'name' => 'Tanda Terima 1/3 A4 (210×99 mm — Hemat 33%)',
                'doc_type' => 'service_receipt',
                'style_variant' => 'modern',
                'is_default' => false,
                'paper_size' => '1_3_A4',
                'orientation' => 'landscape',
                'margin_mm' => 5,
                'header_height_mm' => 28,
                'footer_height_mm' => 22,
                'base_font_px' => 8,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 18, 'h' => 15, 'font_size' => 8, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 20, 'y' => 0, 'w' => 66, 'h' => 16, 'font_size' => 7.5, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Pelanggan', 'x' => 88, 'y' => 0, 'w' => 50, 'h' => 26, 'font_size' => 7.2, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Lacak', 'x' => 140, 'y' => 1, 'w' => 16, 'h' => 17, 'font_size' => 5.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Tanda Terima', 'x' => 158, 'y' => 0, 'w' => 42, 'h' => 7, 'font_size' => 11, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl Terima', 'x' => 158, 'y' => 8, 'w' => 42, 'h' => 12, 'font_size' => 7.2, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 0, 'y' => 16, 'w' => 12, 'h' => 12, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('service_receipt', '1_3_A4', 'modern'),
                'table_columns' => [
                    ['key' => 'item', 'label' => 'Perangkat / Unit', 'width_pct' => 24, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'accessories', 'label' => 'Kelengkapan & Kondisi', 'width_pct' => 27, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Keluhan & Estimasi', 'width_pct' => 31, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'amount', 'label' => 'Estimasi & DP', 'width_pct' => 18, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'tracking_qr', 'type' => 'tracking_qr', 'label' => 'QR Lacak Online', 'x' => 0, 'y' => 0, 'w' => 16, 'h' => 18, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Jika barang sudah dikonfirmasi dan tidak diambil dalam waktu 3 bulan, maka kita tidak bertanggung jawab atas barang tersebut.', 'x' => 0, 'y' => 1, 'w' => 84, 'h' => 19, 'font_size' => 6.8, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Diserahkan', 'x' => 88, 'y' => 1, 'w' => 34, 'h' => 19, 'font_size' => 7.2, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Diterima', 'x' => 126, 'y' => 1, 'w' => 34, 'h' => 19, 'font_size' => 7.2, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_3', 'type' => 'signature', 'label' => 'Diambil/Selesai', 'x' => 164, 'y' => 1, 'w' => 36, 'h' => 19, 'font_size' => 7.2, 'bold' => false, 'align' => 'center', 'visible' => true],
                ],
            ],
            [
                'id' => 'receipt-a6-landscape',
                'name' => 'Tanda Terima A6 Landscape (148×105 mm — 1/4 A4)',
                'doc_type' => 'service_receipt',
                'style_variant' => 'modern',
                'is_default' => false,
                'paper_size' => 'A6',
                'orientation' => 'landscape',
                'margin_mm' => 5,
                'header_height_mm' => 30,
                'footer_height_mm' => 23,
                'base_font_px' => 7.5,
                'accent_color' => '#1e40af',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 15, 'h' => 13, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 17, 'y' => 0, 'w' => 58, 'h' => 15, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Lacak', 'x' => 78, 'y' => 0, 'w' => 15, 'h' => 16, 'font_size' => 5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'Tanda Terima', 'x' => 94, 'y' => 0, 'w' => 44, 'h' => 6, 'font_size' => 10.5, 'bold' => true, 'align' => 'right', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl Terima', 'x' => 94, 'y' => 7, 'w' => 44, 'h' => 10, 'font_size' => 6.8, 'bold' => false, 'align' => 'right', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Pelanggan', 'x' => 0, 'y' => 16, 'w' => 92, 'h' => 13, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 94, 'y' => 17, 'w' => 12, 'h' => 12, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('service_receipt', 'A6', 'modern'),
                'table_columns' => [
                    ['key' => 'item', 'label' => 'Perangkat / Unit', 'width_pct' => 24, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'accessories', 'label' => 'Kelengkapan & Kondisi', 'width_pct' => 27, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Keluhan & Estimasi', 'width_pct' => 31, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 7, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Satuan', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'amount', 'label' => 'Estimasi & DP', 'width_pct' => 18, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'tracking_qr', 'type' => 'tracking_qr', 'label' => 'QR Lacak Online', 'x' => 0, 'y' => 0, 'w' => 15, 'h' => 17, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Jika barang sudah dikonfirmasi dan tidak diambil dalam waktu 3 bulan, maka kita tidak bertanggung jawab atas barang tersebut.', 'x' => 0, 'y' => 1, 'w' => 54, 'h' => 21, 'font_size' => 6.2, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Diserahkan', 'x' => 56, 'y' => 1, 'w' => 26, 'h' => 21, 'font_size' => 6.8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Diterima', 'x' => 84, 'y' => 1, 'w' => 26, 'h' => 21, 'font_size' => 6.8, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_3', 'type' => 'signature', 'label' => 'Diambil/Selesai', 'x' => 112, 'y' => 1, 'w' => 26, 'h' => 21, 'font_size' => 6.8, 'bold' => false, 'align' => 'center', 'visible' => true],
                ],
            ],
            [
                'id' => 'receipt-80mm',
                'name' => 'Tanda Terima Thermal 80mm',
                'doc_type' => 'service_receipt',
                'style_variant' => 'thermal',
                'is_default' => false,
                'paper_size' => '80mm',
                'orientation' => 'portrait',
                'margin_mm' => 4,
                'header_height_mm' => 48,
                'footer_height_mm' => 40,
                'base_font_px' => 7.5,
                'accent_color' => '#0f172a',
                'show_grid' => true,
                'header_elements' => [
                    ['id' => 'logo', 'type' => 'logo', 'label' => 'Logo Toko', 'x' => 0, 'y' => 0, 'w' => 16, 'h' => 12, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_qr', 'type' => 'doc_qr', 'label' => 'Scan Lacak', 'x' => 54, 'y' => 0, 'w' => 18, 'h' => 19, 'font_size' => 5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'company_info', 'type' => 'company_info', 'label' => 'Info Perusahaan', 'x' => 0, 'y' => 13, 'w' => 52, 'h' => 14, 'font_size' => 6.8, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'doc_title', 'type' => 'doc_title', 'label' => 'TANDA TERIMA SERVIS', 'x' => 0, 'y' => 27, 'w' => 72, 'h' => 5, 'font_size' => 9, 'bold' => true, 'align' => 'center', 'visible' => true],
                    ['id' => 'doc_meta', 'type' => 'doc_meta', 'label' => 'No / Tgl Terima', 'x' => 0, 'y' => 32, 'w' => 72, 'h' => 6, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_info', 'type' => 'customer_info', 'label' => 'Pelanggan', 'x' => 0, 'y' => 38, 'w' => 72, 'h' => 10, 'font_size' => 7, 'bold' => false, 'align' => 'left', 'visible' => true],
                    ['id' => 'customer_qr', 'type' => 'customer_qr', 'label' => 'QR Pelanggan', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 12, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                ],
                'table_style' => $this->defaultTableStyle('service_receipt', '80mm', 'thermal'),
                'table_columns' => [
                    ['key' => 'item', 'label' => 'Unit', 'width_pct' => 36, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'accessories', 'label' => 'Kelengkapan', 'width_pct' => 25, 'align' => 'left', 'visible' => false, 'border_right' => false],
                    ['key' => 'description', 'label' => 'Keluhan', 'width_pct' => 44, 'align' => 'left', 'visible' => true, 'border_right' => false],
                    ['key' => 'qty', 'label' => 'Qty', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'unit', 'label' => 'Sat', 'width_pct' => 8, 'align' => 'center', 'visible' => false, 'border_right' => false],
                    ['key' => 'amount', 'label' => 'Est.', 'width_pct' => 20, 'align' => 'right', 'visible' => true, 'border_right' => false],
                ],
                'footer_elements' => [
                    ['id' => 'tracking_qr', 'type' => 'tracking_qr', 'label' => 'QR Lacak Online', 'x' => 0, 'y' => 0, 'w' => 15, 'h' => 15, 'font_size' => 6, 'bold' => false, 'align' => 'center', 'visible' => false],
                    ['id' => 'terms', 'type' => 'terms', 'label' => 'Jika barang sudah dikonfirmasi dan tidak diambil dalam waktu 3 bulan, maka kita tidak bertanggung jawab atas barang tersebut.', 'x' => 0, 'y' => 1, 'w' => 72, 'h' => 14, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_1', 'type' => 'signature', 'label' => 'Diserahkan', 'x' => 0, 'y' => 17, 'w' => 24, 'h' => 19, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_2', 'type' => 'signature', 'label' => 'Diterima', 'x' => 24, 'y' => 17, 'w' => 24, 'h' => 19, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => true],
                    ['id' => 'sig_3', 'type' => 'signature', 'label' => 'Diambil', 'x' => 48, 'y' => 17, 'w' => 24, 'h' => 19, 'font_size' => 6.5, 'bold' => false, 'align' => 'center', 'visible' => true],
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

        $normalized = array_values(array_map(fn ($t) => is_array($t) ? $this->normalizeTemplate($t) : $t, $stored));

        if ($docType !== null && $docType !== '') {
            return array_values(array_filter($normalized, fn ($t) => ($t['doc_type'] ?? '') === $docType));
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    public function getActiveTemplate(string $docType, ?string $templateId = null): array
    {
        $list = $this->listTemplates($docType);
        if (empty($list)) {
            $defaults = array_values(array_filter($this->defaultTemplates(), fn ($t) => $t['doc_type'] === $docType));

            return $this->normalizeTemplate($defaults[0] ?? $this->defaultTemplates()[0]);
        }

        if ($templateId) {
            foreach ($list as $tpl) {
                if (($tpl['id'] ?? '') === $templateId) {
                    return $this->normalizeTemplate($tpl);
                }
            }
        }

        foreach ($list as $tpl) {
            if (! empty($tpl['is_default'])) {
                return $this->normalizeTemplate($tpl);
            }
        }

        return $this->normalizeTemplate($list[0]);
    }

    /**
     * @param  array<string, mixed>  $template
     * @return array<string, mixed>
     */
    public function saveTemplate(array $template, ?string $userId = null): array
    {
        $template = $this->normalizeTemplate($template);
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
