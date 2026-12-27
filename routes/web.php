<?php

use App\Http\Controllers\AIController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\PublicTrackingController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\QrLookupController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\ServiceTicketController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TechnicianController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

// Portal Publik Pelacakan QR (tanpa login)
Route::get('/track/{token}', [PublicTrackingController::class, 'show'])->name('public.track');

// QR SVG generator on-the-fly (juga dipakai di halaman login / stiker / form)
Route::get('/qr/svg', [QrLookupController::class, 'svg'])->name('qr.svg');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'loginPassword'])->name('login.password');
    Route::post('/login/qr-lookup', [AuthController::class, 'lookupQrCard'])->name('login.qr-lookup');
    Route::post('/login/qr-pin', [AuthController::class, 'loginQrPin'])->name('login.qr-pin');
});

Route::middleware('auth')->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/audit/switch-role', [AuthController::class, 'auditSwitchRole'])->name('audit.switch-role');
    Route::get('/qr/lookup', [QrLookupController::class, 'lookup'])->name('qr.lookup');

    // Servis / Tanda Terima (Kasir ke atas — Teknisi tidak boleh akses administrasi)
    Route::prefix('servis')->name('servis.')->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->group(function () {
        Route::get('/', [ServiceTicketController::class, 'index'])->name('index');
        Route::post('/', [ServiceTicketController::class, 'store'])->name('store');
        Route::get('/history', [ServiceTicketController::class, 'history'])->name('history');
        Route::get('/{ticket}', [ServiceTicketController::class, 'show'])->name('show');
        Route::post('/{ticket}/unit-arrived', [ServiceTicketController::class, 'markUnitArrived'])->name('unit-arrived');
        Route::post('/{ticket}/order-part', [ServiceTicketController::class, 'storePartOrder'])->name('part-order');
        Route::post('/{ticket}/dp', [ServiceTicketController::class, 'storeDp'])->name('dp.store');
        Route::post('/{ticket}/cancel', [ServiceTicketController::class, 'cancel'])->name('cancel');
        Route::post('/{ticket}/dp/{dp}/settle', [ServiceTicketController::class, 'settleDp'])->name('dp.settle');
        Route::get('/{ticket}/pdf', [ServiceTicketController::class, 'pdf'])->name('pdf');
        Route::get('/{ticket}/sticker', [ServiceTicketController::class, 'sticker'])->name('sticker');
    });

    // Workspace & Dashboard Teknisi (Teknisi & SPV ke atas — bukan Kasir)
    Route::prefix('teknisi')->name('technician.')->middleware('role:TEKNISI,SPV,MANAGER,OWNER')->group(function () {
        Route::get('/', [TechnicianController::class, 'index'])->name('index');
        Route::post('/{ticket}/claim', [TechnicianController::class, 'claim'])->name('claim');
        Route::post('/{ticket}/diagnosis', [TechnicianController::class, 'diagnosis'])->name('diagnosis');
        Route::post('/{ticket}/request-part', [TechnicianController::class, 'requestPart'])->name('request-part');
        Route::post('/{ticket}/reserve-part', [TechnicianController::class, 'reservePart'])->name('reserve-part');
        Route::post('/usage/{usage}/unreserve', [TechnicianController::class, 'unreserve'])->name('unreserve');
        Route::post('/{ticket}/running-test', [TechnicianController::class, 'runningTest'])->name('running-test');
        Route::post('/{ticket}/finish', [TechnicianController::class, 'finish'])->name('finish');
    });

    // Pengingat Proaktif
    Route::get('/pengingat', [ReminderController::class, 'index'])->name('reminders.index');

    // Penjualan (Kasir+)
    Route::prefix('penjualan')->name('sales.')->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->group(function () {
        Route::get('/', [SalesController::class, 'index'])->name('index');
        Route::post('/', [SalesController::class, 'store'])->name('store');
        Route::get('/retur-garansi', [SalesController::class, 'returnsAndWarranty'])->name('returns');
        Route::post('/rma', [SalesController::class, 'storeRma'])->name('rma.store');
        Route::post('/{invoice}/void', [SalesController::class, 'void'])->name('void');
        Route::post('/{invoice}/return', [SalesController::class, 'storeReturn'])->name('return');
        Route::post('/{invoice}/ar-payment', [SalesController::class, 'arPayment'])->name('ar-payment');
        Route::get('/{invoice}/pdf', [SalesController::class, 'pdf'])->name('pdf');
    });

    // Pembelian & PO (Kasir+)
    Route::prefix('pembelian')->name('purchases.')->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->group(function () {
        Route::get('/', [PurchaseController::class, 'index'])->name('index');
        Route::post('/', [PurchaseController::class, 'store'])->name('store');
        Route::get('/po', [PurchaseController::class, 'purchaseOrders'])->name('po');
        Route::get('/retur', [PurchaseController::class, 'returns'])->name('returns');
        Route::post('/ap-payment', [PurchaseController::class, 'apPayment'])->name('ap-payment');
        Route::post('/{invoice}/ap-payment', [PurchaseController::class, 'payInvoice'])->name('invoice-ap-payment');
        Route::post('/{invoice}/return', [PurchaseController::class, 'storeReturn'])->name('return');
        Route::post('/{invoice}/void', [PurchaseController::class, 'void'])->name('void');
        Route::post('/part-requests/{partRequest}/confirm', [PurchaseController::class, 'confirmPartRequest'])->name('part-requests.confirm');
        Route::post('/part-requests/{partRequest}/approve', [PurchaseController::class, 'approvePartRequest'])->name('part-requests.approve');
        Route::post('/part-requests/{partRequest}/reject', [PurchaseController::class, 'rejectPartRequest'])->name('part-requests.reject');
    });

    // Pelanggan & Pemasok (Peran Ganda)
    Route::prefix('kontak')->name('contacts.')->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->group(function () {
        Route::get('/', [ContactController::class, 'index'])->name('index');
        Route::post('/customers', [ContactController::class, 'storeCustomer'])->name('customers.store');
        Route::post('/customers/from-supplier', [ContactController::class, 'storeCustomerFromSupplier'])->name('customers.from-supplier');
        Route::post('/suppliers', [ContactController::class, 'storeSupplier'])->name('suppliers.store');
        Route::post('/suppliers/from-customer', [ContactController::class, 'storeSupplierFromCustomer'])->name('suppliers.from-customer');
        Route::post('/devices', [ContactController::class, 'storeDevice'])->name('devices.store');
    });

    // Barang & Jasa (+ Master Taksonomi & Stok Opname — ubah data khusus Kasir/SPV+, Teknisi hanya baca stok)
    Route::prefix('barang-jasa')->name('catalog.')->group(function () {
        Route::get('/', [CatalogController::class, 'index'])->name('index');
        Route::post('/items', [CatalogController::class, 'storeItem'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('items.store');
        Route::post('/brands', [CatalogController::class, 'storeBrand'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('brands.store');
        Route::post('/device-types', [CatalogController::class, 'storeDeviceType'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('device-types.store');
        Route::post('/categories', [CatalogController::class, 'storeCategory'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('categories.store');
        Route::post('/opnames', [CatalogController::class, 'storeOpname'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('opnames.store');
        Route::post('/opnames/{opname}/approve', [CatalogController::class, 'approveOpname'])->middleware('role:MANAGER,OWNER')->name('opnames.approve');
    });

    // Kas & Bank + Penggajian
    Route::redirect('/akun-bank', '/kas-bank');
    Route::get('/kas-bank', [FinanceController::class, 'accounts'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('finance.accounts');
    Route::post('/kas-bank/transfer', [FinanceController::class, 'transfer'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('finance.transfer');
    Route::get('/penggajian', [FinanceController::class, 'payroll'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('finance.payroll');
    Route::post('/penggajian', [FinanceController::class, 'storePayroll'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('finance.payroll.store');

    // Laporan
    Route::get('/laporan', [ReportController::class, 'index'])->middleware('role:ADMIN_KASIR,SPV,MANAGER,OWNER')->name('reports.index');
    Route::post('/laporan/jurnal-manual', [ReportController::class, 'storeManualJournal'])->middleware('role:MANAGER,OWNER')->name('reports.manual-journal');
    Route::post('/laporan/daily-closing', [ReportController::class, 'dailyClosing'])->middleware('role:MANAGER,OWNER')->name('reports.daily-closing');
    Route::post('/laporan/accounting-periods/close', [ReportController::class, 'closePeriod'])->middleware('role:MANAGER,OWNER')->name('reports.periods.close');
    Route::post('/laporan/accounting-periods/{period}/reopen', [ReportController::class, 'reopenPeriod'])->middleware('role:MANAGER,OWNER')->name('reports.periods.reopen');
    Route::get('/laporan/pdf', [ReportController::class, 'pdf'])->middleware('role:OWNER')->name('reports.pdf');

    // Pengaturan & Uji Sistem
    Route::prefix('pengaturan')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::post('/', [SettingsController::class, 'update'])->name('update');
        Route::get('/desain-formulir', [SettingsController::class, 'formDesigner'])->middleware('role:MANAGER,OWNER')->name('form-designer');
        Route::post('/desain-formulir/save', [SettingsController::class, 'saveFormTemplate'])->middleware('role:MANAGER,OWNER')->name('form-designer.save');
        Route::post('/desain-formulir/reset', [SettingsController::class, 'resetFormTemplate'])->middleware('role:MANAGER,OWNER')->name('form-designer.reset');
        Route::delete('/desain-formulir/{templateId}', [SettingsController::class, 'deleteFormTemplate'])->middleware('role:MANAGER,OWNER')->name('form-designer.delete');
        Route::get('/desain-formulir/preview-pdf', [SettingsController::class, 'previewFormPdf'])->middleware('role:MANAGER,OWNER')->name('form-designer.preview-pdf');
        Route::get('/uji-sistem', [SettingsController::class, 'selfTest'])->middleware('role:MANAGER,OWNER')->name('selftest');
        Route::post('/uji-sistem/run', [SettingsController::class, 'runSelfTest'])->middleware('role:MANAGER,OWNER')->name('selftest.run');
        Route::get('/uji-sistem/pdf', [SettingsController::class, 'selfTestPdf'])->middleware('role:MANAGER,OWNER')->name('selftest.pdf');

        // Manajemen Akun Pengguna (khusus Manager ke atas; Developer otomatis lolos)
        Route::get('/pengguna', [UserManagementController::class, 'index'])->middleware('role:MANAGER,OWNER')->name('users');
        Route::post('/pengguna', [UserManagementController::class, 'store'])->middleware('role:MANAGER,OWNER')->name('users.store');
        Route::post('/pengguna/{user}/toggle', [UserManagementController::class, 'toggleActive'])->middleware('role:MANAGER,OWNER')->name('users.toggle');
        Route::post('/pengguna/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->middleware('role:MANAGER,OWNER')->name('users.reset-password');

        // CoA khusus Owner
        Route::get('/coa', [FinanceController::class, 'coa'])->middleware('role:OWNER')->name('coa');
        Route::post('/coa', [FinanceController::class, 'storeCoa'])->middleware('role:OWNER')->name('coa.store');
        Route::post('/coa/{account}/opening', [FinanceController::class, 'updateOpening'])->middleware('role:OWNER')->name('coa.opening');
    });

    // Dual-AI Endpoints
    Route::prefix('ai')->name('ai.')->group(function () {
        Route::post('/owner-finance', [AIController::class, 'ownerFinance'])->middleware('role:OWNER')->name('owner-finance');
        Route::post('/diagnosis-assist', [AIController::class, 'diagnosisAssist'])->name('diagnosis-assist');
        Route::post('/translate-customer', [AIController::class, 'translateCustomer'])->name('translate-customer');
    });
});
