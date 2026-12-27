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

        // Simpan template kustom via JSON
        $template = app(\App\Services\FormTemplateService::class)->getActiveTemplate('sales_invoice');
        $template['name'] = 'Faktur Custom Accurate Test';
        $template['header_elements'][0]['x'] = 10;
        $this->actingAs($manager)->postJson(route('settings.form-designer.save'), $template)
            ->assertOk()
            ->assertJsonFragment(['ok' => true]);

        // Preview PDF asli dari template
        $this->actingAs($manager)->get(route('settings.form-designer.preview-pdf', ['doc' => 'sales_invoice', 'template_id' => $template['id']]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($manager)->get(route('settings.form-designer.preview-pdf', ['doc' => 'service_receipt']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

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
}
