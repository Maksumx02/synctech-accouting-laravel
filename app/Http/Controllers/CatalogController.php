<?php

namespace App\Http\Controllers;

use App\Enums\ItemEntityType;
use App\Models\ChartOfAccount;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\StockOpname;
use App\Services\DocumentCodeGenerator;
use App\Services\InventoryService;
use App\Services\RbacPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request, DocumentCodeGenerator $codes): View
    {
        $tab = (string) $request->query('tab', 'dagang');
        $q = trim((string) $request->query('q', ''));
        $like = "%{$q}%";

        $itemsQuery = Item::query()->with(['category', 'brand'])->orderBy('standardized_name');
        if ($q !== '') {
            $itemsQuery->where(fn ($sub) => $sub
                ->where('sku', 'like', $like)
                ->orWhere('standardized_name', 'like', $like));
        }

        $allItems = $itemsQuery->get();
        $tradeItems = $allItems->where('entity_type', ItemEntityType::BARANG_DAGANG);
        $serviceItems = $allItems->where('entity_type', ItemEntityType::BARANG_SERVIS);
        $operationalItems = $allItems->where('entity_type', ItemEntityType::BARANG_OPERASIONAL);

        $categories = MasterCategory::query()->with('parameterDefinitions')->orderBy('name')->get();
        $brands = MasterBrand::query()->orderBy('name')->get();
        $deviceTypes = MasterDeviceType::query()->orderBy('name')->get();
        $expenseAccounts = ChartOfAccount::query()->where('account_type', 'EXPENSE')->where('is_active', true)->orderBy('code')->get();
        $opnames = StockOpname::query()->with(['lines.item', 'creator', 'approver'])->latest()->get();

        $canViewHpp = RbacPolicy::canViewHpp($request->user()->role);
        $canManageTaxonomy = RbacPolicy::canManageMasterTaxonomy($request->user()->role);
        $canApproveOpname = RbacPolicy::canApproveStockOpname($request->user()->role);
        $previewSku = $codes->itemSku('BRG');

        return view('catalog.index', compact(
            'tab', 'q', 'tradeItems', 'serviceItems', 'operationalItems',
            'categories', 'brands', 'deviceTypes', 'expenseAccounts', 'opnames',
            'canViewHpp', 'canManageTaxonomy', 'canApproveOpname', 'previewSku'
        ));
    }

    public function storeItem(Request $request, InventoryService $inv): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageMasterTaxonomy($request->user()->role), 403, 'Hanya SPV ke atas yang boleh menambah barang/jasa.');

        $data = $request->validate([
            'sku' => ['nullable', 'string', 'max:48'],
            'category_id' => ['required', 'uuid'],
            'brand_id' => ['nullable', 'uuid'],
            'series_spec' => ['required', 'string', 'max:160'],
            'locked_params' => ['nullable', 'array'],
            'unit' => ['nullable', 'string', 'max:24'],
            'default_sell_price' => ['nullable', 'numeric', 'min:0'],
            'default_warranty_days' => ['nullable', 'integer', 'in:0,7,30,90'],
            'min_stock_alert' => ['nullable', 'integer', 'min:0'],
            'default_expense_account_id' => ['nullable', 'uuid'],
        ]);

        $item = $inv->createItem($data, $request->user());

        return back()->with('status', "Item '{$item->standardized_name}' ({$item->sku}) berhasil ditambahkan.");
    }

    public function storeBrand(Request $request, InventoryService $inv): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageMasterTaxonomy($request->user()->role), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $brand = $inv->createBrand($data['name'], $request->user());

        return redirect()->route('catalog.index', ['tab' => 'taxonomy'])->with('status', "Merk '{$brand->name}' ditambahkan.");
    }

    public function storeDeviceType(Request $request, InventoryService $inv): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageMasterTaxonomy($request->user()->role), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $dt = $inv->createDeviceType($data['name'], $request->user());

        return redirect()->route('catalog.index', ['tab' => 'taxonomy'])->with('status', "Jenis perangkat '{$dt->name}' ditambahkan.");
    }

    public function storeCategory(Request $request, InventoryService $inv): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageMasterTaxonomy($request->user()->role), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'entity_type' => ['required', 'in:BARANG_DAGANG,BARANG_OPERASIONAL,BARANG_SERVIS'],
            'operational_subtype' => ['nullable', 'in:RUTIN_BULANAN,CONSUMABLE'],
            'is_sparepart' => ['nullable', 'boolean'],
        ]);
        $data['is_sparepart'] = $request->boolean('is_sparepart');
        $cat = $inv->createCategory($data, $request->user());

        return redirect()->route('catalog.index', ['tab' => 'taxonomy'])->with('status', "Kategori '{$cat->name}' ditambahkan.");
    }

    public function storeOpname(Request $request, InventoryService $inv): RedirectResponse
    {
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'uuid'],
            'lines.*.physical_qty' => ['required', 'integer', 'min:0'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $opname = $inv->createOpname($data['lines'], $request->user(), $data['notes'] ?? null);

        return redirect()->route('catalog.index', ['tab' => 'opname'])->with('status', "Sesi Stok Opname {$opname->opname_number} dibuat (menunggu persetujuan Manager).");
    }

    public function approveOpname(Request $request, StockOpname $opname, InventoryService $inv): RedirectResponse
    {
        abort_unless(RbacPolicy::canApproveStockOpname($request->user()->role), 403, 'Hanya Manager atau Owner yang boleh menyetujui stok opname.');
        $inv->approveOpname($opname->id, $request->user());

        return redirect()->route('catalog.index', ['tab' => 'opname'])->with('status', "Stok Opname {$opname->opname_number} disetujui dan jurnal penyesuaian diposting.");
    }
}
