<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Generator QR SVG/PNG on-the-fly di memori tanpa file temporary di disk.
 */
class QRCodeService
{
    private readonly string $baseUrl;

    public function __construct(?string $publicTrackingBaseUrl = null)
    {
        $this->baseUrl = rtrim($publicTrackingBaseUrl ?? (string) config('synchtech.public_tracking_base_url'), '/');
    }

    public function buildPublicTrackingUrl(string $publicQrToken): string
    {
        return "{$this->baseUrl}/{$publicQrToken}";
    }

    public function generateSvg(string $data, int $quietzoneSize = 2): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'eccLevel' => EccLevel::M,
            'quietzoneSize' => $quietzoneSize,
        ]);

        return (new QRCode($options))->render($data);
    }

    public function generatePngBase64(string $data, int $scale = 6, int $quietzoneSize = 2): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
            'quietzoneSize' => $quietzoneSize,
        ]);

        return (new QRCode($options))->render($data);
    }

    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\s+/', '', trim($phone)) ?? '';
        $len = strlen($digits);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        if ($len <= 7) {
            return substr($digits, 0, 2).'***'.substr($digits, -2);
        }

        return substr($digits, 0, 4).'****'.substr($digits, -4);
    }
}
