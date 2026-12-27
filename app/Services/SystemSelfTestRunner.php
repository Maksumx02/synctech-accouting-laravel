<?php

namespace App\Services;

use App\Enums\JournalReferenceType;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseInvoiceType;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesItemType;
use App\Enums\StockMovementType;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Exceptions\ForbiddenDomainException;
use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * SystemSelfTestRunner — Software Testing Internal terisolasi (SQLite in-memory).
 * Menjalankan 16 skenario uji nyata ST-01 s/d ST-16 tanpa pernah menyentuh DB produksi/dev.
 */
class SystemSelfTestRunner
{
    /**
     * @return array<string, mixed>
     */
    public function runAll(): array
    {
        $startedAll = microtime(true);
        $previousDefault = DB::getDefaultConnection();
        $results = [];

        Config::set('database.connections.selftest_memory', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        try {
            DB::purge('selftest_memory');
            DB::setDefaultConnection('selftest_memory');

            Artisan::call('migrate', [
                '--database' => 'selftest_memory',
                '--force' => true,
            ]);

            (new DatabaseSeeder())->run();

            $owner = User::query()->where('username', 'owner')->firstOrFail();
            $manager = User::query()->where('username', 'manager')->firstOrFail();
            $spv = User::query()->where('username', 'spv')->firstOrFail();
            $kasir = User::query()->where('username', 'kasir')->firstOrFail();
            $teknisi = User::query()->where('username', 'teknisi1')->firstOrFail();

            $brandAsus = MasterBrand::query()->where('name', 'Asus')->firstOrFail();
            $catKbd = MasterCategory::query()->with('parameterDefinitions')->where('name', 'Keyboard')->firstOrFail();
            $dtLaptop = MasterDeviceType::query()->where('name', 'Laptop')->firstOrFail();
            $custWalkin = Customer::query()->where('customer_code', 'CUST-WALKIN')->firstOrFail();
            $custCorp = Customer::query()->where('customer_code', 'CUST-CORP-001')->firstOrFail();
            $supplier = Supplier::query()->firstOrFail();

            $itemKbd = Item::query()->where('sku', 'SP-KBD-ASUS-X441-BL-SP')->firstOrFail();
            $itemSsd = Item::query()->where('sku', 'SP-SSD-UNIV-256-NVME')->firstOrFail();
            $itemMouse = Item::query()->where('sku', 'ACC-PC-MOUSE')->firstOrFail();
            $itemTimah = Item::query()->where('sku', 'OP-CON-001')->firstOrFail();

            $acctKas = ChartOfAccount::query()->where('code', '1-101')->firstOrFail();
            $acctBank = ChartOfAccount::query()->where('code', '1-102')->firstOrFail();
            $acctQris = ChartOfAccount::query()->where('code', '1-103')->firstOrFail();

            $ticketsSvc = new ServiceTicketManager();
            $txSvc = new TransactionService();
            $ledgerSvc = new AccountingLedgerService();
            $invSvc = new InventoryService();

            $state = [];

            $runCase = function (string $code, string $module, string $title, string $formula, callable $fn) use (&$results): void {
                $t0 = microtime(true);
                try {
                    [$passed, $expected, $actual, $details] = $fn();
                } catch (Throwable $e) {
                    $passed = false;
                    $expected = 'Tidak ada error';
                    $actual = class_basename($e).': '.$e->getMessage();
                    $details = $e->getMessage();
                }
                $results[] = [
                    'code' => $code,
                    'module' => $module,
                    'title' => $title,
                    'formula' => $formula,
                    'expected' => $expected,
                    'actual' => $actual,
                    'details' => $details,
                    'passed' => (bool) $passed,
                    'duration_ms' => round((microtime(true) - $t0) * 1000, 2),
                ];
            };

            // ST-01
            $runCase(
                'ST-01',
                'Master & Unit',
                'Parameter Terkunci, Penamaan Otomatis & Unit Persisten',
                '[Kategori] + [Merk] + [Seri] + [Param 1] + [Param 2]',
                function () use ($invSvc, $catKbd, $brandAsus, $ticketsSvc, $custWalkin, $dtLaptop, $kasir, &$state): array {
                    $params = $invSvc->validateLockedParams($catKbd, ['Fitur' => '+Backlit', 'Status' => 'Sudah Pasang']);
                    $stdName = Item::buildStandardizedName(
                        categoryName: $catKbd->name,
                        seriesSpec: 'X441 Tanam',
                        brandName: $brandAsus->name,
                        lockedParams: $params,
                        paramDefinitions: $catKbd->parameterDefinitions,
                    );
                    $ticket = $ticketsSvc->createTicket([
                        'customer_id' => $custWalkin->id,
                        'device_type_id' => $dtLaptop->id,
                        'brand_id' => $brandAsus->id,
                        'device_model' => 'X441U',
                        'serial_number' => 'SN-TEST-001',
                        'accessories_included' => 'Charger / Adaptor, Tas / Sleeve',
                        'initial_complaint' => 'Keyboard rusak & minta cek menyeluruh',
                        'estimated_duration' => '3 Hari',
                        'estimated_service_fee' => '150000.00',
                    ], $kasir);
                    $state['main_ticket'] = $ticket;
                    $devCode = $ticket->device?->device_code ?? '';
                    $ok = $stdName === 'Keyboard Asus X441 Tanam +Backlit (Sudah Pasang)'
                        && $ticket->device_id !== null
                        && str_starts_with($devCode, 'DEV-');

                    return [$ok, 'Keyboard Asus X441 Tanam +Backlit (Sudah Pasang) & unit DEV-...', "{$stdName} | {$devCode}", 'Nama baku & stiker unit persisten DEV-... terbentuk otomatis.'];
                }
            );

            // ST-02
            $runCase(
                'ST-02',
                'Pembelian Multi-Item',
                'Pembelian 2 Barang + Alokasi Ongkir Proporsional ke HPP',
                'Ongkir_i = Ongkir × (Subtotal_i / Subtotal_Total); HPP_i = (Subtotal_i + Ongkir_i) / Qty_i',
                function () use ($txSvc, $supplier, $acctBank, $itemKbd, $itemSsd, $kasir, &$state): array {
                    $pb = $txSvc->createPurchaseInvoice([
                        'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
                        'supplier_id' => $supplier->id,
                        'payment_method' => PaymentMethod::BANK_TRANSFER,
                        'account_id' => $acctBank->id,
                        'shipping_cost' => '30000.00',
                        'items' => [
                            ['item_id' => $itemKbd->id, 'quantity' => 1, 'unit_price' => '100000.00'],
                            ['item_id' => $itemSsd->id, 'quantity' => 1, 'unit_price' => '200000.00'],
                        ],
                    ], $kasir);
                    $state['pb_multi'] = $pb;
                    $ship0 = Money::normalize($pb->items[0]->allocated_shipping);
                    $ship1 = Money::normalize($pb->items[1]->allocated_shipping);
                    $hpp0 = Money::normalize($pb->items[0]->effective_unit_hpp);
                    $hpp1 = Money::normalize($pb->items[1]->effective_unit_hpp);
                    $total = Money::normalize($pb->total_amount);

                    $ok = $pb->items->count() === 2
                        && $ship0 === '10000.00'
                        && $ship1 === '20000.00'
                        && $hpp0 === '110000.00'
                        && $hpp1 === '220000.00'
                        && $total === '330000.00';

                    return [
                        $ok,
                        'Ongkir 10rb/20rb, HPP 110rb/220rb, Total Rp 330.000',
                        'Ongkir '.Money::formatRp($ship0).'/'.Money::formatRp($ship1).', HPP '.Money::formatRp($hpp0).'/'.Money::formatRp($hpp1).', Total '.Money::formatRp($total),
                        'Faktur beli multi-item mengalokasikan ongkir proporsional tepat ke HPP masing-masing barang.',
                    ];
                }
            );

            // ST-03
            $runCase(
                'ST-03',
                'Operasional',
                'Pembelian Consumables Langsung ke Beban (Non-Inventory)',
                'Debit Beban Operasional (6-101) / Kredit Kas (1-101), ΔStok = 0',
                function () use ($txSvc, $acctKas, $itemTimah, $kasir): array {
                    $before = (int) $itemTimah->fresh()->stock_on_hand;
                    $pbOp = $txSvc->createPurchaseInvoice([
                        'invoice_type' => PurchaseInvoiceType::OPERATIONAL_EXPENSE,
                        'payment_method' => PaymentMethod::CASH,
                        'account_id' => $acctKas->id,
                        'items' => [
                            ['item_id' => $itemTimah->id, 'quantity' => 2, 'unit_price' => '25000.00'],
                        ],
                    ], $kasir);
                    $after = (int) $itemTimah->fresh()->stock_on_hand;
                    $ok = Money::compare($pbOp->total_amount, '50000.00') === 0 && $after === $before;

                    return [
                        $ok,
                        'Total Rp 50.000 masuk Beban 6-101, stok tetap 0',
                        'Total '.Money::formatRp($pbOp->total_amount).", stok {$after}",
                        'Consumables langsung dibukukan ke beban operasional tanpa menambah persediaan dagang.',
                    ];
                }
            );

            // ST-04
            $runCase(
                'ST-04',
                'Servis & SOP',
                'Self-Assign, SOP Gatekeeper, Auto-PO/QR & Running Test',
                'MASUK → DIKERJAKAN → DIAGNOSA → MENUNGGU_PART → PERBAIKAN → RUNNING_TEST → SELESAI',
                function () use ($ticketsSvc, $teknisi, $kasir, $spv, $itemKbd, $catKbd, $brandAsus, $supplier, &$state): array {
                    $t = $state['main_ticket'];
                    $ticketsSvc->claimTicket($t->id, $teknisi);
                    $sopBlocked = false;
                    try {
                        $ticketsSvc->startRunningTest($t->id, $teknisi);
                    } catch (DomainException) {
                        $sopBlocked = true;
                    }
                    $ticketsSvc->updateDiagnosis($t->id, [
                        'diagnosis_damage' => 'Short 19V/3V-5V',
                        'diagnosis_action' => 'Ganti IC, Jumper Jalur',
                        'diagnosis_ic_location' => 'PU401',
                        'diagnosis_notes' => 'Jalur keypad & IC charger dicek',
                    ], $teknisi);
                    $req = $ticketsSvc->requestPart($t->id, [
                        'item_id' => $itemKbd->id,
                        'category_id' => $catKbd->id,
                        'brand_id' => $brandAsus->id,
                        'series_spec' => 'X441 Tanam',
                        'locked_params' => ['Fitur' => '+Backlit', 'Status' => 'Sudah Pasang'],
                        'quantity' => 1,
                        'estimated_sell_price' => '325000.00',
                    ], $teknisi);
                    $ticketsSvc->confirmPartCustomer($req->id, $kasir);
                    $approved = $ticketsSvc->approvePartRequestSpv($req->id, [
                        'supplier_id' => $supplier->id,
                        'estimated_unit_cost' => '110000.00',
                    ], $spv);
                    $ticketsSvc->reservePartToTicket($t->id, [
                        'item_id' => $itemKbd->id,
                        'quantity' => 1,
                        'unit_sell_price' => '325000.00',
                        'warranty_days' => 30,
                    ], $teknisi);
                    $ticketsSvc->startRunningTest($t->id, $teknisi);
                    $finished = $ticketsSvc->finishTicket($t->id, $teknisi);
                    $state['main_ticket'] = $finished;

                    $ok = $sopBlocked
                        && count($approved['qr_codes']) === 1
                        && str_starts_with($approved['qr_codes'][0], 'PART-')
                        && str_contains($approved['po']->po_number, '-PO-')
                        && $finished->status === TicketStatus::SELESAI;

                    return [
                        $ok,
                        'SOP blokir diagnosa kosong, Auto-PO & QR terbit, status SELESAI',
                        "SOP={$sopBlocked}, {$approved['po']->po_number}, {$approved['qr_codes'][0]}, Status={$finished->status->value}",
                        'Seluruh transisi bursa tiket hingga Running Test & Selesai berjalan sesuai SOP.',
                    ];
                }
            );

            // ST-05
            $runCase(
                'ST-05',
                'Penjualan Multi-Item',
                'Jasa + Part + Aksesoris, Diskon, Auto-Potong DP & Split Payment',
                'Grand = Jasa + Part + Ekstra - Diskon; Sisa = Grand - DP = Tunai + QRIS',
                function () use ($txSvc, $itemMouse, $acctKas, $acctQris, $kasir, &$state): array {
                    $t = $state['main_ticket'];
                    $txSvc->createPurchaseInvoice([
                        'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
                        'payment_method' => PaymentMethod::CASH,
                        'account_id' => $acctKas->id,
                        'items' => [
                            ['item_id' => $itemMouse->id, 'quantity' => 2, 'unit_price' => '40000.00'],
                        ],
                    ], $kasir);
                    $dp = $txSvc->createDownPayment([
                        'ticket_id' => $t->id,
                        'amount' => '100000.00',
                        'payment_method' => PaymentMethod::QRIS,
                        'account_id' => $acctQris->id,
                    ], $kasir);
                    $inv = $txSvc->checkoutSalesInvoice([
                        'receipt_qr_code' => $t->receipt_qr_code,
                        'service_fee' => '150000.00',
                        'service_warranty_days' => 30,
                        'discount_amount' => '25000.00',
                        'extra_items' => [
                            [
                                'item_type' => SalesItemType::SPAREPART,
                                'item_id' => $itemMouse->id,
                                'description' => $itemMouse->standardized_name,
                                'quantity' => 1,
                                'unit_price' => '75000.00',
                                'warranty_days' => 30,
                            ],
                        ],
                        'payment_splits' => [
                            ['payment_method' => PaymentMethod::CASH, 'account_id' => $acctKas->id, 'amount' => '225000.00'],
                            ['payment_method' => PaymentMethod::QRIS, 'account_id' => $acctQris->id, 'amount' => '200000.00'],
                        ],
                    ], $kasir);
                    $state['main_invoice'] = $inv;
                    $state['main_dp'] = $dp;

                    $ok = Money::compare($inv->grand_total, '525000.00') === 0
                        && Money::compare($inv->dp_deducted_amount, '100000.00') === 0
                        && Money::compare($inv->net_payable_amount, '425000.00') === 0
                        && Money::compare($inv->total_hpp, '150000.00') === 0
                        && str_starts_with($inv->warranty_qr_code, 'WAR-')
                        && $inv->items->count() === 3;

                    return [
                        $ok,
                        'Total Rp 525.000, Potong DP Rp 100.000, Sisa Rp 425.000, HPP Rp 150.000 (3 baris)',
                        'Total '.Money::formatRp($inv->grand_total).', DP '.Money::formatRp($inv->dp_deducted_amount).', Sisa '.Money::formatRp($inv->net_payable_amount).', HPP '.Money::formatRp($inv->total_hpp)." ({$inv->items->count()} baris)",
                        'Multi-item penjualan (jasa + sparepart unit + aksesoris) memotong DP otomatis & split payment presisi.',
                    ];
                }
            );

            // ST-06
            $runCase(
                'ST-06',
                'Indent Part',
                'Unit Tidak Ditinggal + DP Wajib → Transisi Unit Tiba',
                'Indent: status=MENUNGGU_PART; Unit Tiba: status=MASUK (bursa teknisi)',
                function () use ($ticketsSvc, $txSvc, $custWalkin, $dtLaptop, $brandAsus, $acctBank, $kasir): array {
                    $indentT = $ticketsSvc->createTicket([
                        'customer_id' => $custWalkin->id,
                        'device_type_id' => $dtLaptop->id,
                        'brand_id' => $brandAsus->id,
                        'device_model' => 'Vivobook 14',
                        'unit_left_at_shop' => false,
                        'indent_part_name' => 'LCD 14 Inch FHD IPS',
                        'initial_complaint' => 'LCD pecah, unit dibawa pulang sambil tunggu part',
                        'estimated_part_cost' => '650000.00',
                    ], $kasir);
                    $txSvc->createDownPayment([
                        'ticket_id' => $indentT->id,
                        'amount' => '300000.00',
                        'payment_method' => PaymentMethod::BANK_TRANSFER,
                        'account_id' => $acctBank->id,
                    ], $kasir);
                    $before = $indentT->status;
                    $inPoolBefore = $ticketsSvc->listOpenPool()->contains('id', $indentT->id);
                    $arrived = $ticketsSvc->markUnitArrived($indentT->id, $kasir);
                    $inPoolAfter = $ticketsSvc->listOpenPool()->contains('id', $indentT->id);

                    $ok = $before === TicketStatus::MENUNGGU_PART && ! $inPoolBefore && $arrived->status === TicketStatus::MASUK && $inPoolAfter;

                    return [
                        $ok,
                        'MENUNGGU_PART (luar bursa) → Unit Tiba → MASUK (bursa)',
                        "{$before->value} (pool=".($inPoolBefore ? '1' : '0').") → {$arrived->status->value} (pool=".($inPoolAfter ? '1' : '0').')',
                        'Unit indent tidak membebani antrean teknisi sampai unit benar-benar tiba di toko.',
                    ];
                }
            );

            // ST-07
            $runCase(
                'ST-07',
                'Batal & DP',
                'Batal Servis, Auto-Unreserve Part & Refund/Biaya Cek DP',
                'Refund + Biaya Cek == Saldo DP; ΔReserved = -Qty',
                function () use ($ticketsSvc, $txSvc, $custWalkin, $brandAsus, $itemSsd, $acctKas, $kasir, $teknisi): array {
                    $cancelT = $ticketsSvc->createTicket([
                        'customer_id' => $custWalkin->id,
                        'brand_id' => $brandAsus->id,
                        'device_model' => 'ROG G14',
                        'initial_complaint' => 'Mati total, batal karena biaya',
                    ], $kasir);
                    $ticketsSvc->claimTicket($cancelT->id, $teknisi);
                    $ticketsSvc->reservePartToTicket($cancelT->id, ['item_id' => $itemSsd->id, 'quantity' => 1], $teknisi);
                    $dpC = $txSvc->createDownPayment([
                        'ticket_id' => $cancelT->id,
                        'amount' => '100000.00',
                        'payment_method' => PaymentMethod::CASH,
                        'account_id' => $acctKas->id,
                    ], $kasir);
                    $cancelRes = $ticketsSvc->cancelTicket($cancelT->id, 'Pelanggan batal servis', $kasir);
                    $settled = $txSvc->settleCancelledDp($dpC->id, [
                        'refund_amount' => '70000.00',
                        'check_fee_amount' => '30000.00',
                        'refund_method' => PaymentMethod::CASH,
                        'account_id' => $acctKas->id,
                        'settlement_notes' => 'Potong biaya cek 30rb',
                    ], $kasir);
                    $ssdFresh = $itemSsd->fresh();

                    $ok = $cancelRes['unreserved_part_count'] === 1
                        && (int) $ssdFresh->stock_reserved === 0
                        && (int) $ssdFresh->stock_on_hand === 1
                        && Money::compare($settled->refund_amount, '70000.00') === 0
                        && Money::compare($settled->check_fee_amount, '30000.00') === 0;

                    return [
                        $ok,
                        '1 part unreserve, stok SSD 1 available, Refund 70rb + Cek 30rb',
                        "Unreserve={$cancelRes['unreserved_part_count']}, Stok={$ssdFresh->stock_available}, Refund=".Money::formatRp($settled->refund_amount).', Cek='.Money::formatRp($settled->check_fee_amount),
                        'Pembatalan tiket mengembalikan stok reserved ke gudang & menyelesaikan saldo DP.',
                    ];
                }
            );

            // ST-08
            $runCase(
                'ST-08',
                'AR, Retur & RMA',
                'Piutang Korporat, Void/Retur Faktur & Klaim Garansi RMA',
                'RMA aktif: Jasa = Rp 0; Void: Jurnal Pembalik + ΔStok = +Qty',
                function () use ($txSvc, $ticketsSvc, $custCorp, $custWalkin, $itemMouse, $acctKas, $kasir, $spv): array {
                    $corpInv = $txSvc->checkoutSalesInvoice([
                        'customer_id' => $custCorp->id,
                        'service_fee' => '200000.00',
                        'service_warranty_days' => 30,
                        'payment_splits' => [
                            ['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => '200000.00'],
                        ],
                    ], $kasir);
                    $rmaTicket = $ticketsSvc->createWarrantyRma($corpInv->id, 'Klaim ulang dalam masa garansi 30 hari', $kasir);

                    $mouseBefore = (int) $itemMouse->fresh()->stock_on_hand;
                    $mouseInv = $txSvc->checkoutSalesInvoice([
                        'customer_id' => $custWalkin->id,
                        'extra_items' => [
                            [
                                'item_type' => SalesItemType::SPAREPART,
                                'item_id' => $itemMouse->id,
                                'description' => $itemMouse->standardized_name,
                                'quantity' => 1,
                                'unit_price' => '75000.00',
                                'warranty_days' => 30,
                            ],
                        ],
                        'payment_splits' => [
                            ['payment_method' => PaymentMethod::CASH, 'account_id' => $acctKas->id, 'amount' => '75000.00'],
                        ],
                    ], $kasir);
                    $voided = $txSvc->voidSalesInvoice($mouseInv->id, 'Salah input qty uji sistem', $spv);
                    $mouseAfter = (int) $itemMouse->fresh()->stock_on_hand;

                    $ok = Money::compare($corpInv->receivable_amount, '200000.00') === 0
                        && $rmaTicket->is_under_warranty
                        && Money::isZero($rmaTicket->estimated_service_fee)
                        && $mouseAfter === $mouseBefore
                        && $voided->void_journal_entry_id !== null;

                    return [
                        $ok,
                        'Piutang 200rb, RMA Jasa Rp 0, Void pulihkan stok mouse & jurnal pembalik',
                        'AR='.Money::formatRp($corpInv->receivable_amount).', RMA='.Money::formatRp($rmaTicket->estimated_service_fee).", Stok={$mouseAfter}/{$mouseBefore}",
                        'Piutang korporat, garansi RMA aktif, dan retur/void berjalan presisi.',
                    ];
                }
            );

            // ST-09
            $runCase(
                'ST-09',
                'Akun & Payroll',
                'Penggajian (6-201..6-203) & Transfer Antar Akun Kas/Bank',
                'Debit 6-201/6-202/6-203 / Kredit Kas-Bank; Transfer Debit Tujuan / Kredit Sumber',
                function () use ($ledgerSvc, $acctBank, $acctKas, $owner, $manager, $kasir): array {
                    $gaji = $ledgerSvc->recordPayrollPayment('GAJI', 'Teknisi Senior', '3000000.00', $owner, $acctBank->id, 'Des 2026');
                    $honor = $ledgerSvc->recordPayrollPayment('HONOR', 'Magang SMK', '750000.00', $manager, $acctKas->id, 'Des 2026');
                    $makan = $ledgerSvc->recordPayrollPayment('UANG_MAKAN', 'Tim Harian', '150000.00', $kasir, $acctKas->id);
                    $trf = $ledgerSvc->transferCashBank($acctKas->id, $acctBank->id, '500000.00', $owner, 'Setoran kas harian ke bank');
                    $totalPay = Money::add(Money::add($gaji['amount'], $honor['amount']), $makan['amount']);
                    $ok = Money::compare($totalPay, '3900000.00') === 0 && ! empty($trf->id);

                    return [
                        $ok,
                        'Total Payroll Rp 3.900.000 (6-201..6-203) & Transfer Rp 500.000',
                        'Payroll '.Money::formatRp($totalPay).", Jurnal Transfer {$trf->journal_number}",
                        'Beban gaji, honor, uang makan, dan pindah buku kas-bank tercatat seimbang.',
                    ];
                }
            );

            // ST-10
            $runCase(
                'ST-10',
                'Akuntansi Inti',
                'Integritas Double-Entry, Neraca Seimbang & Laba Bersih',
                'Aset = Liabilitas + Ekuitas + Laba; Laba = Pendapatan - HPP - Beban',
                function () use ($ledgerSvc): array {
                    $entries = JournalEntry::query()->with('lines')->get();
                    $unbalanced = 0;
                    foreach ($entries as $entry) {
                        $d = Money::ZERO;
                        $c = Money::ZERO;
                        foreach ($entry->lines as $ln) {
                            $d = Money::add($d, $ln->debit);
                            $c = Money::add($c, $ln->credit);
                        }
                        if (Money::compare($d, $c) !== 0 || ! Money::isPositive($d)) {
                            $unbalanced++;
                        }
                    }
                    $bs = $ledgerSvc->getBalanceSheet();
                    $inc = $ledgerSvc->getIncomeStatement();
                    $calcNet = Money::sub(Money::sub($inc['total_revenue'], $inc['total_cogs']), $inc['total_operating_expense']);
                    $formulaOk = Money::compare($calcNet, $inc['net_profit']) === 0;
                    $ok = $entries->count() >= 10 && $unbalanced === 0 && $bs['is_balanced'] && $formulaOk;

                    return [
                        $ok,
                        '0 jurnal timpang, Neraca Seimbang, Laba = Rev - HPP - Beban',
                        "{$entries->count()} jurnal (timpang={$unbalanced}), Balanced=".($bs['is_balanced'] ? 'true' : 'false').', Net='.Money::formatRp($inc['net_profit']),
                        'Aset '.Money::formatRp($bs['total_assets']).' == Liabilitas '.Money::formatRp($bs['total_liabilities']).' + Ekuitas '.Money::formatRp($bs['total_equity']).' + Laba '.Money::formatRp($bs['current_period_net_profit']).'.',
                    ];
                }
            );

            // ST-11
            $runCase(
                'ST-11',
                'Keamanan & AI',
                'Isolasi RBAC, Portal Publik Tersanitasi & Filter PII Cloud AI',
                'No HPP/Nama/HP/Nominal keluar ke Teknisi, Publik, atau Gemini API',
                function () use ($ticketsSvc, &$state): array {
                    $t = $state['main_ticket'];
                    $pub = $ticketsSvc->getPublicTracking($t->public_qr_token);
                    $pubJson = strtolower((string) json_encode($pub));
                    $sanitized = PIISanitizer::sanitize('Nama: Budi Santoso, HP: 081234567890, Alamat: Jl. Mawar No 5, HPP: Rp 110.000 laptop mati total');

                    $rbacOk = ! RbacPolicy::canViewHpp(UserRole::TEKNISI)
                        && RbacPolicy::canViewHpp(UserRole::ADMIN_KASIR)
                        && RbacPolicy::canViewNetProfit(UserRole::OWNER)
                        && ! RbacPolicy::canViewNetProfit(UserRole::MANAGER);

                    $piiOk = ! str_contains(strtolower($sanitized), 'budi santoso')
                        && ! str_contains($sanitized, '081234567890')
                        && ! str_contains($sanitized, '110.000');

                    $pubOk = str_contains($pub['masked_phone'], '****')
                        && ! str_contains($pubJson, 'technician')
                        && ! str_contains($pubJson, 'hpp')
                        && Money::compare($pub['dp_paid_total'], '100000.00') === 0;

                    $ok = $rbacOk && $piiOk && $pubOk;

                    return [
                        $ok,
                        'RBAC terkunci, PII tersanitasi, Portal publik tanpa HPP/teknisi & DP tampil',
                        'RBAC='.($rbacOk ? 'true' : 'false').', PII='.($piiOk ? 'true' : 'false').', Public='.($pubOk ? 'true' : 'false').' (DP='.Money::formatRp($pub['dp_paid_total']).')',
                        'Perlindungan privasi pelanggan, pembatasan hak akses HPP/Laba-Rugi & sanitasi Gemini AI aktif.',
                    ];
                }
            );

            // ST-12
            $runCase(
                'ST-12',
                'Pengingat & Timeline',
                'Pengingat Proaktif 3-Kategori & Riwayat Status Kronologis',
                'MASUK=Belum Digarap; Aktif > 23:59:59 Tenggat=Terlambat; SELESAI > 7 hari=Belum Diambil',
                function () use ($ticketsSvc, $custWalkin, $brandAsus, $kasir, $teknisi, $owner, &$state): array {
                    $tMain = $state['main_ticket'];
                    $hist = $ticketsSvc->listStatusHistory($tMain->id);
                    $seq = array_column($hist, 'to_status');
                    $nowRef = now();

                    $tWait = $ticketsSvc->createTicket([
                        'customer_id' => $custWalkin->id,
                        'brand_id' => $brandAsus->id,
                        'device_model' => 'Wait Test',
                        'initial_complaint' => 'Belum digarap',
                    ], $kasir);
                    $tWait->timestamps = false;
                    $tWait->forceFill(['created_at' => $nowRef->copy()->subDays(3)])->save();

                    $tLate = $ticketsSvc->createTicket([
                        'customer_id' => $custWalkin->id,
                        'brand_id' => $brandAsus->id,
                        'device_model' => 'Late Test',
                        'initial_complaint' => 'Lewat tenggat',
                        'estimated_duration' => '2 Hari',
                    ], $kasir);
                    $ticketsSvc->claimTicket($tLate->id, $teknisi);
                    $tLate->forceFill(['estimated_due_at' => $nowRef->copy()->subDays(2)])->save();

                    $tOld = $ticketsSvc->createTicket([
                        'customer_id' => $custWalkin->id,
                        'brand_id' => $brandAsus->id,
                        'device_model' => 'Old Done Test',
                        'initial_complaint' => 'Belum diambil lama',
                    ], $kasir);
                    $ticketsSvc->claimTicket($tOld->id, $teknisi);
                    $ticketsSvc->updateDiagnosis($tOld->id, [
                        'diagnosis_damage' => 'BIOS/EC Corrupt',
                        'diagnosis_action' => 'Flash BIOS/EC',
                        'diagnosis_ic_location' => 'U21',
                    ], $teknisi);
                    $ticketsSvc->startRunningTest($tOld->id, $teknisi);
                    $ticketsSvc->finishTicket($tOld->id, $teknisi);
                    $tOld->forceFill(['completed_at' => $nowRef->copy()->subDays(10)])->save();

                    $rem = (new ServiceReminderManager())->getSummary($owner, $nowRef);

                    $ok = count($hist) >= 6
                        && ($seq[0] ?? '') === 'MASUK'
                        && end($seq) === 'LUNAS'
                        && $rem['belum_digarap_count'] >= 1
                        && $rem['terlambat_count'] >= 1
                        && $rem['belum_diambil_count'] >= 1;

                    return [
                        $ok,
                        'Timeline >= 6 langkah (MASUK..LUNAS) & 3 kategori pengingat terdeteksi',
                        'History='.count($hist).' ('.($seq[0] ?? '-').'..'.(end($seq) ?: '-')."), Wait={$rem['belum_digarap_count']}, Late={$rem['terlambat_count']}, Old={$rem['belum_diambil_count']}",
                        'Pengingat 3-kategori & riwayat status kronologis bekerja akurat untuk pemantauan SLA.',
                    ];
                }
            );

            // ST-13: Weighted Average HPP & Void Pembelian
            $runCase(
                'ST-13',
                'HPP & Void Beli',
                'Weighted Average HPP (2 Batch + Ongkir) & Void Pembelian',
                'HPP_avg = ((Qty1×HPP1) + (Subtotal2 + Ongkir2)) / (Qty1 + Qty2); Void → ΔStok = -Qty2',
                function () use ($txSvc, $supplier, $acctKas, $kasir, $spv, &$state): array {
                    $itemHdmi = Item::query()->where('sku', 'ACC-PC-HDMI')->firstOrFail();

                    // Batch 1: 2 pcs @ Rp 100.000
                    $txSvc->createPurchaseInvoice([
                        'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
                        'supplier_id' => $supplier->id,
                        'payment_method' => PaymentMethod::CASH,
                        'account_id' => $acctKas->id,
                        'shipping_cost' => '0.00',
                        'items' => [
                            ['item_id' => $itemHdmi->id, 'quantity' => 2, 'unit_price' => '100000.00'],
                        ],
                    ], $kasir);

                    // Batch 2: 2 pcs @ Rp 150.000 + ongkir Rp 20.000 = Rp 320.000 (HPP batch = Rp 160.000)
                    $pb2 = $txSvc->createPurchaseInvoice([
                        'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
                        'supplier_id' => $supplier->id,
                        'payment_method' => PaymentMethod::CASH,
                        'account_id' => $acctKas->id,
                        'shipping_cost' => '20000.00',
                        'items' => [
                            ['item_id' => $itemHdmi->id, 'quantity' => 2, 'unit_price' => '150000.00'],
                        ],
                    ], $kasir);

                    $afterBatch2 = $itemHdmi->fresh();
                    $avgOk = Money::compare($afterBatch2->hpp_average, '130000.00') === 0
                        && (int) $afterBatch2->stock_on_hand === 4;

                    $voided = $txSvc->voidPurchaseInvoice($pb2->id, 'Retur barang batch 2 uji selftest', $spv);
                    $afterVoid = $itemHdmi->fresh();
                    $voidOk = (int) $afterVoid->stock_on_hand === 2 && $voided->void_journal_entry_id !== null;
                    $state['hdmi_item'] = $afterVoid;

                    return [
                        $avgOk && $voidOk,
                        'HPP Avg Rp 130.000 (stok 4) → Void batch 2 → stok 2 & jurnal pembalik',
                        'Avg='.Money::formatRp($afterBatch2->hpp_average).", Stok2={$afterBatch2->stock_on_hand}, StokVoid={$afterVoid->stock_on_hand}, Reversal=".($voided->void_journal_entry_id ? 'YA' : 'TIDAK'),
                        'Weighted average HPP terhitung presisi dan pembatalan faktur beli membalik stok & jurnal.',
                    ];
                }
            );

            // ST-14: Stock Opname, Jurnal Penyesuaian & Immutability Append-Only
            $runCase(
                'ST-14',
                'Opname & Audit',
                'Stock Opname (-1 Unit), Jurnal Penyesuaian & Immutability Append-Only',
                'ΔStok = Fisik - Sistem; AuditLog & StockMovement menolak update kolom bisnis / delete',
                function () use ($invSvc, $ledgerSvc, $kasir, $manager, $owner, &$state): array {
                    $itemHdmi = $state['hdmi_item'] ?? Item::query()->where('sku', 'ACC-PC-HDMI')->firstOrFail();
                    $opname = $invSvc->createOpname([
                        ['item_id' => $itemHdmi->id, 'physical_qty' => 1, 'notes' => '1 unit rusak uji opname'],
                    ], $kasir, 'Opname selftest');
                    $approved = $invSvc->approveOpname($opname->id, $manager, $ledgerSvc);
                    $stokAfter = (int) $itemHdmi->fresh()->stock_on_hand;

                    // Uji immutability AuditLog
                    $audit = AuditLog::query()->firstOrFail();
                    $auditUpdateBlocked = false;
                    try {
                        $audit->action = 'TAMPERED_SELFTEST';
                        $audit->save();
                    } catch (RuntimeException) {
                        $auditUpdateBlocked = true;
                    }
                    $auditDeleteBlocked = false;
                    try {
                        $audit->fresh()->delete();
                    } catch (RuntimeException) {
                        $auditDeleteBlocked = true;
                    }

                    // Uji immutability StockMovement
                    $mv = StockMovement::query()->firstOrFail();
                    $mvUpdateBlocked = false;
                    try {
                        $mv->qty_delta = 999;
                        $mv->save();
                    } catch (RuntimeException) {
                        $mvUpdateBlocked = true;
                    }

                    $ok = $stokAfter === 1
                        && $approved->journal_entry_id !== null
                        && $auditUpdateBlocked
                        && $auditDeleteBlocked
                        && $mvUpdateBlocked;

                    return [
                        $ok,
                        'Stok 2→1, jurnal opname terbit, AuditLog & StockMovement immutable',
                        "Stok={$stokAfter}, JRN=".($approved->journal_entry_id ? 'YA' : 'TIDAK').", AuditBlock={$auditUpdateBlocked}/{$auditDeleteBlocked}, MvBlock={$mvUpdateBlocked}",
                        'Penyesuaian opname otomatis menjurnal selisih & jejak audit/mutasi stok terkunci permanen.',
                    ];
                }
            );

            // ST-15: Piutang Korporat, Limit Kredit, Pelunasan AR/AP & Peran Ganda
            $runCase(
                'ST-15',
                'AR/AP & Kontak',
                'Aturan Piutang Korporat, Limit Kredit, Pelunasan AR/AP & Peran Ganda',
                'Non-korporat ditolak AR; AR <= Limit; Pelunasan PARTIAL→PAID; Supplier↔Customer linked',
                function () use ($txSvc, $invSvc, $custWalkin, $custCorp, $supplier, $acctKas, $kasir): array {
                    $nonCorpBlocked = false;
                    try {
                        $txSvc->checkoutSalesInvoice([
                            'customer_id' => $custWalkin->id,
                            'service_fee' => '50000.00',
                            'payment_splits' => [
                                ['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => '50000.00'],
                            ],
                        ], $kasir);
                    } catch (DomainException) {
                        $nonCorpBlocked = true;
                    }

                    // CUST-CORP-001 sudah memiliki piutang Rp 200.000 dari ST-08
                    $custCorp->update(['credit_limit' => '300000.00']);
                    $limitBlocked = false;
                    try {
                        $txSvc->checkoutSalesInvoice([
                            'customer_id' => $custCorp->id,
                            'service_fee' => '150000.00',
                            'payment_splits' => [
                                ['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => '150000.00'],
                            ],
                        ], $kasir);
                    } catch (DomainException) {
                        $limitBlocked = true;
                    }

                    $invAr = $txSvc->checkoutSalesInvoice([
                        'customer_id' => $custCorp->id,
                        'service_fee' => '100000.00',
                        'payment_splits' => [
                            ['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => '100000.00'],
                        ],
                    ], $kasir);
                    $txSvc->recordArPayment($invAr->id, '40000.00', PaymentMethod::CASH, $kasir, $acctKas->id);
                    $isPartial = $invAr->fresh()->status === SalesInvoiceStatus::PARTIAL;
                    $txSvc->recordArPayment($invAr->id, '60000.00', PaymentMethod::CASH, $kasir, $acctKas->id);
                    $invFinal = $invAr->fresh();
                    $isPaid = $invFinal->status === SalesInvoiceStatus::PAID && Money::isZero($invFinal->receivable_amount);

                    $apJrn = $txSvc->recordApPayment($supplier->id, '25000.00', PaymentMethod::CASH, $kasir, $acctKas->id);

                    $supAsCust = $invSvc->createCustomerFromSupplier($supplier->id, ['credit_limit' => '500000.00'], $kasir);
                    $custAsSup = $invSvc->createSupplierFromCustomer($custWalkin->id, ['bank_account' => 'BCA TEST'], $kasir);
                    $dualOk = $supAsCust->linked_supplier_id === $supplier->id
                        && $custWalkin->fresh()->linked_supplier_id === $custAsSup->id;

                    $ok = $nonCorpBlocked && $limitBlocked && $isPartial && $isPaid && ! empty($apJrn->id) && $dualOk;

                    return [
                        $ok,
                        'Non-corp & over-limit ditolak, AR PARTIAL→PAID, AP & Dual-role OK',
                        "NonCorp={$nonCorpBlocked}, Limit={$limitBlocked}, AR={$isPartial}→{$isPaid}, AP=YA, Dual={$dualOk}",
                        'Seluruh ketentuan kredit korporat, pelunasan AR/AP, dan peran ganda kontak terpenuhi.',
                    ];
                }
            );

            // ST-16: Ketentuan Keras (Jurnal Timpang, RBAC Payroll, Interupsi Selesai, Tenggat 23:59:59 & Neraca Akhir)
            $runCase(
                'ST-16',
                'Ketentuan Keras',
                'Tolak Jurnal Timpang, RBAC Payroll, Interupsi Audit, KEP-003 & Neraca Akhir',
                'Timpang ditolak; Kasir dilarang GAJI/HONOR; Interupsi wajib alasan; Due=23:59:59; 0 timpang',
                function () use ($ledgerSvc, $ticketsSvc, $txSvc, $custWalkin, $brandAsus, $acctKas, $acctBank, $kasir, $teknisi): array {
                    $unbalancedBlocked = false;
                    try {
                        $ledgerSvc->createBalancedJournal(
                            entryDate: now()->toDateString(),
                            description: 'Uji Timpang Selftest',
                            referenceType: JournalReferenceType::CASH_TRANSFER,
                            referenceId: null,
                            lines: [
                                ['account' => $acctBank, 'debit' => '50000.00', 'credit' => '0.00'],
                                ['account' => $acctKas, 'debit' => '0.00', 'credit' => '45000.00'],
                            ],
                            createdBy: $kasir,
                        );
                    } catch (DomainException) {
                        $unbalancedBlocked = true;
                    }

                    $payrollRbacBlocked = false;
                    try {
                        $ledgerSvc->recordPayrollPayment('GAJI', 'Staf', '1000000.00', $kasir, $acctKas->id);
                    } catch (ForbiddenDomainException) {
                        $payrollRbacBlocked = true;
                    }
                    $kasirPayrollHasSalary = collect($ledgerSvc->listPayrollPayments($kasir))
                        ->contains(fn (array $p) => in_array($p['category'], ['GAJI', 'HONOR'], true));

                    // Interupsi selesai wajib alasan & tersalin ke faktur
                    $tInt = $ticketsSvc->createTicket([
                        'customer_id' => $custWalkin->id,
                        'brand_id' => $brandAsus->id,
                        'device_model' => 'Urgent Unit',
                        'initial_complaint' => 'Butuh cepat tanpa QC penuh',
                    ], $kasir);
                    $ticketsSvc->claimTicket($tInt->id, $teknisi);
                    $interruptNoReasonBlocked = false;
                    try {
                        $ticketsSvc->finishTicket($tInt->id, $teknisi, isInterrupted: true, interruptionReason: '');
                    } catch (DomainException) {
                        $interruptNoReasonBlocked = true;
                    }
                    $reasonText = 'Customer buru-buru ke luar kota';
                    $ticketsSvc->finishTicket($tInt->id, $teknisi, isInterrupted: true, interruptionReason: $reasonText);
                    $intAuditOk = AuditLog::query()
                        ->where('action', 'INTERUPSI_SELESAI')
                        ->where('entity_id', $tInt->id)
                        ->exists();
                    $invInt = $txSvc->checkoutSalesInvoice([
                        'ticket_id' => $tInt->id,
                        'service_fee' => '75000.00',
                        'payment_splits' => [
                            ['payment_method' => PaymentMethod::CASH, 'account_id' => $acctKas->id, 'amount' => '75000.00'],
                        ],
                    ], $kasir);
                    $snapshotOk = $invInt->interruption_reason_snapshot === $reasonText;

                    // Aturan KEP-003: '1 Minggu' berakhir tepat 23:59:59 hari ke-7
                    $base = Carbon::create(2026, 12, 1, 9, 15, 0);
                    $due = ServiceTicketManager::parseDurationToDueAt('1 Minggu', $base);
                    $dueOk = $due !== null && $due->format('Y-m-d H:i:s') === '2026-12-08 23:59:59';

                    // Audit akhir seluruh jurnal in-memory setelah ST-01..ST-16
                    $allEntries = JournalEntry::query()->with('lines')->get();
                    $unbalancedCount = 0;
                    foreach ($allEntries as $entry) {
                        $d = Money::ZERO;
                        $c = Money::ZERO;
                        foreach ($entry->lines as $ln) {
                            $d = Money::add($d, $ln->debit);
                            $c = Money::add($c, $ln->credit);
                        }
                        if (Money::compare($d, $c) !== 0 || ! Money::isPositive($d)) {
                            $unbalancedCount++;
                        }
                    }
                    $bsFinal = $ledgerSvc->getBalanceSheet();

                    $ok = $unbalancedBlocked
                        && $payrollRbacBlocked
                        && ! $kasirPayrollHasSalary
                        && $interruptNoReasonBlocked
                        && $intAuditOk
                        && $snapshotOk
                        && $dueOk
                        && $unbalancedCount === 0
                        && $bsFinal['is_balanced'];

                    return [
                        $ok,
                        'Timpang/Payroll/Interupsi terblokir, KEP-003=23:59:59, 0 jurnal timpang & Neraca Seimbang',
                        "UnbalBlk={$unbalancedBlocked}, PayRBAC={$payrollRbacBlocked}/Hide=".(! $kasirPayrollHasSalary ? 'YA' : 'NO').", Int={$interruptNoReasonBlocked}/{$intAuditOk}/{$snapshotOk}, Due={$dueOk}, Jurnal={$allEntries->count()}(bad={$unbalancedCount}), BS=".($bsFinal['is_balanced'] ? 'SEIMBANG' : 'TIMPANG'),
                        'Seluruh ketentuan keras konsep akuntansi, RBAC, SOP darurat, dan SLA terverifikasi 100%.',
                    ];
                }
            );
        } finally {
            DB::setDefaultConnection($previousDefault);
            DB::purge('selftest_memory');
        }

        $passedCount = count(array_filter($results, fn (array $r) => $r['passed']));
        $failedCount = count($results) - $passedCount;

        return [
            'executed_at' => now()->toIso8601String(),
            'database_isolated' => true,
            'total_tests' => count($results),
            'passed' => $passedCount,
            'failed' => $failedCount,
            'all_passed' => $failedCount === 0,
            'total_duration_ms' => round((microtime(true) - $startedAll) * 1000, 2),
            'cases' => $results,
        ];
    }
}
