<?php

namespace Tests\Feature;

use App\Enums\JournalReferenceType;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseInvoiceType;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesItemType;
use App\Enums\SyncStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ForbiddenDomainException;
use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\ServiceTicket;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountingLedgerService;
use App\Services\DualAIService;
use App\Services\InternalSyncService;
use App\Services\InventoryService;
use App\Services\PIISanitizer;
use App\Services\QRCodeService;
use App\Services\SystemSelfTestRunner;
use App\Services\TransactionService;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Fase2ServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_test_runner_passes_all_16_scenarios_without_touching_main_db(): void
    {
        $this->seed(DatabaseSeeder::class);
        $ticketsBefore = ServiceTicket::query()->count();
        $journalsBefore = JournalEntry::query()->count();

        $report = (new SystemSelfTestRunner())->runAll();

        $this->assertTrue($report['database_isolated']);
        $this->assertSame(16, $report['total_tests']);
        $this->assertSame(0, $report['failed'], 'Kasus gagal: '.json_encode(array_values(array_filter($report['cases'], fn ($c) => ! $c['passed']))));
        $this->assertSame(16, $report['passed']);
        $this->assertTrue($report['all_passed']);

        // Pastikan DB utama tidak tersentuh oleh selftest in-memory
        $this->assertSame($ticketsBefore, ServiceTicket::query()->count());
        $this->assertSame($journalsBefore, JournalEntry::query()->count());
    }

    public function test_accounting_ledger_guards_payroll_rbac_and_daily_closing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $ledger = new AccountingLedgerService();

        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $kas = ChartOfAccount::query()->where('code', '1-101')->firstOrFail();
        $bank = ChartOfAccount::query()->where('code', '1-102')->firstOrFail();

        // Jurnal tidak seimbang wajib ditolak
        try {
            $ledger->createBalancedJournal(
                entryDate: now()->toDateString(),
                description: 'Uji Timpang',
                referenceType: JournalReferenceType::CASH_TRANSFER,
                referenceId: null,
                lines: [
                    ['account' => $bank, 'debit' => '100000.00', 'credit' => '0.00'],
                    ['account' => $kas, 'debit' => '0.00', 'credit' => '90000.00'],
                ],
                createdBy: $owner,
            );
            $this->fail('Jurnal tidak seimbang seharusnya melempar DomainException.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('tidak seimbang', $e->getMessage());
        }

        // Kasir ditolak mencatat GAJI dan HONOR
        foreach (['GAJI', 'HONOR'] as $restricted) {
            try {
                $ledger->recordPayrollPayment($restricted, 'Staf', '500000.00', $kasir, $kas->id);
                $this->fail("Kasir tidak boleh mencatat {$restricted}.");
            } catch (ForbiddenDomainException $e) {
                $this->assertStringContainsString('Manager atau Owner', $e->getMessage());
            }
        }

        // Kasir diizinkan mencatat UANG_MAKAN, Owner mencatat GAJI
        $ledger->recordPayrollPayment('UANG_MAKAN', 'Tim Harian', '100000.00', $kasir, $kas->id);
        $ledger->recordPayrollPayment('GAJI', 'Teknisi Senior', '3000000.00', $owner, $bank->id, 'Des 2026');

        // Kasir tidak melihat entri GAJI
        $this->assertCount(1, $ledger->listPayrollPayments($kasir));
        $this->assertCount(2, $ledger->listPayrollPayments($owner));

        // Transfer Kas -> Bank
        $ledger->transferCashBank($kas->id, $bank->id, '200000.00', $owner);

        $bs = $ledger->getBalanceSheet();
        $this->assertTrue($bs['is_balanced']);

        $closing = $ledger->generateDailyClosing();
        $this->assertSame('3100000.00', Money::normalize($closing->total_operating_expense));
    }

    public function test_qr_code_service_svg_png_and_mask_phone(): void
    {
        $qr = new QRCodeService('http://synchtech.local/track');

        $svg = $qr->generateSvg('RCPT-PC-TEST1234');
        $this->assertStringContainsString('<svg', $svg);

        $png = $qr->generatePngBase64('WAR-PC-TEST1234');
        $this->assertStringStartsWith('data:image/png;base64,', $png);

        $this->assertSame('0812****7890', QRCodeService::maskPhone('081234567890'));
        $this->assertSame('08***56', QRCodeService::maskPhone('081256'));
        $this->assertSame('****', QRCodeService::maskPhone('1234'));
        $this->assertSame('http://synchtech.local/track/TOKEN1', $qr->buildPublicTrackingUrl('TOKEN1'));
    }

    public function test_inventory_opname_and_dual_role_customer_supplier(): void
    {
        $this->seed(DatabaseSeeder::class);
        $inv = new InventoryService();
        $tx = new TransactionService();

        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $acctKas = ChartOfAccount::query()->where('code', '1-101')->firstOrFail();
        $item = Item::query()->where('sku', 'ACC-PC-MOUSE')->firstOrFail();

        // Beli 5 unit @ Rp 40.000
        $tx->createPurchaseInvoice([
            'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
            'payment_method' => PaymentMethod::CASH,
            'account_id' => $acctKas->id,
            'items' => [['item_id' => $item->id, 'quantity' => 5, 'unit_price' => '40000.00']],
        ], $kasir);

        // Opname fisik 4 unit (-1 selisih kurang)
        $opname = $inv->createOpname([['item_id' => $item->id, 'physical_qty' => 4, 'notes' => '1 unit cacat']], $kasir);
        $approved = $inv->approveOpname($opname->id, $owner);
        $this->assertNotNull($approved->journal_entry_id);
        $this->assertSame(4, (int) $item->fresh()->stock_on_hand);

        // Peran ganda: Supplier -> Customer
        $supplier = Supplier::query()->where('supplier_code', 'SUP-001')->firstOrFail();
        $newCust = $inv->createCustomerFromSupplier($supplier->id, ['credit_limit' => '5000000.00'], $kasir);
        $this->assertSame($supplier->id, $newCust->linked_supplier_id);
        $this->assertTrue($newCust->is_corporate);

        // Peran ganda: Customer -> Supplier
        $walkin = Customer::query()->where('customer_code', 'CUST-WALKIN')->firstOrFail();
        $newSup = $inv->createSupplierFromCustomer($walkin->id, ['bank_account' => 'BCA 999'], $kasir);
        $this->assertSame($newSup->id, $walkin->fresh()->linked_supplier_id);
    }

    public function test_transaction_void_purchase_ar_credit_limit_and_payments(): void
    {
        $this->seed(DatabaseSeeder::class);
        $tx = new TransactionService();

        $spv = User::query()->where('username', 'spv')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $acctKas = ChartOfAccount::query()->where('code', '1-101')->firstOrFail();
        $item = Item::query()->where('sku', 'ACC-PC-HDMI')->firstOrFail();
        $walkin = Customer::query()->where('customer_code', 'CUST-WALKIN')->firstOrFail();
        $corp = Customer::query()->where('customer_code', 'CUST-CORP-001')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();

        // Pembelian kredit -> void mengembalikan stok & membuat jurnal pembalik
        $pb = $tx->createPurchaseInvoice([
            'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY,
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::CREDIT_AP,
            'items' => [['item_id' => $item->id, 'quantity' => 3, 'unit_price' => '20000.00']],
        ], $kasir);
        $this->assertSame(3, (int) $item->fresh()->stock_on_hand);

        $voidedPb = $tx->voidPurchaseInvoice($pb->id, 'Salah kirim supplier', $spv);
        $this->assertNotNull($voidedPb->void_journal_entry_id);
        $this->assertSame(0, (int) $item->fresh()->stock_on_hand);

        // Pelanggan non-korporat ditolak tempo (AR)
        try {
            $tx->checkoutSalesInvoice([
                'customer_id' => $walkin->id,
                'extra_items' => [['item_type' => SalesItemType::SERVICE_FEE, 'description' => 'Cek', 'quantity' => 1, 'unit_price' => '50000.00']],
                'payment_splits' => [['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => '50000.00']],
            ], $kasir);
            $this->fail('Pelanggan non-korporat tidak boleh tempo AR.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('korporat', $e->getMessage());
        }

        // Korporat melebihi limit kredit ditolak
        $corp->update(['credit_limit' => '100000.00']);
        try {
            $tx->checkoutSalesInvoice([
                'customer_id' => $corp->id,
                'service_fee' => '150000.00',
                'payment_splits' => [['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => '150000.00']],
            ], $kasir);
            $this->fail('AR melebihi limit kredit seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('limit kredit', $e->getMessage());
        }

        // Korporat dalam limit -> bayar sebagian -> lunas
        $inv = $tx->checkoutSalesInvoice([
            'customer_id' => $corp->id,
            'service_fee' => '100000.00',
            'payment_splits' => [['payment_method' => PaymentMethod::RECEIVABLE_AR, 'amount' => '100000.00']],
        ], $kasir);
        $this->assertSame(SalesInvoiceStatus::UNPAID, $inv->status);

        $tx->recordArPayment($inv->id, '40000.00', PaymentMethod::CASH, $kasir, $acctKas->id);
        $this->assertSame(SalesInvoiceStatus::PARTIAL, $inv->fresh()->status);

        $tx->recordArPayment($inv->id, '60000.00', PaymentMethod::CASH, $kasir, $acctKas->id);
        $this->assertSame(SalesInvoiceStatus::PAID, $inv->fresh()->status);
        $this->assertSame('0.00', Money::normalize($inv->fresh()->receivable_amount));

        // Pembayaran hutang supplier
        $apJrn = $tx->recordApPayment($supplier->id, '25000.00', PaymentMethod::CASH, $kasir, $acctKas->id);
        $this->assertNotEmpty($apJrn->journal_number);

        // Pengingat rutin H-3 (tanggal 18 -> Listrik jatuh tempo 18 & WiFi 20)
        $due = $tx->listDueRecurringExpenses(now()->setDay(18));
        $this->assertNotEmpty($due);
    }

    public function test_dual_ai_sanitizer_gemini_cache_and_ollama_standby(): void
    {
        $this->seed(DatabaseSeeder::class);

        $raw = 'Nama: Andi Wijaya, Email: andi@contoh.com, HP: +6281234567890, Alamat: Jl. Sudirman No 10, HPP: Rp 250.000, laptop short 19V';
        $clean = PIISanitizer::sanitize($raw);
        $this->assertStringNotContainsString('Andi Wijaya', $clean);
        $this->assertStringNotContainsString('andi@contoh.com', $clean);
        $this->assertStringNotContainsString('81234567890', $clean);
        $this->assertStringNotContainsString('Sudirman', $clean);
        $this->assertStringNotContainsString('250.000', $clean);
        $this->assertStringContainsString('short 19V', $clean);

        config([
            'synchtech.ollama_base_url' => 'http://127.0.0.1:11434',
            'synchtech.gemini_api_key' => 'test-key-123',
        ]);

        Http::fake([
            '127.0.0.1:11434/*' => Http::response([], 503),
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Cek jalur VIN 19V dan kapasitor filter.']]]],
                ],
            ], 200),
        ]);

        $ai = new DualAIService();
        $ownerRes = $ai->queryOwnerFinance('Bagaimana laba hari ini?');
        $this->assertSame('STANDBY', $ownerRes['status']);
        $this->assertStringContainsString('STANDBY', $ownerRes['answer']);

        $first = $ai->assistDiagnosis('Asus', 'X441', 'Short 19V, Nama: Budi, HP: 081234567890');
        $this->assertFalse($first['cached']);
        $this->assertStringNotContainsString('Budi', $first['sanitized_prompt']);
        $this->assertStringContainsString('VIN 19V', $first['response_text']);

        $second = $ai->assistDiagnosis('Asus', 'X441', 'Short 19V, Nama: Budi, HP: 081234567890');
        $this->assertTrue($second['cached']);
        $this->assertSame(1, $second['hit_count']);
    }

    public function test_internal_sync_service_pending_apply_and_idempotency(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sync = new InternalSyncService();
        $owner = User::query()->where('username', 'owner')->firstOrFail();

        $audit = AuditLog::query()->create([
            'actor_id' => $owner->id,
            'actor_role' => $owner->role->value,
            'action' => 'SYNC_TEST_EVENT',
            'entity_type' => 'TEST',
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $pending = $sync->getPendingRecords();
        $this->assertContains("audit_logs:{$audit->id}", $pending['record_ids']);

        // Replay append-only record yang sama -> harus di-skip secara idempoten
        $env = collect($pending['records'])->firstWhere('id', $audit->id);
        $applyRes = $sync->applyRecords([$env]);
        $this->assertSame(0, $applyRes['applied']);
        $this->assertSame(1, $applyRes['skipped']);
        $this->assertEmpty($applyRes['errors']);

        // Tandai synced
        $marked = $sync->markSynced(["audit_logs:{$audit->id}"]);
        $this->assertSame(1, $marked);
        $this->assertSame(SyncStatus::SYNCED->value, $audit->fresh()->sync_status);

        // Delta sejak 1 jam lalu memuat record terbaru
        $delta = $sync->getDeltaSince(now()->subHour());
        $this->assertNotEmpty($delta['records']);
        $this->assertNotNull($sync->getLastTimestamp());
    }
}
