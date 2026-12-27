<?php

namespace App\Services;

use App\Enums\ItemEntityType;
use App\Enums\OperationalSubType;
use App\Enums\StockMovementType;
use App\Enums\StockOpnameStatus;
use App\Enums\SyncStatus;
use App\Exceptions\ConflictException;
use App\Exceptions\DomainException;
use App\Exceptions\NotFoundDomainException;
use App\Models\CategoryParameterDefinition;
use App\Models\Customer;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * InventoryService — Master Terkunci, Penamaan Otomatis, Stock Ledger Append-Only,
 * Stock Opname & Relasi Peran Ganda Pelanggan <-> Pemasok.
 */
class InventoryService
{
    public function __construct(
        private readonly AuditService $audit = new AuditService(),
        private readonly DocumentCodeGenerator $codes = new DocumentCodeGenerator(),
    ) {}

    public function createBrand(string $name, User $actor): MasterBrand
    {
        $clean = trim($name);
        $dup = MasterBrand::query()->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($clean)])->first();
        if ($dup) {
            throw new ConflictException("Merk '{$clean}' sudah terdaftar (duplikat: '{$dup->name}').");
        }

        $brand = MasterBrand::query()->create([
            'name' => $clean,
            'is_active' => true,
            'created_by_id' => $actor->id,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log($actor, 'BRAND_CREATED', 'master_brands', $brand->id, afterData: ['name' => $brand->name]);

        return $brand;
    }

    public function createDeviceType(string $name, User $actor): MasterDeviceType
    {
        $clean = trim($name);
        $dup = MasterDeviceType::query()->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($clean)])->first();
        if ($dup) {
            throw new ConflictException("Jenis perangkat '{$clean}' sudah terdaftar (duplikat: '{$dup->name}').");
        }

        $dt = MasterDeviceType::query()->create([
            'name' => $clean,
            'is_active' => true,
            'created_by_id' => $actor->id,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log($actor, 'DEVICE_TYPE_CREATED', 'master_device_types', $dt->id, afterData: ['name' => $dt->name]);

        return $dt;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCategory(array $data, User $actor): MasterCategory
    {
        $entityType = $data['entity_type'] instanceof ItemEntityType
            ? $data['entity_type']
            : ItemEntityType::from((string) $data['entity_type']);
        $rawSub = $data['operational_subtype'] ?? null;
        $subtype = $rawSub === null
            ? null
            : ($rawSub instanceof OperationalSubType ? $rawSub : OperationalSubType::from((string) $rawSub));

        if ($entityType === ItemEntityType::BARANG_OPERASIONAL && $subtype === null) {
            throw new DomainException('Kategori BARANG_OPERASIONAL wajib memiliki operational_subtype (RUTIN_BULANAN / CONSUMABLE).');
        }
        if ($entityType !== ItemEntityType::BARANG_OPERASIONAL && $subtype !== null) {
            throw new DomainException('operational_subtype hanya boleh diisi untuk kategori BARANG_OPERASIONAL.');
        }

        $cleanName = trim((string) $data['name']);
        $dup = MasterCategory::query()->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($cleanName)])->first();
        if ($dup) {
            throw new ConflictException("Kategori '{$cleanName}' sudah terdaftar (duplikat: '{$dup->name}').");
        }

        return DB::transaction(function () use ($data, $cleanName, $entityType, $subtype, $actor): MasterCategory {
            $node = config('synchtech.node_origin', 'PC');
            $category = MasterCategory::query()->create([
                'name' => $cleanName,
                'entity_type' => $entityType,
                'operational_subtype' => $subtype,
                'is_sparepart' => (bool) ($data['is_sparepart'] ?? false),
                'is_active' => true,
                'created_by_id' => $actor->id,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            foreach ($data['parameter_definitions'] ?? [] as $pdef) {
                CategoryParameterDefinition::query()->create([
                    'category_id' => $category->id,
                    'param_order' => (int) $pdef['param_order'],
                    'param_name' => trim((string) $pdef['param_name']),
                    'allowed_values' => array_values($pdef['allowed_values']),
                    'is_required' => (bool) ($pdef['is_required'] ?? true),
                    'format_template' => (string) ($pdef['format_template'] ?? '{value}'),
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            $this->audit->log($actor, 'CATEGORY_CREATED', 'master_categories', $category->id, afterData: [
                'name' => $category->name,
                'entity_type' => $category->entity_type->value,
            ]);

            return $category->load('parameterDefinitions');
        });
    }

    /**
     * @param  array<string, mixed>  $lockedParams
     * @return array<string, string>
     */
    public function validateLockedParams(MasterCategory $category, array $lockedParams = []): array
    {
        $paramDefs = $category->parameterDefinitions()->orderBy('param_order')->get();
        if ($paramDefs->isEmpty()) {
            return $lockedParams;
        }

        $normalized = [];
        foreach ($paramDefs as $pdef) {
            $val = $lockedParams[$pdef->param_name] ?? null;
            if ($val === null || trim((string) $val) === '') {
                if ($pdef->is_required) {
                    throw new DomainException("Parameter wajib '{$pdef->param_name}' untuk kategori '{$category->name}' harus dipilih.");
                }

                continue;
            }
            $cleaned = trim((string) $val);
            if (! in_array($cleaned, $pdef->allowed_values ?? [], true)) {
                $allowedList = implode(', ', $pdef->allowed_values ?? []);
                throw new DomainException("Nilai '{$cleaned}' tidak valid untuk parameter '{$pdef->param_name}'. Pilihan resmi: [{$allowedList}].");
            }
            $normalized[$pdef->param_name] = $cleaned;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createItem(array $data, User $actor): Item
    {
        $category = MasterCategory::query()->with('parameterDefinitions')->find($data['category_id'] ?? null);
        if (! $category) {
            throw new NotFoundDomainException('Kategori barang tidak ditemukan.');
        }

        $resolvedSku = isset($data['sku']) && trim((string) $data['sku']) !== ''
            ? trim((string) $data['sku'])
            : $this->codes->itemSku($category->entity_type === ItemEntityType::BARANG_SERVIS ? 'JSA' : 'BRG');

        if (Item::query()->where('sku', $resolvedSku)->exists()) {
            throw new ConflictException("SKU '{$resolvedSku}' sudah digunakan.");
        }

        $brand = null;
        if (! empty($data['brand_id'])) {
            $brand = MasterBrand::query()->find($data['brand_id']);
            if (! $brand) {
                throw new NotFoundDomainException('Merk barang tidak ditemukan.');
            }
        }

        $validatedParams = $this->validateLockedParams($category, $data['locked_params'] ?? []);
        $seriesSpec = trim((string) $data['series_spec']);
        $stdName = Item::buildStandardizedName(
            categoryName: $category->name,
            seriesSpec: $seriesSpec,
            brandName: $brand?->name,
            lockedParams: $validatedParams,
            paramDefinitions: $category->parameterDefinitions,
        );

        $item = Item::query()->create([
            'sku' => $resolvedSku,
            'entity_type' => $category->entity_type,
            'operational_subtype' => $category->operational_subtype,
            'category_id' => $category->id,
            'brand_id' => $brand?->id,
            'series_spec' => $seriesSpec,
            'locked_params' => $validatedParams,
            'standardized_name' => $stdName,
            'unit' => (string) ($data['unit'] ?? 'pcs'),
            'hpp_average' => Money::ZERO,
            'default_sell_price' => Money::normalize($data['default_sell_price'] ?? 0),
            'default_warranty_days' => $category->entity_type === ItemEntityType::BARANG_DAGANG
                ? (int) ($data['default_warranty_days'] ?? 30)
                : 0,
            'stock_on_hand' => 0,
            'stock_reserved' => 0,
            'min_stock_alert' => (int) ($data['min_stock_alert'] ?? 0),
            'default_expense_account_id' => $data['default_expense_account_id'] ?? null,
            'is_active' => true,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log($actor, 'ITEM_CREATED', 'items', $item->id, afterData: [
            'sku' => $item->sku,
            'standardized_name' => $item->standardized_name,
        ]);

        return $item;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(string $itemId, array $data, User $actor): Item
    {
        $item = Item::query()->find($itemId);
        if (! $item) {
            throw new NotFoundDomainException('Item tidak ditemukan.');
        }

        if (isset($data['series_spec'])) {
            $item->series_spec = trim((string) $data['series_spec']);
            $category = MasterCategory::query()->with('parameterDefinitions')->find($item->category_id);
            $brand = $item->brand_id ? MasterBrand::query()->find($item->brand_id) : null;
            if ($category) {
                $item->standardized_name = Item::buildStandardizedName(
                    categoryName: $category->name,
                    seriesSpec: $item->series_spec,
                    brandName: $brand?->name,
                    lockedParams: $item->locked_params ?? [],
                    paramDefinitions: $category->parameterDefinitions,
                );
            }
        }
        if (array_key_exists('default_sell_price', $data)) {
            $item->default_sell_price = Money::normalize($data['default_sell_price']);
        }
        if (array_key_exists('default_warranty_days', $data)) {
            $item->default_warranty_days = (int) $data['default_warranty_days'];
        }
        if (array_key_exists('min_stock_alert', $data)) {
            $item->min_stock_alert = (int) $data['min_stock_alert'];
        }
        if (array_key_exists('is_active', $data)) {
            $item->is_active = (bool) $data['is_active'];
        }

        $item->sync_status = SyncStatus::PENDING->value;
        $item->save();

        return $item->fresh();
    }

    public function recordStockMovement(
        Item $item,
        StockMovementType $movementType,
        int $qtyDelta,
        int $reservedDelta,
        string|int|float $unitCostHpp,
        string $referenceType,
        ?string $referenceId,
        User $createdBy,
        ?string $notes = null,
    ): StockMovement {
        if ($item->entity_type !== ItemEntityType::BARANG_DAGANG) {
            throw new DomainException("Mutasi stok hanya berlaku untuk BARANG_DAGANG (item '{$item->standardized_name}').");
        }
        if ($qtyDelta === 0 && $reservedDelta === 0) {
            throw new DomainException('Mutasi stok tidak boleh bernilai nol.');
        }

        return DB::transaction(function () use (
            $item,
            $movementType,
            $qtyDelta,
            $reservedDelta,
            $unitCostHpp,
            $referenceType,
            $referenceId,
            $createdBy,
            $notes,
        ): StockMovement {
            $locked = Item::query()->lockForUpdate()->findOrFail($item->id);
            $newOnHand = (int) $locked->stock_on_hand + $qtyDelta;
            $newReserved = (int) $locked->stock_reserved + $reservedDelta;

            if ($newOnHand < 0) {
                throw new DomainException(
                    "Stok fisik tidak mencukupi untuk '{$locked->standardized_name}' (tersisa {$locked->stock_on_hand}, perubahan {$qtyDelta})."
                );
            }
            if ($newReserved < 0 || $newReserved > $newOnHand) {
                throw new DomainException(
                    "Stok reserved tidak valid untuk '{$locked->standardized_name}' (on_hand={$newOnHand}, reserved={$newReserved})."
                );
            }

            $movement = StockMovement::query()->create([
                'item_id' => $locked->id,
                'movement_type' => $movementType,
                'qty_delta' => $qtyDelta,
                'reserved_delta' => $reservedDelta,
                'unit_cost_hpp' => Money::normalize($unitCostHpp),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'notes' => $notes,
                'created_by_id' => $createdBy->id,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $locked->update([
                'stock_on_hand' => $newOnHand,
                'stock_reserved' => $newReserved,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $item->stock_on_hand = $newOnHand;
            $item->stock_reserved = $newReserved;

            return $movement;
        });
    }

    /**
     * Alokasi ongkir proporsional per nilai barang (sisa pembulatan jatuh di baris terakhir).
     *
     * @param  list<string|int|float>  $lineSubtotals
     * @param  list<int>  $quantities
     * @return list<string>
     */
    public static function allocateShippingProportionally(array $lineSubtotals, array $quantities, string|int|float $shippingCost): array
    {
        $n = count($lineSubtotals);
        if ($n === 0) {
            return [];
        }
        $shipping = Money::normalize($shippingCost);
        if (! Money::isPositive($shipping)) {
            return array_fill(0, $n, Money::ZERO);
        }

        $totalSubtotal = Money::ZERO;
        foreach ($lineSubtotals as $sub) {
            $totalSubtotal = Money::add($totalSubtotal, $sub);
        }
        $totalQty = array_sum($quantities);

        $allocated = [];
        $running = Money::ZERO;

        for ($i = 0; $i < $n; $i++) {
            if ($i === $n - 1) {
                $allocated[] = Money::sub($shipping, $running);
            } else {
                if (Money::isPositive($totalSubtotal)) {
                    $numerator = bcmul($shipping, Money::normalize($lineSubtotals[$i]), 6);
                    $share = Money::roundHalfUp(bcdiv($numerator, $totalSubtotal, 8), 2);
                } else {
                    $numerator = bcmul($shipping, (string) $quantities[$i], 6);
                    $share = Money::roundHalfUp(bcdiv($numerator, (string) max(1, $totalQty), 8), 2);
                }
                $allocated[] = $share;
                $running = Money::add($running, $share);
            }
        }

        return $allocated;
    }

    /**
     * @param  list<array{item_id: string, physical_qty: int, notes?: string|null}>  $lines
     */
    public function createOpname(array $lines, User $actor, ?string $notes = null): StockOpname
    {
        return DB::transaction(function () use ($lines, $actor, $notes): StockOpname {
            $node = config('synchtech.node_origin', 'PC');
            $opname = StockOpname::query()->create([
                'opname_number' => $this->codes->opnameNumber(),
                'status' => StockOpnameStatus::DRAFT,
                'notes' => $notes,
                'created_by_id' => $actor->id,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $seen = [];
            foreach ($lines as $lineIn) {
                $itemId = (string) $lineIn['item_id'];
                if (isset($seen[$itemId])) {
                    throw new DomainException('Item duplikat dalam satu sesi stok opname tidak diperbolehkan.');
                }
                $seen[$itemId] = true;

                $item = Item::query()->find($itemId);
                if (! $item) {
                    throw new NotFoundDomainException("Item {$itemId} tidak ditemukan.");
                }
                if ($item->entity_type !== ItemEntityType::BARANG_DAGANG) {
                    throw new DomainException('Stok opname hanya berlaku untuk BARANG_DAGANG.');
                }
                $physicalQty = (int) $lineIn['physical_qty'];
                if ($physicalQty < 0) {
                    throw new DomainException('Jumlah fisik opname tidak boleh negatif.');
                }

                StockOpnameLine::query()->create([
                    'opname_id' => $opname->id,
                    'item_id' => $item->id,
                    'system_qty' => (int) $item->stock_on_hand,
                    'physical_qty' => $physicalQty,
                    'variance_qty' => $physicalQty - (int) $item->stock_on_hand,
                    'unit_hpp_snapshot' => $item->hpp_average,
                    'notes' => $lineIn['notes'] ?? null,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            return $opname->load('lines');
        });
    }

    public function approveOpname(string $opnameId, User $actor, ?AccountingLedgerService $ledger = null): StockOpname
    {
        $opname = StockOpname::query()->with('lines')->find($opnameId);
        if (! $opname) {
            throw new NotFoundDomainException('Sesi stok opname tidak ditemukan.');
        }
        if ($opname->status === StockOpnameStatus::APPROVED) {
            throw new ConflictException('Sesi stok opname sudah disetujui sebelumnya.');
        }

        $ledgerService = $ledger ?? new AccountingLedgerService();

        return DB::transaction(function () use ($opname, $actor, $ledgerService): StockOpname {
            $netValue = Money::ZERO;

            foreach ($opname->lines as $line) {
                if ((int) $line->variance_qty === 0) {
                    continue;
                }
                $item = Item::query()->find($line->item_id);
                if (! $item) {
                    continue;
                }
                $this->recordStockMovement(
                    item: $item,
                    movementType: StockMovementType::OPNAME_ADJUSTMENT,
                    qtyDelta: (int) $line->variance_qty,
                    reservedDelta: 0,
                    unitCostHpp: $line->unit_hpp_snapshot,
                    referenceType: 'STOCK_OPNAME',
                    referenceId: $opname->id,
                    createdBy: $actor,
                    notes: "Penyesuaian opname {$opname->opname_number}",
                );
                $lineValue = Money::mul((string) $line->variance_qty, $line->unit_hpp_snapshot);
                $netValue = Money::add($netValue, $lineValue);
            }

            $journal = $ledgerService->postStockOpnameAdjustment(
                opnameId: $opname->id,
                opnameNumber: $opname->opname_number,
                netAdjustmentValue: $netValue,
                actor: $actor,
            );

            $opname->update([
                'status' => StockOpnameStatus::APPROVED,
                'approved_by_id' => $actor->id,
                'approved_at' => now(),
                'journal_entry_id' => $journal?->id,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $this->audit->log($actor, 'STOCK_OPNAME_APPROVED', 'stock_opnames', $opname->id, afterData: [
                'opname_number' => $opname->opname_number,
                'net_adjustment_value' => $netValue,
            ]);

            return $opname->fresh(['lines', 'journalEntry']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCustomer(array $data, User $actor): Customer
    {
        $code = ! empty($data['customer_code']) ? trim((string) $data['customer_code']) : $this->codes->customerCode();
        if (Customer::query()->where('customer_code', $code)->exists()) {
            throw new ConflictException("ID Pelanggan '{$code}' sudah digunakan.");
        }

        $customer = Customer::query()->create([
            'customer_code' => $code,
            'full_name' => trim((string) $data['full_name']),
            'phone' => trim((string) $data['phone']),
            'address' => $data['address'] ?? null,
            'is_corporate' => (bool) ($data['is_corporate'] ?? false),
            'credit_limit' => Money::normalize($data['credit_limit'] ?? 0),
            'default_payment_method' => $data['default_payment_method'] ?? null,
            'default_payment_terms_days' => max(0, (int) ($data['default_payment_terms_days'] ?? 0)),
            'qris_payload' => $data['qris_payload'] ?? "SYNCH-CUST:{$code}",
            'linked_supplier_id' => $data['linked_supplier_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'is_active' => true,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log($actor, 'CUSTOMER_CREATED', 'customers', $customer->id, afterData: [
            'customer_code' => $customer->customer_code,
            'full_name' => $customer->full_name,
        ]);

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSupplier(array $data, User $actor): Supplier
    {
        $code = ! empty($data['supplier_code']) ? trim((string) $data['supplier_code']) : $this->codes->supplierCode();
        if (Supplier::query()->where('supplier_code', $code)->exists()) {
            throw new ConflictException("ID Pemasok '{$code}' sudah digunakan.");
        }

        $supplier = Supplier::query()->create([
            'supplier_code' => $code,
            'name' => trim((string) $data['name']),
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'bank_account' => $data['bank_account'] ?? null,
            'default_payment_method' => $data['default_payment_method'] ?? 'CREDIT_AP',
            'default_payment_terms_days' => max(0, (int) ($data['default_payment_terms_days'] ?? 14)),
            'qris_payload' => $data['qris_payload'] ?? "SYNCH-SUP:{$code}",
            'notes' => $data['notes'] ?? null,
            'is_active' => true,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log($actor, 'SUPPLIER_CREATED', 'suppliers', $supplier->id, afterData: [
            'supplier_code' => $supplier->supplier_code,
            'name' => $supplier->name,
        ]);

        return $supplier;
    }

    /**
     * Relasi peran ganda: daftarkan Pemasok yang sudah ada menjadi Pelanggan.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function createCustomerFromSupplier(string $supplierId, array $overrides, User $actor): Customer
    {
        $supplier = Supplier::query()->find($supplierId);
        if (! $supplier) {
            throw new NotFoundDomainException('Pemasok asal tidak ditemukan.');
        }

        $existing = Customer::query()->where('linked_supplier_id', $supplier->id)->first();
        if ($existing) {
            throw new ConflictException("Pemasok '{$supplier->name}' sudah terhubung ke pelanggan '{$existing->customer_code}'.");
        }

        return $this->createCustomer([
            'full_name' => $overrides['full_name'] ?? $supplier->name,
            'phone' => $overrides['phone'] ?? ($supplier->phone ?: '080000000000'),
            'address' => $overrides['address'] ?? $supplier->address,
            'is_corporate' => $overrides['is_corporate'] ?? true,
            'credit_limit' => $overrides['credit_limit'] ?? 0,
            'qris_payload' => $overrides['qris_payload'] ?? $supplier->qris_payload,
            'linked_supplier_id' => $supplier->id,
            'notes' => $overrides['notes'] ?? "Peran ganda dari pemasok {$supplier->supplier_code}.",
        ], $actor);
    }

    /**
     * Relasi peran ganda: daftarkan Pelanggan yang sudah ada menjadi Pemasok.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function createSupplierFromCustomer(string $customerId, array $overrides, User $actor): Supplier
    {
        $customer = Customer::query()->find($customerId);
        if (! $customer) {
            throw new NotFoundDomainException('Pelanggan asal tidak ditemukan.');
        }
        if ($customer->linked_supplier_id) {
            throw new ConflictException("Pelanggan '{$customer->full_name}' sudah terhubung ke pemasok.");
        }

        return DB::transaction(function () use ($customer, $overrides, $actor): Supplier {
            $supplier = $this->createSupplier([
                'name' => $overrides['name'] ?? $customer->full_name,
                'phone' => $overrides['phone'] ?? $customer->phone,
                'address' => $overrides['address'] ?? $customer->address,
                'bank_account' => $overrides['bank_account'] ?? null,
                'qris_payload' => $overrides['qris_payload'] ?? $customer->qris_payload,
                'notes' => $overrides['notes'] ?? "Peran ganda dari pelanggan {$customer->customer_code}.",
            ], $actor);

            $customer->update([
                'linked_supplier_id' => $supplier->id,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            return $supplier;
        });
    }
}
