<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PurchaseInvoiceType;
use App\Models\AppSetting;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\SalesInvoice;
use App\Models\ServiceTicket;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Fase3WebUiAndPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_dashboard_servis_technician_public_and_pdf(): void
    {
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $teknisi = User::query()->where('username', 'teknisi1')->firstOrFail();
        $cust = Customer::query()->where('customer_code', 'CUST-WALKIN')->firstOrFail();
        $brand = MasterBrand::query()->where('name', 'Asus')->firstOrFail();
        $dt = MasterDeviceType::query()->where('name', 'Laptop')->firstOrFail();
        $kas = ChartOfAccount::query()->where('code', '1-101')->firstOrFail();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Tanda Terima Baru');
        $this->actingAs($kasir)->get(route('servis.index'))->assertOk();
        $this->actingAs($kasir)->get(route('servis.history'))->assertOk();
        $this->actingAs($kasir)->get(route('reminders.index'))->assertOk();

        // Buat tanda terima + DP awal
        $res = $this->actingAs($kasir)->post(route('servis.store'), [
            'customer_id' => $cust->id,
            'device_type_id' => $dt->id,
            'brand_id' => $brand->id,
            'device_model' => 'Vivobook E2E',
            'accessories_checklist' => ['Charger / Adaptor'],
            'initial_complaint' => 'Mati total saat uji E2E',
            'unit_left_at_shop' => 1,
            'duration_value' => 7,
            'duration_unit' => 'Hari',
            'estimated_service_fee' => 150000,
            'initial_dp_amount' => 50000,
            'initial_dp_method' => 'CASH',
            'initial_dp_account_id' => $kas->id,
            'submit_action' => 'save',
        ]);
        $res->assertRedirect();

        $ticket = ServiceTicket::query()->where('device_model', 'Vivobook E2E')->firstOrFail();
        $this->assertSame('1 Minggu', $ticket->estimated_duration);

        // Detail, stiker & PDF tanda terima
        $this->actingAs($kasir)->get(route('servis.show', $ticket->id))->assertOk()->assertSee($ticket->ticket_number);
        $this->actingAs($kasir)->get(route('servis.sticker', $ticket->id))->assertOk()->assertSee('<svg', false);
        $this->actingAs($kasir)->get(route('servis.pdf', $ticket->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Portal publik TANPA login (lewat token tiket MAUPUN kode stiker barang DEV-...)
        auth()->logout();
        $pub = $this->get(route('public.track', $ticket->public_qr_token));
        $pub->assertOk()->assertSee($ticket->ticket_number)->assertDontSee('hpp');
        $this->get(route('public.track', $ticket->device->device_code))
            ->assertOk()
            ->assertSee($ticket->ticket_number);

        // Workspace teknisi: klaim, diagnosa, running test, selesai
        $this->actingAs($teknisi)->get(route('technician.index'))->assertOk()->assertSee($ticket->ticket_number);
        $this->actingAs($teknisi)->post(route('technician.claim', $ticket->id))->assertRedirect();
        $this->actingAs($teknisi)->post(route('technician.diagnosis', $ticket->id), [
            'diagnosis_damage' => 'Short 19V/3V-5V',
            'diagnosis_action' => 'Ganti IC, Jumper Jalur',
            'diagnosis_ic_location' => 'PU401',
        ])->assertRedirect();
        $this->actingAs($teknisi)->post(route('technician.running-test', $ticket->id))->assertRedirect();
        $this->actingAs($teknisi)->post(route('technician.finish', $ticket->id))->assertRedirect();
        $this->assertSame('SELESAI', $ticket->fresh()->status->value);
    }

    public function test_sales_purchases_contacts_catalog_finance_reports_and_pdfs(): void
    {
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $teknisi = User::query()->where('username', 'teknisi1')->firstOrFail();
        $kas = ChartOfAccount::query()->where('code', '1-101')->firstOrFail();
        $mouse = Item::query()->where('sku', 'ACC-PC-MOUSE')->firstOrFail();
        $timah = Item::query()->where('sku', 'OP-CON-001')->firstOrFail();
        $cust = Customer::query()->where('customer_code', 'CUST-WALKIN')->firstOrFail();
        $sup = Supplier::query()->where('supplier_code', 'SUP-001')->firstOrFail();
        $catJasa = MasterCategory::query()->where('name', 'Jasa Servis')->firstOrFail();

        // Pembelian multi-item sparepart + operasional
        $this->actingAs($kasir)->get(route('purchases.index'))->assertOk();
        $this->actingAs($kasir)->get(route('purchases.po'))->assertOk();
        $this->actingAs($kasir)->post(route('purchases.store'), [
            'invoice_type' => PurchaseInvoiceType::SPAREPART_INVENTORY->value,
            'supplier_id' => $sup->id,
            'payment_method' => PaymentMethod::CASH->value,
            'account_id' => $kas->id,
            'shipping_cost' => 10000,
            'items' => [
                ['item_id' => $mouse->id, 'quantity' => 2, 'unit_price' => 40000],
            ],
        ])->assertRedirect(route('purchases.index'));

        $this->actingAs($kasir)->post(route('purchases.store'), [
            'invoice_type' => PurchaseInvoiceType::OPERATIONAL_EXPENSE->value,
            'payment_method' => PaymentMethod::CASH->value,
            'account_id' => $kas->id,
            'shipping_cost' => 0,
            'items' => [
                ['item_id' => $timah->id, 'quantity' => 1, 'unit_price' => 25000],
            ],
        ])->assertRedirect(route('purchases.index'));

        // Penjualan multi-item + PDF A5 + Retur/RMA
        $this->actingAs($kasir)->get(route('sales.index'))->assertOk();
        $this->actingAs($kasir)->post(route('sales.store'), [
            'customer_id' => $cust->id,
            'service_fee' => 100000,
            'service_warranty_days' => 30,
            'discount_amount' => 0,
            'extra_items' => [
                [
                    'item_type' => 'SPAREPART',
                    'item_id' => $mouse->id,
                    'description' => $mouse->standardized_name,
                    'quantity' => 1,
                    'unit_price' => 85000,
                    'warranty_days' => 30,
                ],
            ],
            'payment_splits' => [
                ['payment_method' => 'CASH', 'account_id' => $kas->id, 'amount' => 185000],
            ],
        ])->assertRedirect(route('sales.index'));

        $inv = SalesInvoice::query()->firstOrFail();
        $this->actingAs($kasir)->get(route('sales.pdf', $inv->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        auth()->logout();
        $this->get(route('public.track', $inv->invoice_number))
            ->assertOk()
            ->assertSee($inv->invoice_number)
            ->assertSee('Faktur &amp; Status Garansi', false);
        $this->actingAs($kasir)->get(route('sales.returns'))->assertOk();

        // Kontak & Peran Ganda
        $this->actingAs($kasir)->get(route('contacts.index'))->assertOk();
        $this->actingAs($kasir)->post(route('contacts.customers.store'), [
            'full_name' => 'Budi Test',
            'phone' => '081234567890',
        ])->assertRedirect();
        $this->actingAs($kasir)->post(route('contacts.customers.from-supplier'), [
            'supplier_id' => $sup->id,
            'credit_limit' => 2000000,
        ])->assertRedirect();

        // Barang & Jasa (Teknisi tidak melihat kolom HPP)
        $this->actingAs($teknisi)->get(route('catalog.index'))
            ->assertOk()
            ->assertDontSee('HPP Rata-rata');
        $this->actingAs($owner)->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('HPP Rata-rata');
        $this->actingAs($owner)->post(route('catalog.brands.store'), ['name' => 'Fujitsu'])->assertRedirect();
        $this->actingAs($owner)->post(route('catalog.items.store'), [
            'category_id' => $catJasa->id,
            'series_spec' => 'Cleaning Laptop',
            'default_sell_price' => 75000,
        ])->assertRedirect();

        // Akun & Bank + Penggajian
        $this->actingAs($owner)->get(route('finance.accounts'))->assertOk();
        $this->actingAs($owner)->get(route('finance.payroll'))->assertOk();

        // Laporan + PDF
        $this->actingAs($owner)->get(route('reports.index'))->assertOk()->assertSee('SEIMBANG');
        $this->actingAs($owner)->get(route('reports.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Pengaturan & simpan profil
        $this->actingAs($owner)->get(route('settings.index'))->assertOk();
        $this->actingAs($owner)->post(route('settings.update'), [
            'section' => 'company',
            'name' => 'Synctech Solution Gresik',
            'address' => 'Jl Arif Rahman Hakim No122B, Gresik',
            'cp1' => '089528053990',
            'cp2' => '089699810815',
            'tagline' => 'Servis Cepat & Terpercaya',
        ])->assertRedirect();
        $this->assertSame('Synctech Solution Gresik', AppSetting::getValue('company_profile')['name']);

        // Uji Sistem Self-Test UI + Run + PDF
        $this->actingAs($owner)->get(route('settings.selftest'))->assertOk();
        $this->actingAs($owner)->post(route('settings.selftest.run'))->assertRedirect(route('settings.selftest'));
        $this->actingAs($owner)->get(route('settings.selftest'))->assertOk()->assertSee('16/16 PASS');
        $this->actingAs($owner)->get(route('settings.selftest.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_qr_endpoints_and_sync_api_secret_guard(): void
    {
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        $this->get(route('qr.svg', ['code' => 'DEV-PC-TEST']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');

        $this->actingAs($kasir)
            ->getJson(route('qr.lookup', ['q' => 'DEV-PC-FCT001']))
            ->assertOk()
            ->assertJsonFragment(['code' => 'DEV-PC-FCT001']);

        // Scan URL portal publik (/track/{kode}) juga langsung dikenali
        $this->actingAs($kasir)
            ->getJson(route('qr.lookup', ['q' => 'http://localhost/track/DEV-PC-FCT001']))
            ->assertOk()
            ->assertJsonFragment(['code' => 'DEV-PC-FCT001']);

        // Sync API tanpa secret -> 401
        $this->getJson('/api/sync/pending')->assertStatus(401);

        // Sync API dengan secret valid -> 200
        $secret = (string) config('synchtech.sync_shared_secret');
        $this->withHeader('X-Sync-Secret', $secret)
            ->getJson('/api/sync/pending')
            ->assertOk()
            ->assertJsonStructure(['records', 'record_ids']);
    }

    public function test_form_designer_and_extended_company_profile(): void
    {
        $manager = User::query()->where('username', 'manager')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        // Kasir tidak boleh membuka Desain Formulir
        $this->actingAs($kasir)->get(route('settings.form-designer'))->assertForbidden();

        // Manager bisa membuka Desain Formulir (Faktur & Tanda Terima)
        $this->actingAs($manager)->get(route('settings.form-designer', ['doc' => 'sales_invoice']))
            ->assertOk()
            ->assertSee('Desain Formulir (Drag &amp; Drop)', false);

        // Verifikasi default Sales Invoice mengikuti layout Accurate 5 (inv_pendik.pdf) + Unit hanya di tabel + tanpa garis kolom paksa
        $salesTpl = app(\App\Services\FormTemplateService::class)->getActiveTemplate('sales_invoice');
        $salesTitle = collect($salesTpl['header_elements'])->firstWhere('id', 'doc_title');
        $salesQr = collect($salesTpl['header_elements'])->firstWhere('id', 'doc_qr');
        $salesSig2 = collect($salesTpl['footer_elements'])->firstWhere('id', 'sig_2');
        $this->assertSame('Sales Invoice', $salesTitle['label']);
        $this->assertTrue((bool) $salesQr['visible']);
        $this->assertNotContains('ref_ticket', collect($salesTpl['header_elements'])->pluck('id')->all());
        $this->assertTrue((bool) $salesSig2['visible']);
        $this->assertSame('none', $salesTpl['table_style']['col_border_mode']);
        $this->assertSame(
            ['item', 'description', 'qty', 'price', 'subtotal'],
            collect($salesTpl['table_columns'])->where('visible', true)->pluck('key')->values()->all()
        );

        // Simpan template kustom via JSON termasuk table_style & garis kanan kolom tertentu
        $template = $salesTpl;
        $template['name'] = 'Faktur Custom Accurate Test';
        $template['header_elements'][0]['x'] = 10;
        $template['table_style']['outer_border'] = true;
        $template['table_style']['row_border'] = true;
        $template['table_style']['col_border_mode'] = 'custom';
        $template['table_style']['border_color'] = '#0f172a';
        foreach ($template['table_columns'] as &$tc) {
            if ($tc['key'] === 'item') {
                $tc['border_right'] = true;
            }
        }
        unset($tc);

        $this->actingAs($manager)->postJson(route('settings.form-designer.save'), $template)
            ->assertOk()
            ->assertJsonFragment(['ok' => true]);

        $reloadedSales = app(\App\Services\FormTemplateService::class)->getActiveTemplate('sales_invoice', $template['id']);
        $this->assertTrue((bool) $reloadedSales['table_style']['outer_border']);
        $this->assertTrue((bool) $reloadedSales['table_style']['row_border']);
        $this->assertSame('custom', $reloadedSales['table_style']['col_border_mode']);
        $this->assertSame('#0f172a', $reloadedSales['table_style']['border_color']);
        $itemCol = collect($reloadedSales['table_columns'])->firstWhere('key', 'item');
        $this->assertTrue((bool) $itemCol['border_right']);

        // Verifikasi default Tanda Terima Servis mengikuti layout Accurate Recv.Item + tanpa garis vertikal paksa
        $receiptTpl = app(\App\Services\FormTemplateService::class)->getActiveTemplate('service_receipt');
        $receiptTitle = collect($receiptTpl['header_elements'])->firstWhere('id', 'doc_title');
        $this->assertSame('Recv.Item', $receiptTitle['label']);
        $this->assertSame('none', $receiptTpl['table_style']['col_border_mode']);
        $this->assertSame(
            ['item', 'accessories', 'description', 'amount'],
            collect($receiptTpl['table_columns'])->where('visible', true)->pluck('key')->values()->all()
        );
        $receiptQtyCol = collect($receiptTpl['table_columns'])->firstWhere('key', 'qty');
        $this->assertNotNull($receiptQtyCol);
        $this->assertFalse((bool) $receiptQtyCol['visible']);
        $visibleSigs = collect($receiptTpl['footer_elements'])
            ->where('type', 'signature')
            ->where('visible', true)
            ->pluck('label')
            ->values()
            ->all();
        $this->assertSame(['Diserahkan', 'Diterima', 'Diambil/Selesai'], $visibleSigs);
        $termsEl = collect($receiptTpl['footer_elements'])->firstWhere('type', 'terms');
        $this->assertStringContainsString('3 bulan', $termsEl['label']);

        // Verifikasi semua varian kertas & template tersedia (A5 Klasik, A5 Modern, 1/3 A4, A6, Thermal 80mm)
        $formsSvc = app(\App\Services\FormTemplateService::class);
        $salesIds = collect($formsSvc->listTemplates('sales_invoice'))->pluck('id')->all();
        $receiptIds = collect($formsSvc->listTemplates('service_receipt'))->pluck('id')->all();
        foreach (['sales-a5-default', 'sales-a5-modern', 'sales-1_3_a4', 'sales-a6-landscape', 'sales-80mm'] as $sid) {
            $this->assertContains($sid, $salesIds);
        }
        foreach (['receipt-a5-default', 'receipt-a5-modern', 'receipt-1_3_a4', 'receipt-a6-landscape', 'receipt-80mm'] as $rid) {
            $this->assertContains($rid, $receiptIds);
        }

        $salesModern = $formsSvc->getActiveTemplate('sales_invoice', 'sales-a5-modern');
        $receiptDefault = $formsSvc->getActiveTemplate('service_receipt', 'receipt-a5-default');
        $receiptModern = $formsSvc->getActiveTemplate('service_receipt', 'receipt-a5-modern');
        $this->assertSame('modern', $salesModern['style_variant']);
        $this->assertSame('accent', $salesModern['table_style']['header_bg']);
        $this->assertNotContains('ref_ticket', collect($salesModern['header_elements'])->pluck('id')->all());
        $this->assertSame('modern', $receiptModern['style_variant']);
        $this->assertSame('accent', $receiptModern['table_style']['header_bg']);
        $this->assertNotContains('unit_info', collect($receiptDefault['header_elements'])->pluck('id')->all());
        $this->assertNotContains('unit_qr', collect($receiptDefault['header_elements'])->pluck('id')->all());
        $this->assertNotContains('unit_info', collect($receiptModern['header_elements'])->pluck('id')->all());
        $this->assertNotContains('unit_qr', collect($receiptModern['header_elements'])->pluck('id')->all());

        // Simpan edit layout pada template A6 via Desain Formulir
        $a6Tpl = $formsSvc->getActiveTemplate('sales_invoice', 'sales-a6-landscape');
        $a6Tpl['accent_color'] = '#0f766e';
        $this->actingAs($manager)->postJson(route('settings.form-designer.save'), $a6Tpl)
            ->assertOk()
            ->assertJsonFragment(['ok' => true]);
        $this->assertSame('#0f766e', $formsSvc->getActiveTemplate('sales_invoice', 'sales-a6-landscape')['accent_color']);

        // Preview PDF asli dari seluruh template (termasuk 1/3 A4, A6, dan Thermal 80mm)
        foreach ([$template['id'], 'sales-a5-modern', 'sales-1_3_a4', 'sales-a6-landscape', 'sales-80mm'] as $sid) {
            $this->actingAs($manager)->get(route('settings.form-designer.preview-pdf', ['doc' => 'sales_invoice', 'template_id' => $sid]))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }
        foreach (['receipt-a5-default', 'receipt-a5-modern', 'receipt-1_3_a4', 'receipt-a6-landscape', 'receipt-80mm'] as $rid) {
            $this->actingAs($manager)->get(route('settings.form-designer.preview-pdf', ['doc' => 'service_receipt', 'template_id' => $rid]))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }

        // Simpan profil perusahaan lengkap (NPWP, Bank, Kota, Email)
        $this->actingAs($manager)->post(route('settings.update'), [
            'section' => 'company',
            'name' => 'Synctech Solution Lengkap',
            'npwp' => '01.234.567.8-901.000',
            'address' => 'Jl Arif Rahman Hakim No122B',
            'city' => 'Gresik',
            'email' => 'info@synctech.test',
            'bank_name' => 'BCA',
            'bank_account_no' => '1234567890',
            'bank_account_holder' => 'Synctech Solution',
            'qris_label' => 'QRIS BCA',
        ])->assertRedirect();

        $savedCompany = AppSetting::getValue('company_profile');
        $this->assertSame('01.234.567.8-901.000', $savedCompany['npwp']);
        $this->assertSame('BCA', $savedCompany['bank_name']);
        $this->assertSame('1234567890', $savedCompany['bank_account_no']);
    }

    public function test_admin_can_create_direct_part_order_on_service_ticket_left_at_shop(): void
    {
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $cust = \App\Models\Customer::query()->firstOrFail();
        $brand = \App\Models\MasterBrand::query()->firstOrFail();
        $device = \App\Models\CustomerDevice::query()->where('customer_id', $cust->id)->first();
        if (! $device) {
            $device = \App\Models\CustomerDevice::query()->create([
                'device_code' => 'DEV-TEST-DIR01',
                'customer_id' => $cust->id,
                'brand_id' => $brand->id,
                'device_model' => 'Asus X441',
                'is_active' => true,
            ]);
        }

        // 1. Buat Tanda Terima baru: unit ditinggal + langsung order part LCD pecah
        $this->actingAs($kasir)->post(route('servis.store'), [
            'customer_id' => $cust->id,
            'device_id' => $device->id,
            'unit_left_at_shop' => '1',
            'direct_part_order' => '1',
            'indent_part_name' => 'LCD 14 Slim 30 Pin Asus X441',
            'indent_part_qty' => '1',
            'initial_complaint' => 'Jatuh',
            'physical_condition_notes' => 'LCD pecah',
            'duration_value' => '2',
            'duration_unit' => 'Hari',
            'estimated_service_fee' => '950000',
            'submit_action' => 'save',
        ])->assertRedirect();

        $ticket = \App\Models\ServiceTicket::query()
            ->where('initial_complaint', 'Jatuh')
            ->latest()
            ->firstOrFail();

        $this->assertTrue((bool) $ticket->unit_left_at_shop);
        $this->assertSame('MENUNGGU_PART', $ticket->status->value);

        $partReq = \App\Models\TicketPartRequest::query()
            ->where('ticket_id', $ticket->id)
            ->firstOrFail();
        $this->assertSame('LCD 14 Slim 30 Pin Asus X441', $partReq->standardized_part_name);
        $this->assertSame('CUSTOMER_CONFIRMED', $partReq->status->value);

        // 2. Halaman detail tanda terima, antrean PO, dan PDF tampil normal
        $this->actingAs($kasir)->get(route('servis.show', $ticket->id))
            ->assertOk()
            ->assertSee('LCD 14 Slim 30 Pin Asus X441');
        $this->actingAs($kasir)->get(route('purchases.po'))
            ->assertOk()
            ->assertSee('LCD 14 Slim 30 Pin Asus X441');
        $this->actingAs($kasir)->get(route('servis.pdf', $ticket->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // 3. Admin juga bisa menambah order part langsung dari detail tanda terima
        $this->actingAs($kasir)->post(route('servis.part-order', $ticket->id), [
            'part_name' => 'Engsel Set Asus X441',
            'quantity' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('ticket_part_requests', [
            'ticket_id' => $ticket->id,
            'standardized_part_name' => 'Engsel Set Asus X441',
            'status' => 'CUSTOMER_CONFIRMED',
        ]);
    }

    public function test_admin_acc_part_order_supplier_tempo_pkp_and_cost_bearer_accounting(): void
    {
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $tech = User::query()->where('username', 'teknisi1')->firstOrFail();
        $cust = \App\Models\Customer::query()->firstOrFail();
        $brand = \App\Models\MasterBrand::query()->firstOrFail();
        $cashAcct = \App\Models\ChartOfAccount::query()->where('code', '1-101')->firstOrFail();
        $tradeItem = \App\Models\Item::query()->where('entity_type', 'BARANG_DAGANG')->firstOrFail();

        // 1. Buat supplier dengan tempo default 14 hari
        $this->actingAs($kasir)->post(route('contacts.suppliers.store'), [
            'name' => 'PT Part Tempo Jaya',
            'phone' => '081299998888',
            'default_payment_method' => 'CREDIT_AP',
            'default_payment_terms_days' => 14,
        ])->assertRedirect();

        $supplier = \App\Models\Supplier::query()->where('name', 'PT Part Tempo Jaya')->firstOrFail();
        $this->assertSame('CREDIT_AP', $supplier->default_payment_method);
        $this->assertSame(14, $supplier->default_payment_terms_days);

        // 2. Buat tiket + order part langsung, lalu Admin (kasir) langsung ACC -> PO ORDERED + QR PART-...
        $ticketMgr = app(\App\Services\ServiceTicketManager::class);
        $ticket = $ticketMgr->createTicket([
            'customer_id' => $cust->id,
            'brand_id' => $brand->id,
            'device_model' => 'ThinkPad X280',
            'initial_complaint' => 'Mati total / klaim garansi',
            'unit_left_at_shop' => true,
            'direct_part_order' => true,
            'indent_part_name' => 'LCD 12.5 FHD X280',
            'indent_part_qty' => 1,
            'cost_bearer' => 'WARRANTY_SHOP',
        ], $kasir);

        $partReq = \App\Models\TicketPartRequest::query()->where('ticket_id', $ticket->id)->firstOrFail();
        $eta = now()->addDays(3)->toDateString();

        $this->actingAs($kasir)->post(route('purchases.part-requests.approve', $partReq->id), [
            'supplier_id' => $supplier->id,
            'estimated_unit_cost' => 500000,
            'estimated_sell_price' => 0,
            'cost_bearer' => 'WARRANTY_SHOP',
            'expected_arrival_date' => $eta,
            'tracking_ref' => 'JNE-123456789',
        ])->assertRedirect();

        $po = \App\Models\PurchaseOrder::query()->where('ticket_part_request_id', $partReq->id)->firstOrFail();
        $this->assertSame('ORDERED', $po->status->value);
        $this->assertSame('WARRANTY_SHOP', $po->cost_bearer->value);
        $this->assertSame('JNE-123456789', $po->tracking_ref);
        $this->assertSame($eta, $po->expected_arrival_date?->toDateString());
        $this->assertGreaterThan(0, \App\Models\SparepartUnitQR::query()->where('purchase_order_id', $po->id)->count());

        // 3. Pembelian PKP (PPN 11%) + Diskon + Ongkir + Tempo 14 Hari + DP Awal
        // Subtotal 1.000.000 - Diskon 50.000 = 950.000; PPN 11% = 104.500; Ongkir 20.000 => Total = 1.074.500
        $invDate = '2026-12-01';
        $this->actingAs($kasir)->post(route('purchases.store'), [
            'invoice_type' => 'SPAREPART_INVENTORY',
            'supplier_id' => $supplier->id,
            'invoice_date' => $invDate,
            'payment_method' => 'CREDIT_AP',
            'discount_amount' => 50000,
            'shipping_cost' => 20000,
            'is_pkp' => 1,
            'paid_now_amount' => 200000,
            'paid_now_method' => 'CASH',
            'paid_now_account_id' => $cashAcct->id,
            'items' => [
                ['item_id' => $tradeItem->id, 'quantity' => 5, 'unit_price' => 200000],
            ],
        ])->assertRedirect();

        $pInv = \App\Models\PurchaseInvoice::query()->where('supplier_id', $supplier->id)->latest()->firstOrFail();
        $this->assertTrue((bool) $pInv->is_pkp);
        $this->assertSame('104500.00', $pInv->tax_amount);
        $this->assertSame('1074500.00', $pInv->total_amount);
        $this->assertSame('200000.00', $pInv->paid_amount);
        $this->assertSame('874500.00', $pInv->payable_amount);
        $this->assertSame('PARTIAL', $pInv->payment_status);
        $this->assertSame('2026-12-15', $pInv->due_date?->toDateString());

        // Cek jurnal PKP + DP + AP seimbang dan debit 1-401 PPN Masukan = 104.500
        $ppnLine = \App\Models\JournalLine::query()
            ->where('journal_entry_id', $pInv->journal_entry_id)
            ->whereHas('account', fn ($q) => $q->where('code', '1-401'))
            ->firstOrFail();
        $this->assertSame('104500.00', $ppnLine->debit);

        // 4. Lunasi sisa hutang per faktur
        $this->actingAs($kasir)->post(route('purchases.invoice-ap-payment', $pInv->id), [
            'amount' => 874500,
            'payment_method' => 'CASH',
            'account_id' => $cashAcct->id,
            'notes' => 'Pelunasan tempo',
        ])->assertRedirect();

        $pInv->refresh();
        $this->assertSame('PAID', $pInv->payment_status);
        $this->assertSame('0.00', $pInv->payable_amount);
        $this->assertSame('1074500.00', $pInv->paid_amount);

        // 5. Uji 3 pembebanan non-pelanggan (Garansi RMA 5-102, Toko 6-106, Potong Teknisi 1-202)
        $ticket2 = $ticketMgr->createTicket([
            'customer_id' => $cust->id,
            'brand_id' => $brand->id,
            'device_model' => 'Latitude 5420',
            'initial_complaint' => 'Uji pembebanan 3 akun',
            'unit_left_at_shop' => true,
        ], $kasir);
        $ticketMgr->claimTicket($ticket2->id, $tech);

        $uWarranty = $ticketMgr->reservePartToTicket($ticket2->id, [
            'item_id' => $tradeItem->id, 'quantity' => 1, 'cost_bearer' => 'WARRANTY_SHOP',
        ], $tech);
        $uShop = $ticketMgr->reservePartToTicket($ticket2->id, [
            'item_id' => $tradeItem->id, 'quantity' => 1, 'cost_bearer' => 'SHOP_INTERNAL',
        ], $tech);
        $uTech = $ticketMgr->reservePartToTicket($ticket2->id, [
            'item_id' => $tradeItem->id, 'quantity' => 1, 'cost_bearer' => 'TECHNICIAN_DEDUCTION',
        ], $tech);

        $this->assertSame('0.00', $uWarranty->unit_sell_price);
        $this->assertSame('0.00', $uShop->unit_sell_price);
        $this->assertSame('0.00', $uTech->unit_sell_price);

        $ticket2->update(['status' => \App\Enums\TicketStatus::SELESAI]);

        $salesInv = app(\App\Services\TransactionService::class)->checkoutSalesInvoice([
            'ticket_id' => $ticket2->id,
            'service_fee' => 100000,
            'service_description' => 'Jasa pasang',
            'payment_splits' => [
                ['payment_method' => 'CASH', 'account_id' => $cashAcct->id, 'amount' => 100000],
            ],
        ], $kasir);

        $journalCodes = \App\Models\JournalLine::query()
            ->with('account')
            ->where('journal_entry_id', $salesInv->journal_entry_id)
            ->where('debit', '>', 0)
            ->get()
            ->pluck('account.code')
            ->all();

        $this->assertContains('5-102', $journalCodes);
        $this->assertContains('6-106', $journalCodes);
        $this->assertContains('1-202', $journalCodes);
    }
}
