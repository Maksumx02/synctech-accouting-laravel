<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\FormTemplateService;
use App\Services\QRCodeService;
use App\Services\RbacPolicy;
use App\Services\SystemSelfTestRunner;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request, FormTemplateService $forms): View
    {
        abort_unless(RbacPolicy::canAccessSettings($request->user()->role), 403, 'Halaman pengaturan tidak tersedia untuk role Teknisi.');
        $canManageCompany = RbacPolicy::canManageCompanySettings($request->user()->role);

        $company = $forms->getCompanyProfile();
        $invoiceDesign = AppSetting::getValue('invoice_design', [
            'paper_size' => 'A5',
            'show_warranty_qr' => true,
            'show_payment_qris' => true,
            'footer_terms' => 'Barang yang sudah dibeli tidak dapat dikembalikan kecuali klaim garansi sesuai masa berlaku.',
        ]);
        $uiPreferences = AppSetting::getValue('ui_preferences', [
            'sidebar_compact' => false,
            'compact_table' => false,
            'font_size' => 'normal',
            'accent' => 'blue',
        ]);

        return view('settings.index', compact('company', 'invoiceDesign', 'uiPreferences', 'canManageCompany'));
    }

    public function update(Request $request, FormTemplateService $forms): RedirectResponse
    {
        abort_unless(RbacPolicy::canAccessSettings($request->user()->role), 403, 'Halaman pengaturan tidak tersedia untuk role Teknisi.');

        $section = (string) $request->input('section');

        if ($section === 'company') {
            abort_unless(RbacPolicy::canManageCompanySettings($request->user()->role), 403, 'Profil perusahaan khusus Manager ke atas.');
            $existing = $forms->getCompanyProfile();

            $data = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'tagline' => ['nullable', 'string', 'max:160'],
                'npwp' => ['nullable', 'string', 'max:60'],
                'address' => ['required', 'string', 'max:255'],
                'city' => ['nullable', 'string', 'max:80'],
                'cp1' => ['nullable', 'string', 'max:40'],
                'cp2' => ['nullable', 'string', 'max:40'],
                'email' => ['nullable', 'email', 'max:120'],
                'website' => ['nullable', 'string', 'max:160'],
                'bank_name' => ['nullable', 'string', 'max:80'],
                'bank_account_no' => ['nullable', 'string', 'max:60'],
                'bank_account_holder' => ['nullable', 'string', 'max:120'],
                'qris_label' => ['nullable', 'string', 'max:80'],
                'logo_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'qris_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            ]);

            unset($data['logo_file'], $data['qris_file']);
            $data['logo_path'] = $existing['logo_path'] ?? null;
            $data['qris_image_path'] = $existing['qris_image_path'] ?? null;

            $uploadDir = public_path('uploads/branding');
            if (! is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }

            if ($request->boolean('remove_logo')) {
                $data['logo_path'] = null;
            } elseif ($request->hasFile('logo_file')) {
                $file = $request->file('logo_file');
                $filename = 'logo_'.time().'.'.$file->getClientOriginalExtension();
                $file->move($uploadDir, $filename);
                $data['logo_path'] = 'uploads/branding/'.$filename;
            }

            if ($request->boolean('remove_qris')) {
                $data['qris_image_path'] = null;
            } elseif ($request->hasFile('qris_file')) {
                $file = $request->file('qris_file');
                $filename = 'qris_'.time().'.'.$file->getClientOriginalExtension();
                $file->move($uploadDir, $filename);
                $data['qris_image_path'] = 'uploads/branding/'.$filename;
            }

            AppSetting::setValue('company_profile', $data, $request->user()->id);

            return back()->with('status', 'Profil perusahaan, logo & QRIS berhasil diperbarui.');
        }

        if ($section === 'invoice_design') {
            abort_unless(RbacPolicy::canManageCompanySettings($request->user()->role), 403, 'Desain faktur khusus Manager ke atas.');
            $data = $request->validate([
                'paper_size' => ['required', 'in:A5,A4,80mm'],
                'footer_terms' => ['nullable', 'string', 'max:500'],
            ]);
            $data['show_warranty_qr'] = $request->boolean('show_warranty_qr');
            $data['show_payment_qris'] = $request->boolean('show_payment_qris');
            AppSetting::setValue('invoice_design', $data, $request->user()->id);

            return back()->with('status', 'Desain faktur berhasil diperbarui.');
        }

        if ($section === 'ui') {
            $data = $request->validate([
                'accent' => ['required', 'in:blue,emerald,indigo,slate'],
                'font_size' => ['nullable', 'in:normal,large'],
            ]);
            $data['font_size'] = $data['font_size'] ?? 'normal';
            $data['sidebar_compact'] = $request->boolean('sidebar_compact');
            $data['compact_table'] = $request->boolean('compact_table');
            AppSetting::setValue('ui_preferences', $data, $request->user()->id);

            return back()->with('status', 'Preferensi tampilan berhasil diperbarui.');
        }

        return back()->with('error', 'Bagian pengaturan tidak dikenali.');
    }

    public function formDesigner(Request $request, FormTemplateService $forms): View
    {
        abort_unless(RbacPolicy::canManageCompanySettings($request->user()->role), 403, 'Desain formulir khusus Manager ke atas.');

        $docType = in_array($request->query('doc'), ['sales_invoice', 'service_receipt'], true)
            ? (string) $request->query('doc')
            : 'sales_invoice';

        $templates = $forms->listTemplates($docType);
        $activeTemplate = $forms->getActiveTemplate($docType, $request->query('template_id'));
        $company = $forms->getCompanyProfile();

        return view('settings.form-designer', compact('docType', 'templates', 'activeTemplate', 'company'));
    }

    public function saveFormTemplate(Request $request, FormTemplateService $forms): JsonResponse|RedirectResponse
    {
        abort_unless(RbacPolicy::canManageCompanySettings($request->user()->role), 403, 'Desain formulir khusus Manager ke atas.');

        $data = $request->validate([
            'id' => ['nullable', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:120'],
            'doc_type' => ['required', 'in:sales_invoice,service_receipt'],
            'style_variant' => ['nullable', 'in:accurate,modern,thermal'],
            'is_default' => ['nullable', 'boolean'],
            'paper_size' => ['required', 'in:A5,A4,A6,1_3_A4,80mm'],
            'orientation' => ['required', 'in:landscape,portrait'],
            'margin_mm' => ['required', 'numeric', 'min:2', 'max:25'],
            'header_height_mm' => ['required', 'numeric', 'min:15', 'max:100'],
            'footer_height_mm' => ['required', 'numeric', 'min:15', 'max:100'],
            'base_font_px' => ['required', 'numeric', 'min:6', 'max:14'],
            'accent_color' => ['nullable', 'string', 'max:20'],
            'show_grid' => ['nullable', 'boolean'],
            'header_elements' => ['required', 'array'],
            'table_columns' => ['required', 'array'],
            'table_style' => ['nullable', 'array'],
            'footer_elements' => ['required', 'array'],
        ]);

        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        $data['show_grid'] = (bool) ($data['show_grid'] ?? true);
        $data['accent_color'] = $data['accent_color'] ?: '#1e40af';

        $saved = $forms->saveTemplate($data, $request->user()->id);
        $templates = $forms->listTemplates($saved['doc_type']);

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Template '{$saved['name']}' berhasil disimpan.",
                'template' => $saved,
                'templates' => $templates,
            ]);
        }

        return redirect()->route('settings.form-designer', ['doc' => $saved['doc_type'], 'template_id' => $saved['id']])
            ->with('status', "Template '{$saved['name']}' berhasil disimpan.");
    }

    public function deleteFormTemplate(Request $request, string $templateId, FormTemplateService $forms): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageCompanySettings($request->user()->role), 403);
        $docType = in_array($request->input('doc_type'), ['sales_invoice', 'service_receipt'], true)
            ? (string) $request->input('doc_type')
            : 'sales_invoice';

        $deleted = $forms->deleteTemplate($templateId, $request->user()->id);

        return redirect()->route('settings.form-designer', ['doc' => $docType])
            ->with($deleted ? 'status' : 'error', $deleted ? 'Template berhasil dihapus.' : 'Tidak bisa menghapus template terakhir.');
    }

    public function resetFormTemplate(Request $request, FormTemplateService $forms): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageCompanySettings($request->user()->role), 403);
        $docType = in_array($request->input('doc_type'), ['sales_invoice', 'service_receipt'], true)
            ? (string) $request->input('doc_type')
            : 'sales_invoice';

        $forms->resetDocTypeDefaults($docType, $request->user()->id);

        return redirect()->route('settings.form-designer', ['doc' => $docType])
            ->with('status', 'Template dikembalikan ke desain default Accurate.');
    }

    public function previewFormPdf(Request $request, FormTemplateService $forms, QRCodeService $qr): Response
    {
        abort_unless(RbacPolicy::canManageCompanySettings($request->user()->role), 403);

        $docType = in_array($request->query('doc'), ['sales_invoice', 'service_receipt'], true)
            ? (string) $request->query('doc')
            : 'sales_invoice';

        $template = $forms->getActiveTemplate($docType, $request->query('template_id'));
        $company = $forms->getCompanyProfile();
        $logoBase64 = $forms->imageToBase64($company['logo_path'] ?? null);
        $qrisBase64 = $forms->imageToBase64($company['qris_image_path'] ?? null);
        [$paper, $orientation] = $forms->domPdfPaper($template);

        if ($docType === 'service_receipt') {
            $sampleTicket = (object) [
                'ticket_number' => '000145',
                'created_at' => now(),
                'receipt_qr_code' => 'RCP-CONTOH-001',
                'unit_qr_code' => 'DEV-PC-001',
                'serial_number' => 'PF2ABC123',
                'device_model' => 'L645',
                'accessories_included' => 'Charger / Adaptor, Tas / Sleeve',
                'initial_complaint' => 'Maintenance, Ganti SSD, install',
                'physical_condition_notes' => 'Bodi mulus, baut lengkap',
                'estimated_duration' => '3 Hari',
                'estimated_service_fee' => 150000,
                'estimated_part_cost' => 250000,
                'unit_left_at_shop' => true,
                'indent_part_name' => null,
                'asset_label' => null,
                'downPaymentNotes' => collect(),
                'customer' => (object) ['full_name' => 'Rayyan', 'customer_code' => 'CUST-0001', 'address' => 'Pangsud 150A, Gresik', 'phone' => '081336671977'],
                'brand' => (object) ['name' => 'Toshiba'],
                'deviceType' => (object) ['name' => 'Laptop'],
                'device' => (object) ['device_code' => 'DEV-PC-001'],
                'receivedBy' => (object) ['full_name' => $request->user()->full_name],
            ];
            $trackingQr = $qr->generatePngBase64(url('/track/contoh'), 5, 1);
            $receiptQr = $qr->generatePngBase64('RCP-CONTOH-001', 4, 1);
            $customerQr = $qr->generatePngBase64('CUST-0001', 4, 1);
            $unitQr = $qr->generatePngBase64('DEV-PC-001', 4, 1);

            $pdf = Pdf::loadView('pdf.tanda-terima', [
                'ticket' => $sampleTicket,
                'company' => $company,
                'template' => $template,
                'logoBase64' => $logoBase64,
                'qrisBase64' => $qrisBase64,
                'trackingQr' => $trackingQr,
                'receiptQr' => $receiptQr,
                'customerQr' => $customerQr,
                'unitQr' => $unitQr,
            ])->setPaper($paper, $orientation);

            return $pdf->stream('Preview-Tanda-Terima.pdf');
        }

        $sampleInvoice = (object) [
            'invoice_number' => '1314',
            'created_at' => now(),
            'status' => (object) ['value' => 'PAID'],
            'warranty_qr_code' => 'WAR-CONTOH-001',
            'grand_total' => 3040000,
            'discount_amount' => 0,
            'dp_deducted_amount' => 0,
            'paid_amount' => 3040000,
            'receivable_amount' => 0,
            'customer' => (object) ['full_name' => 'User', 'customer_code' => 'CUST-0058', 'address' => 'Jl. Pangsud 150A, Gresik', 'phone' => '081234567890'],
            'creator' => (object) ['full_name' => $request->user()->full_name],
            'ticket' => (object) [
                'ticket_number' => 'PC-SRV-001',
                'device_model' => 'ThinkPad T14',
                'unit_qr_code' => 'DEV-PC-001',
                'serial_number' => 'PF2ABC123',
                'accessories_included' => 'Charger / Adaptor, Tas / Sleeve',
                'is_qc_interrupted' => false,
                'qc_interruption_reason' => null,
                'brand' => (object) ['name' => 'Lenovo'],
                'device' => (object) ['device_code' => 'DEV-PC-001'],
                'deviceType' => (object) ['name' => 'Laptop'],
            ],
            'items' => collect([
                (object) ['id' => '1', 'item_type' => (object) ['value' => 'SERVICE_FEE'], 'description' => 'Perbaikan printer canon G2010', 'quantity' => 2, 'unit_price' => 1320000, 'warranty_days' => 30, 'line_total' => 2640000, 'item' => (object) ['name' => 'Perbaikan printer canon G2010', 'sku' => null]],
                (object) ['id' => '2', 'item_type' => (object) ['value' => 'SPAREPART'], 'description' => 'Keyboard Lenovo ThinkPad T14', 'quantity' => 1, 'unit_price' => 400000, 'warranty_days' => 90, 'line_total' => 400000, 'item' => (object) ['name' => 'Keyboard Lenovo ThinkPad T14', 'sku' => 'KBD-001']],
            ]),
        ];
        $invoiceQr = $qr->generatePngBase64('PC-INV-CONTOH-001', 4, 1);
        $customerQr = $qr->generatePngBase64('CUST-CORP-001', 4, 1);
        $unitQr = $qr->generatePngBase64('DEV-PC-001', 3, 1);
        $warrantyQr = $qr->generatePngBase64('WAR-CONTOH-001', 5, 1);
        $itemQrs = [
            '2' => $qr->generatePngBase64('KBD-001', 3, 1),
        ];
        $terbilang = $forms->terbilang($sampleInvoice->grand_total);

        $pdf = Pdf::loadView('pdf.sales-invoice', [
            'invoice' => $sampleInvoice,
            'company' => $company,
            'template' => $template,
            'logoBase64' => $logoBase64,
            'qrisBase64' => $qrisBase64,
            'invoiceQr' => $invoiceQr,
            'customerQr' => $customerQr,
            'unitQr' => $unitQr,
            'warrantyQr' => $warrantyQr,
            'itemQrs' => $itemQrs,
            'terbilang' => $terbilang,
        ])->setPaper($paper, $orientation);

        return $pdf->stream('Preview-Faktur-Penjualan.pdf');
    }

    public function selfTest(Request $request): View
    {
        $report = $request->session()->get('last_selftest_report');

        return view('settings.selftest', compact('report'));
    }

    public function runSelfTest(Request $request, SystemSelfTestRunner $runner): RedirectResponse
    {
        $report = $runner->runAll();
        $request->session()->put('last_selftest_report', $report);

        $msg = "Uji sistem selesai: {$report['passed']}/{$report['total_tests']} skenario PASS ({$report['total_duration_ms']} ms).";

        return redirect()->route('settings.selftest')->with($report['all_passed'] ? 'status' : 'error', $msg);
    }

    public function selfTestPdf(Request $request, SystemSelfTestRunner $runner): Response
    {
        $report = $request->session()->get('last_selftest_report') ?: $runner->runAll();
        $company = AppSetting::getValue('company_profile', ['name' => 'Synctech Solution']);

        $pdf = Pdf::loadView('pdf.selftest-report', compact('report', 'company'))
            ->setPaper('a4', 'landscape');

        return $pdf->stream('Laporan-Uji-Sistem-SynchTech.pdf');
    }
}
