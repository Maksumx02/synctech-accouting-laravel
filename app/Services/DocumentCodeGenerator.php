<?php

namespace App\Services;

/**
 * Generator kode dokumen ber-prefix Node (PC/GW) dan kode QR unik bebas tabrakan.
 */
class DocumentCodeGenerator
{
    public readonly string $prefix;

    public function __construct(?string $nodePrefix = null)
    {
        $this->prefix = strtoupper(trim($nodePrefix ?? (string) config('synchtech.node_prefix', 'PC')));
    }

    private function stamp(): string
    {
        return now('UTC')->format('Ymd');
    }

    private function rand(int $length = 6): string
    {
        return strtoupper(substr(bin2hex(random_bytes((int) ceil(($length + 1) / 2))), 0, $length));
    }

    public function ticketNumber(): string
    {
        return "{$this->prefix}-SRV-{$this->stamp()}-{$this->rand(6)}";
    }

    public function poNumber(): string
    {
        return "{$this->prefix}-PO-{$this->stamp()}-{$this->rand(6)}";
    }

    public function purchaseInvoiceNumber(): string
    {
        return "{$this->prefix}-PB-{$this->stamp()}-{$this->rand(6)}";
    }

    public function dpNumber(): string
    {
        return "{$this->prefix}-DP-{$this->stamp()}-{$this->rand(6)}";
    }

    public function salesInvoiceNumber(): string
    {
        return "{$this->prefix}-INV-{$this->stamp()}-{$this->rand(6)}";
    }

    public function journalNumber(): string
    {
        return "{$this->prefix}-JRN-{$this->stamp()}-{$this->rand(6)}";
    }

    public function opnameNumber(): string
    {
        return "{$this->prefix}-OPN-{$this->stamp()}-{$this->rand(6)}";
    }

    public function salesReturnNumber(): string
    {
        return "{$this->prefix}-RJL-{$this->stamp()}-{$this->rand(6)}";
    }

    public function purchaseReturnNumber(): string
    {
        return "{$this->prefix}-RBL-{$this->stamp()}-{$this->rand(6)}";
    }

    public function payrollNumber(): string
    {
        return "{$this->prefix}-PAY-{$this->stamp()}-{$this->rand(6)}";
    }

    public function customerCode(): string
    {
        return "CUST-{$this->prefix}-{$this->rand(6)}";
    }

    public function supplierCode(): string
    {
        return "SUP-{$this->prefix}-{$this->rand(6)}";
    }

    public function itemSku(string $prefix = 'BRG'): string
    {
        return strtoupper($prefix)."-{$this->prefix}-{$this->rand(6)}";
    }

    public function userCardCode(): string
    {
        return "USR-{$this->prefix}-{$this->rand(8)}";
    }

    public function deviceCode(): string
    {
        return "DEV-{$this->prefix}-{$this->rand(6)}";
    }

    public function unitQrCode(): string
    {
        return "UNIT-{$this->prefix}-{$this->rand(8)}";
    }

    public function receiptQrCode(): string
    {
        return "RCPT-{$this->prefix}-{$this->rand(8)}";
    }

    public function partQrCode(): string
    {
        return "PART-{$this->prefix}-{$this->rand(8)}";
    }

    public function warrantyQrCode(): string
    {
        return "WAR-{$this->prefix}-{$this->rand(8)}";
    }

    public function publicQrToken(): string
    {
        return bin2hex(random_bytes(16));
    }
}
