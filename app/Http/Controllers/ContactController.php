<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Supplier;
use App\Services\DocumentCodeGenerator;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function index(Request $request, DocumentCodeGenerator $codes): View
    {
        $tab = (string) $request->query('tab', 'customers');
        $q = trim((string) $request->query('q', ''));
        $like = "%{$q}%";

        $customers = Customer::query()
            ->with('linkedSupplier')
            ->when($q !== '', fn ($query) => $query
                ->where('customer_code', 'like', $like)
                ->orWhere('full_name', 'like', $like)
                ->orWhere('phone', 'like', $like))
            ->orderBy('full_name')
            ->get();

        $suppliers = Supplier::query()
            ->with('linkedCustomers')
            ->when($q !== '', fn ($query) => $query
                ->where('supplier_code', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhere('phone', 'like', $like))
            ->orderBy('name')
            ->get();

        $devices = CustomerDevice::query()
            ->with(['customer', 'brand', 'deviceType', 'tickets' => fn ($t) => $t->latest()])
            ->when($q !== '', fn ($query) => $query
                ->where('device_code', 'like', $like)
                ->orWhere('device_model', 'like', $like)
                ->orWhere('serial_number', 'like', $like)
                ->orWhere('asset_label', 'like', $like))
            ->orderBy('device_code')
            ->get();

        $previewCustomerCode = $codes->customerCode();
        $previewSupplierCode = $codes->supplierCode();

        return view('contacts.index', compact(
            'tab', 'q', 'customers', 'suppliers', 'devices', 'previewCustomerCode', 'previewSupplierCode'
        ));
    }

    public function storeCustomer(Request $request, InventoryService $inv): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'customer_code' => ['nullable', 'string', 'max:32'],
            'full_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32'],
            'address' => ['nullable', 'string'],
            'is_corporate' => ['nullable', 'boolean'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'default_payment_method' => ['nullable', 'in:CASH,BANK_TRANSFER,QRIS,RECEIVABLE_AR'],
            'default_payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'qris_payload' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);
        $data['is_corporate'] = $request->boolean('is_corporate');

        $cust = $inv->createCustomer($data, $request->user());

        if ($request->wantsJson()) {
            return response()->json([
                'id' => $cust->id,
                'customer_code' => $cust->customer_code,
                'full_name' => $cust->full_name,
                'phone' => $cust->phone,
                'is_corporate' => (bool) $cust->is_corporate,
                'default_payment_method' => $cust->default_payment_method,
                'default_payment_terms_days' => (int) ($cust->default_payment_terms_days ?? 0),
            ], 201);
        }

        return redirect()->route('contacts.index', ['tab' => 'customers'])
            ->with('status', "Pelanggan {$cust->customer_code} ({$cust->full_name}) berhasil ditambahkan.");
    }

    public function storeCustomerFromSupplier(Request $request, InventoryService $inv): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $cust = $inv->createCustomerFromSupplier($data['supplier_id'], [
            'credit_limit' => $data['credit_limit'] ?? 0,
        ], $request->user());

        return redirect()->route('contacts.index', ['tab' => 'customers'])
            ->with('status', "Pemasok berhasil didaftarkan sebagai Pelanggan ({$cust->customer_code}).");
    }

    public function storeSupplier(Request $request, InventoryService $inv): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'supplier_code' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string'],
            'bank_account' => ['nullable', 'string', 'max:120'],
            'default_payment_method' => ['nullable', 'in:CASH,BANK_TRANSFER,QRIS,CREDIT_AP'],
            'default_payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'qris_payload' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $sup = $inv->createSupplier($data, $request->user());

        if ($request->wantsJson()) {
            return response()->json([
                'id' => $sup->id,
                'supplier_code' => $sup->supplier_code,
                'name' => $sup->name,
                'phone' => $sup->phone,
                'default_payment_method' => $sup->default_payment_method ?? 'CREDIT_AP',
                'default_payment_terms_days' => (int) ($sup->default_payment_terms_days ?? 14),
            ], 201);
        }

        return redirect()->route('contacts.index', ['tab' => 'suppliers'])
            ->with('status', "Pemasok {$sup->supplier_code} ({$sup->name}) berhasil ditambahkan.");
    }

    public function storeSupplierFromCustomer(Request $request, InventoryService $inv): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'uuid'],
            'bank_account' => ['nullable', 'string', 'max:120'],
        ]);

        $sup = $inv->createSupplierFromCustomer($data['customer_id'], [
            'bank_account' => $data['bank_account'] ?? null,
        ], $request->user());

        return redirect()->route('contacts.index', ['tab' => 'suppliers'])
            ->with('status', "Pelanggan berhasil didaftarkan sebagai Pemasok ({$sup->supplier_code}).");
    }

    public function storeDevice(Request $request, DocumentCodeGenerator $codes): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'uuid', 'exists:customers,id'],
            'device_code' => ['nullable', 'string', 'max:48'],
            'device_type_id' => ['required', 'uuid', 'exists:master_device_types,id'],
            'brand_id' => ['required', 'uuid', 'exists:master_brands,id'],
            'device_model' => ['required', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'asset_label' => ['nullable', 'string', 'max:120'],
        ]);

        $code = trim((string) ($data['device_code'] ?? ''));
        if ($code === '' || CustomerDevice::query()->where('device_code', $code)->exists()) {
            $code = $codes->deviceCode();
        }

        $device = CustomerDevice::query()->create([
            'customer_id' => $data['customer_id'],
            'device_code' => $code,
            'device_type_id' => $data['device_type_id'],
            'brand_id' => $data['brand_id'],
            'device_model' => trim($data['device_model']),
            'serial_number' => ! empty($data['serial_number']) ? trim($data['serial_number']) : null,
            'asset_label' => ! empty($data['asset_label']) ? trim($data['asset_label']) : null,
            'is_active' => true,
        ]);

        $device->load(['brand', 'deviceType']);

        if ($request->wantsJson()) {
            return response()->json([
                'id' => $device->id,
                'device_code' => $device->device_code,
                'customer_id' => $device->customer_id,
                'brand_id' => $device->brand_id,
                'brand_name' => $device->brand?->name ?? '',
                'device_type_id' => $device->device_type_id,
                'device_type_name' => $device->deviceType?->name ?? '',
                'device_model' => $device->device_model,
                'serial_number' => $device->serial_number ?? '',
                'asset_label' => $device->asset_label ?? '',
                'label' => $device->device_code.' — '.($device->brand?->name ?? '').' '.$device->device_model.($device->asset_label ? ' ('.$device->asset_label.')' : ''),
                'next_device_code' => $codes->deviceCode(),
            ], 201);
        }

        return redirect()->route('contacts.index', ['tab' => 'devices'])
            ->with('status', "Perangkat {$device->device_code} ({$device->device_model}) berhasil didaftarkan.");
    }
}
