<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\NormalBalance;
use App\Enums\PartCostBearer;
use App\Enums\PartUsageStatus;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseInvoiceType;
use App\Enums\SalesItemType;
use App\Enums\TicketStatus;
use App\Exceptions\DomainException;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\PayrollRecord;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\SalesReturn;
use App\Models\ServiceTicket;
use App\Models\Supplier;
use App\Models\TicketPartUsage;
use App\Models\User;
use App\Services\AccountingLedgerService;
use App\Services\TransactionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Fase5ErdV11IntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_purchase_payments_track_initial_dp_and_installments(): void
    {
        $tx = app(TransactionService::class);
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $item = Item::query()->where('sku', 'like', 'SP-%')->firstOrFail();

        $pi = $tx->createPurchaseInvoice([
            'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::CREDIT_AP,
            'paid_now_amount' => 200000,
            'paid_now_method' => 'CASH',
            'items' => [
                ['item_id' => $item->id, 'quantity' => 5, 'unit_price' => 100000],
            ],
        ], $owner);

        $this->assertSame('PARTIAL', $pi->payment_status);
        $this->assertSame(1, PurchasePayment::query()->where('purchase_invoice_id', $pi->id)->count());

        $tx->payPurchaseInvoice($pi->id, [
            'amount' => 150000,
            'payment_method' => 'BANK_TRANSFER',
            'reference_number' => 'TRF-BCA-001',
            'notes' => 'Cicilan kedua',
        ], $owner);

        $pi->refresh();
        $this->assertSame('PARTIAL', $pi->payment_status);
        $this->assertSame('350000.00', $pi->paid_amount);
        $this->assertSame('150000.00', $pi->payable_amount);
        $this->assertSame(2, $pi->payments()->count());
        $this->assertDatabaseHas('purchase_payments', [
            'purchase_invoice_id' => $pi->id,
            'reference_number' => 'TRF-BCA-001',
            'amount' => 150000,
        ]);
    }

    public function test_partial_purchase_return_reduces_stock_and_payable(): void
    {
        $tx = app(TransactionService::class);
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $item = Item::query()->where('sku', 'like', 'SP-%')->firstOrFail();
        $stockBefore = (int) $item->stock_on_hand;

        $pi = $tx->createPurchaseInvoice([
            'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::CREDIT_AP,
            'is_pkp' => true,
            'items' => [
                ['item_id' => $item->id, 'quantity' => 5, 'unit_price' => 100000],
            ],
        ], $owner);

        $piItem = $pi->items->firstOrFail();
        $ret = $tx->createPurchaseReturn($pi->id, [
            'refund_method' => 'REDUCE_AP',
            'reason' => '1 unit rusak saat diterima',
            'items' => [
                ['purchase_invoice_item_id' => $piItem->id, 'quantity' => 1],
            ],
        ], $owner);

        $this->assertInstanceOf(PurchaseReturn::class, $ret);
        $this->assertSame('100000.00', $ret->subtotal);
        $this->assertSame('11000.00', $ret->tax_amount);
        $this->assertSame('111000.00', $ret->total_amount);
        $this->assertSame($stockBefore + 4, (int) $item->fresh()->stock_on_hand);
        $this->assertSame('444000.00', $pi->fresh()->payable_amount);
    }

    public function test_sales_pkp_and_partial_sales_return(): void
    {
        $tx = app(TransactionService::class);
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $customer = Customer::query()->where('is_corporate', true)->firstOrFail();
        $item = Item::query()->where('sku', 'like', 'ACC-%')->firstOrFail();
        $item->update(['stock_on_hand' => 10, 'hpp_average' => 50000]);

        $inv = $tx->checkoutSalesInvoice([
            'customer_id' => $customer->id,
            'is_pkp' => true,
            'extra_items' => [
                [
                    'item_type' => SalesItemType::SPAREPART,
                    'item_id' => $item->id,
                    'description' => $item->standardized_name,
                    'quantity' => 2,
                    'unit_price' => 100000,
                    'warranty_days' => 30,
                ],
            ],
            'payment_splits' => [
                ['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => 222000],
            ],
        ], $owner);

        $this->assertTrue($inv->is_pkp);
        $this->assertSame('22000.00', $inv->tax_amount);
        $this->assertSame('222000.00', $inv->grand_total);
        $this->assertSame(8, (int) $item->fresh()->stock_on_hand);

        $invItem = $inv->items->firstOrFail();
        $ret = $tx->createSalesReturn($inv->id, [
            'refund_method' => 'REDUCE_AR',
            'reason' => 'Tukar ukuran 1 pcs',
            'items' => [
                ['sales_invoice_item_id' => $invItem->id, 'quantity' => 1],
            ],
        ], $owner);

        $this->assertInstanceOf(SalesReturn::class, $ret);
        $this->assertSame('111000.00', $ret->total_amount);
        $this->assertSame(9, (int) $item->fresh()->stock_on_hand);
        $this->assertSame('111000.00', $inv->fresh()->receivable_amount);
    }

    public function test_accounting_period_close_blocks_posting_until_reopened(): void
    {
        $ledger = app(AccountingLedgerService::class);
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $ym = '2026-11';
        $period = $ledger->closeAccountingPeriod($ym, $owner, 'Tutup buku November');
        $this->assertTrue($period->is_closed);

        $cash = $ledger->getAccountByCode('1-101');
        $rev = $ledger->getAccountByCode('4-101');

        try {
            $ledger->createBalancedJournal(
                entryDate: '2026-11-15',
                description: 'Coba input mundur',
                referenceType: \App\Enums\JournalReferenceType::MANUAL_JOURNAL,
                referenceId: null,
                lines: [
                    ['account' => $cash, 'debit' => 50000, 'credit' => 0],
                    ['account' => $rev, 'debit' => 0, 'credit' => 50000],
                ],
                createdBy: $owner,
            );
            $this->fail('Harusnya ditolak karena periode sudah ditutup.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sudah ditutup buku', $e->getMessage());
        }

        $reopened = $ledger->reopenAccountingPeriod($period->id, $owner, 'Koreksi auditor');
        $this->assertFalse($reopened->is_closed);

        $entry = $ledger->createBalancedJournal(
            entryDate: '2026-11-15',
            description: 'Koreksi setelah dibuka',
            referenceType: \App\Enums\JournalReferenceType::MANUAL_JOURNAL,
            referenceId: null,
            lines: [
                ['account' => $cash, 'debit' => 50000, 'credit' => 0],
                ['account' => $rev, 'debit' => 0, 'credit' => 50000],
            ],
            createdBy: $owner,
        );
        $this->assertTrue($entry->is_posted);
    }

    public function test_payroll_record_settles_technician_part_deduction(): void
    {
        $ledger = app(AccountingLedgerService::class);
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $tech = User::query()->where('username', 'teknisi1')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $brand = MasterBrand::query()->firstOrFail();
        $item = Item::query()->where('sku', 'like', 'SP-%')->firstOrFail();
        $cash = $ledger->getAccountByCode('1-101');

        $ticket = ServiceTicket::query()->create([
            'ticket_number' => 'PC-SRV-TEST-PAY1',
            'public_qr_token' => bin2hex(random_bytes(8)),
            'unit_qr_code' => 'UNIT-TEST-PAY1',
            'receipt_qr_code' => 'RCPT-TEST-PAY1',
            'customer_id' => $customer->id,
            'received_by_id' => $owner->id,
            'technician_id' => $tech->id,
            'brand_id' => $brand->id,
            'device_model' => 'Test Laptop',
            'initial_complaint' => 'Ganti part',
            'status' => TicketStatus::SELESAI,
        ]);

        $usage = TicketPartUsage::query()->create([
            'ticket_id' => $ticket->id,
            'item_id' => $item->id,
            'quantity' => 1,
            'unit_hpp_snapshot' => 250000,
            'unit_sell_price' => 0,
            'cost_bearer' => PartCostBearer::TECHNICIAN_DEDUCTION,
            'usage_status' => PartUsageStatus::INVOICED,
            'reserved_by_id' => $owner->id,
            'reserved_at' => now(),
        ]);

        $res = $ledger->recordPayrollPayment(
            category: 'GAJI',
            recipientName: $tech->full_name,
            amount: 3000000,
            actor: $owner,
            accountId: $cash->id,
            periodLabel: 'Des 2026',
            userId: $tech->id,
            periodYm: '2026-12',
            deductionUsageIds: [$usage->id],
        );

        $this->assertSame('3000000.00', $res['gross_amount']);
        $this->assertSame('250000.00', $res['deduction_amount']);
        $this->assertSame('2750000.00', $res['net_amount']);
        $this->assertSame(1, PayrollRecord::query()->count());
        $this->assertSame($res['id'], $usage->fresh()->deducted_payroll_record_id);
    }

    public function test_contra_revenue_reduces_income_and_gross_margin(): void
    {
        $tx = app(TransactionService::class);
        $ledger = app(AccountingLedgerService::class);
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $item = Item::query()->where('sku', 'like', 'ACC-%')->firstOrFail();
        $item->update(['stock_on_hand' => 10, 'hpp_average' => 40000]);

        $inv = $tx->checkoutSalesInvoice([
            'customer_id' => $customer->id,
            'extra_items' => [[
                'item_type' => SalesItemType::SPAREPART,
                'item_id' => $item->id,
                'description' => $item->standardized_name,
                'quantity' => 3,
                'unit_price' => 100000,
                'warranty_days' => 30,
            ]],
            'payment_splits' => [
                ['payment_method' => PaymentMethod::CASH, 'amount' => 300000],
            ],
        ], $owner);

        $tx->createSalesReturn($inv->id, [
            'refund_method' => 'CASH',
            'reason' => 'Retur 1 pcs',
            'items' => [['sales_invoice_item_id' => $inv->items->firstOrFail()->id, 'quantity' => 1]],
        ], $owner);

        $today = now()->toDateString();
        $gm = $ledger->getGrossMarginReport($today, $today);
        $inc = $ledger->getIncomeStatement($today, $today);
        $bs = $ledger->getBalanceSheet($today);

        $this->assertSame('100000.00', $gm['sales_return']);
        $this->assertSame('200000.00', $gm['total_revenue']);
        $this->assertSame('80000.00', $gm['total_cogs']);
        $this->assertSame('120000.00', $gm['gross_profit']);
        $this->assertSame('200000.00', $inc['total_revenue']);

        // Neraca wajib seimbang & Laba Periode Berjalan wajib identik dengan Laba Bersih
        $this->assertTrue($bs['is_balanced'], 'Balance sheet must stay balanced after sales return (4-104).');
        $this->assertSame($inc['net_profit'], $bs['current_period_net_profit']);
        $rightSide = \App\Support\Money::add(
            \App\Support\Money::add($bs['total_liabilities'], $bs['total_equity']),
            $bs['current_period_net_profit']
        );
        $this->assertSame(0, \App\Support\Money::compare($bs['total_assets'], $rightSide));
    }

    public function test_sync_map_includes_all_v1_1_tables_in_parent_order_and_watermark(): void
    {
        $sync = app(\App\Services\InternalSyncService::class);
        $keys = array_keys(\App\Services\InternalSyncService::SYNC_MODEL_MAP);

        foreach ([
            'accounting_periods', 'payroll_records', 'purchase_payments',
            'purchase_returns', 'purchase_return_items', 'sales_returns', 'sales_return_items',
        ] as $tbl) {
            $this->assertContains($tbl, $keys, "Missing {$tbl} in SYNC_MODEL_MAP");
        }

        $this->assertLessThan(
            array_search('ticket_part_usages', $keys, true),
            array_search('payroll_records', $keys, true),
        );
        $this->assertLessThan(
            array_search('purchase_payments', $keys, true),
            array_search('purchase_invoices', $keys, true),
        );
        $this->assertLessThan(
            array_search('sales_returns', $keys, true),
            array_search('sales_invoices', $keys, true),
        );

        $wm = $sync->updateWatermark('GATEWAY', 'push', 'OK');
        $this->assertSame('GATEWAY', $wm->peer_node);
        $this->assertNotNull($wm->last_push_at);
    }

    public function test_report_ap_uses_payable_amount_and_excludes_paid_invoices(): void
    {
        $tx = app(TransactionService::class);
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $item = Item::query()->where('sku', 'like', 'SP-%')->firstOrFail();

        $paid = $tx->createPurchaseInvoice([
            'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::CREDIT_AP,
            'paid_now_amount' => 100000,
            'items' => [['item_id' => $item->id, 'quantity' => 1, 'unit_price' => 100000]],
        ], $owner);
        $partial = $tx->createPurchaseInvoice([
            'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::CREDIT_AP,
            'paid_now_amount' => 50000,
            'items' => [['item_id' => $item->id, 'quantity' => 2, 'unit_price' => 100000]],
        ], $owner);

        $resp = $this->actingAs($owner)->get(route('reports.index'));
        $resp->assertOk();
        $resp->assertSee('150.000');
        $resp->assertDontSee($paid->invoice_number . '</td>', false);
        $this->assertSame('150000.00', $partial->fresh()->payable_amount);
    }

    public function test_missing_belongs_to_relations_and_pkp_sales_pdf(): void
    {
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $brand = MasterBrand::query()->firstOrFail();
        $item = Item::query()->where('sku', 'like', 'ACC-%')->firstOrFail();
        $item->update(['stock_on_hand' => 5, 'hpp_average' => 50000]);

        $tx = app(TransactionService::class);
        $inv = $tx->checkoutSalesInvoice([
            'customer_id' => $customer->id,
            'is_pkp' => true,
            'extra_items' => [[
                'item_type' => SalesItemType::SPAREPART,
                'item_id' => $item->id,
                'description' => $item->standardized_name,
                'quantity' => 1,
                'unit_price' => 100000,
                'warranty_days' => 30,
            ]],
            'payment_splits' => [
                ['payment_method' => PaymentMethod::CASH, 'amount' => 111000],
            ],
        ], $owner);

        $ticket = ServiceTicket::query()->create([
            'ticket_number' => 'PC-SRV-TEST-REL1',
            'public_qr_token' => bin2hex(random_bytes(8)),
            'unit_qr_code' => 'UNIT-TEST-REL1',
            'receipt_qr_code' => 'RCPT-TEST-REL1',
            'customer_id' => $customer->id,
            'received_by_id' => $owner->id,
            'brand_id' => $brand->id,
            'device_model' => 'ThinkPad',
            'initial_complaint' => 'RMA test',
            'parent_sales_invoice_id' => $inv->id,
            'interrupted_by_id' => $owner->id,
            'status' => TicketStatus::MASUK,
        ]);

        $this->assertSame($inv->id, $ticket->parentSalesInvoice?->id);
        $this->assertSame($owner->id, $ticket->interruptedBy?->id);
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\BelongsTo::class, $inv->voidedBy());
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\BelongsTo::class, (new \App\Models\PurchaseInvoice())->voidedBy());

        $forms = app(\App\Services\FormTemplateService::class);
        $rendered = view('pdf.sales-invoice', [
            'invoice' => $inv->load(['customer', 'items.item', 'paymentSplits.account', 'creator']),
            'company' => $forms->getCompanyProfile(),
            'template' => $forms->getActiveTemplate('sales_invoice'),
            'logoBase64' => null,
            'qrisBase64' => null,
            'invoiceQr' => null,
            'customerQr' => null,
            'unitQr' => null,
            'warrantyQr' => null,
            'itemQrs' => [],
            'terbilang' => $forms->terbilang($inv->grand_total),
        ])->render();
        $this->assertStringContainsString('PPN 11%', $rendered);
    }

    public function test_dedicated_purchase_and_sales_return_pages_render(): void
    {
        $owner = User::query()->where('username', 'owner')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('purchases.returns'))
            ->assertOk()
            ->assertSee('Retur Pembelian (Nota Debit)')
            ->assertSee('Buat Retur Pembelian Parsial');

        $this->actingAs($owner)
            ->get(route('sales.returns'))
            ->assertOk()
            ->assertSee('Retur Penjualan &amp; Klaim Garansi (RMA)', false)
            ->assertSee('Buat Retur Penjualan Parsial')
            ->assertDontSee('Retur Pembelian Parsial');
    }
}
