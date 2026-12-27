<?php

namespace App\Services;

use App\Enums\DPStatus;
use App\Enums\ItemEntityType;
use App\Enums\PartCostBearer;
use App\Enums\PartRequestStatus;
use App\Enums\PartUsageStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SparepartQRStatus;
use App\Enums\StockMovementType;
use App\Enums\SyncStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Exceptions\ConflictException;
use App\Exceptions\DomainException;
use App\Exceptions\ForbiddenDomainException;
use App\Exceptions\NotFoundDomainException;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\DownPaymentNote;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SalesInvoice;
use App\Models\ServiceTicket;
use App\Models\SparepartUnitQR;
use App\Models\TicketPartRequest;
use App\Models\TicketPartUsage;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ServiceTicketManager — Siklus penuh tiket servis, SOP Gatekeeper, Auto-PO/QR, Unreserve & RMA.
 */
class ServiceTicketManager
{
    public function __construct(
        private readonly AuditService $audit = new AuditService(),
        private readonly DocumentCodeGenerator $codes = new DocumentCodeGenerator(),
        private readonly InventoryService $inventory = new InventoryService(),
        private readonly QRCodeService $qr = new QRCodeService(),
    ) {}

    /**
     * Konversi string durasi ('3 Hari', '1 Minggu', '1 Bulan', '4 Jam') ke tenggat nyata (KEP-003).
     * Satuan hari/minggu/bulan berakhir pukul 23:59:59 pada tanggal target.
     */
    public static function parseDurationToDueAt(?string $durationText, CarbonInterface $baseTime): ?Carbon
    {
        if ($durationText === null || trim($durationText) === '') {
            return null;
        }

        if (! preg_match_all('/(\d+)\s*(jam|hari|minggu|bulan)/i', $durationText, $matches, PREG_SET_ORDER)) {
            return null;
        }

        $totalHours = 0;
        $totalDays = 0;
        $found = false;

        foreach ($matches as $match) {
            $val = (int) $match[1];
            if ($val <= 0) {
                continue;
            }
            $found = true;
            $unit = strtolower($match[2]);
            match ($unit) {
                'jam' => $totalHours += $val,
                'hari' => $totalDays += $val,
                'minggu' => $totalDays += $val * 7,
                'bulan' => $totalDays += $val * 30,
                default => null,
            };
        }

        if (! $found) {
            return null;
        }

        $target = Carbon::instance($baseTime)->copy();
        if ($totalDays > 0) {
            return $target->addDays($totalDays)->addHours($totalHours)->setTime(23, 59, 59);
        }

        return $target->addHours($totalHours);
    }

    private function recordStatusHistory(
        ServiceTicket $ticket,
        ?TicketStatus $fromStatus,
        TicketStatus $toStatus,
        User $actor,
        ?string $notes = null,
        ?CarbonInterface $changedAt = null,
    ): TicketStatusHistory {
        return TicketStatusHistory::query()->create([
            'ticket_id' => $ticket->id,
            'from_status' => $fromStatus?->value,
            'to_status' => $toStatus,
            'changed_by_id' => $actor->id,
            'notes' => ($notes !== null && trim($notes) !== '') ? trim($notes) : null,
            'changed_at' => $changedAt ?? now(),
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);
    }

    private function getTicketOrFail(string $ticketId): ServiceTicket
    {
        $ticket = ServiceTicket::query()->find($ticketId);
        if (! $ticket) {
            throw new NotFoundDomainException('Tiket servis tidak ditemukan.');
        }

        return $ticket;
    }

    private function assertTicketOwnerOrSpv(ServiceTicket $ticket, User $actor): void
    {
        if (in_array($actor->role, [UserRole::SPV, UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER], true)) {
            return;
        }
        if ($ticket->technician_id === null) {
            throw new ForbiddenDomainException('Tiket belum diklaim. Ambil tiket dari bursa terlebih dahulu.');
        }
        if ($ticket->technician_id !== $actor->id) {
            throw new ForbiddenDomainException('Tiket ini terkunci pada akun teknisi lain.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTicket(array $data, User $actor): ServiceTicket
    {
        if (! Customer::query()->whereKey($data['customer_id'])->exists()) {
            throw new NotFoundDomainException('Pelanggan tidak ditemukan.');
        }
        if (! MasterBrand::query()->whereKey($data['brand_id'])->exists()) {
            throw new NotFoundDomainException('Merk perangkat tidak ditemukan.');
        }

        return DB::transaction(function () use ($data, $actor): ServiceTicket {
            $node = config('synchtech.node_origin', 'PC');
            $deviceBrandId = (string) $data['brand_id'];
            $deviceModel = (string) $data['device_model'];
            $deviceSn = $data['serial_number'] ?? null;
            $deviceTypeId = $data['device_type_id'] ?? null;

            if (! empty($data['device_id'])) {
                $device = CustomerDevice::query()->find($data['device_id']);
                if (! $device) {
                    throw new NotFoundDomainException('Unit perangkat terdaftar tidak ditemukan.');
                }
                $deviceBrandId = $device->brand_id;
                $deviceModel = $device->device_model;
                $deviceTypeId = $deviceTypeId ?? $device->device_type_id;
                $deviceSn = $deviceSn ?: $device->serial_number;
            } else {
                if (! $deviceTypeId) {
                    $defaultDt = MasterDeviceType::query()->where('name', 'Laptop')->first();
                    $deviceTypeId = $defaultDt?->id;
                }
                $devCode = ! empty($data['device_code']) ? trim((string) $data['device_code']) : $this->codes->deviceCode();
                if (CustomerDevice::query()->where('device_code', $devCode)->exists()) {
                    throw new ConflictException("Kode unit '{$devCode}' sudah digunakan.");
                }
                $device = CustomerDevice::query()->create([
                    'device_code' => $devCode,
                    'customer_id' => $data['customer_id'],
                    'brand_id' => $deviceBrandId,
                    'device_type_id' => $deviceTypeId,
                    'device_model' => $deviceModel,
                    'serial_number' => $deviceSn ? trim((string) $deviceSn) : null,
                    'asset_label' => ! empty($data['asset_label']) ? trim((string) $data['asset_label']) : null,
                    'is_active' => true,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            $unitLeftAtShop = array_key_exists('unit_left_at_shop', $data) ? (bool) $data['unit_left_at_shop'] : true;
            $indentName = trim((string) ($data['indent_part_name'] ?? ''));
            $indentItemId = ! empty($data['indent_part_item_id']) ? (string) $data['indent_part_item_id'] : null;
            $indentQty = max(1, (int) ($data['indent_part_qty'] ?? 1));
            $indentItem = $indentItemId ? Item::query()->find($indentItemId) : null;
            if ($indentName === '' && $indentItem) {
                $indentName = (string) $indentItem->standardized_name;
            }
            $hasDirectOrder = ! empty($data['direct_part_order']) || $indentName !== '' || $indentItem !== null;
            $initialStatus = ($unitLeftAtShop && ! $hasDirectOrder) ? TicketStatus::MASUK : TicketStatus::MENUNGGU_PART;

            $ticketNo = ! empty($data['ticket_number']) ? trim((string) $data['ticket_number']) : $this->codes->ticketNumber();
            if (ServiceTicket::query()->where('ticket_number', $ticketNo)->exists()) {
                throw new ConflictException("Nomor Tanda Terima '{$ticketNo}' sudah digunakan.");
            }

            $estDur = isset($data['estimated_duration']) && trim((string) $data['estimated_duration']) !== ''
                ? trim((string) $data['estimated_duration'])
                : null;
            $now = now();

            $ticket = ServiceTicket::query()->create([
                'ticket_number' => $ticketNo,
                'public_qr_token' => $this->codes->publicQrToken(),
                'unit_qr_code' => $this->codes->unitQrCode(),
                'receipt_qr_code' => $this->codes->receiptQrCode(),
                'ticket_type' => TicketType::REGULER,
                'customer_id' => $data['customer_id'],
                'received_by_id' => $actor->id,
                'technician_id' => null,
                'device_id' => $device->id,
                'device_type_id' => $deviceTypeId,
                'unit_left_at_shop' => $unitLeftAtShop,
                'brand_id' => $deviceBrandId,
                'device_model' => $deviceModel,
                'serial_number' => $deviceSn,
                'accessories_included' => $data['accessories_included'] ?? null,
                'initial_complaint' => (string) $data['initial_complaint'],
                'physical_condition_notes' => $data['physical_condition_notes'] ?? null,
                'status' => $initialStatus,
                'estimated_duration' => $estDur,
                'estimated_due_at' => self::parseDurationToDueAt($estDur, $now),
                'estimated_service_fee' => Money::normalize($data['estimated_service_fee'] ?? 0),
                'estimated_part_cost' => Money::normalize($data['estimated_part_cost'] ?? 0),
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $custodyNote = $unitLeftAtShop ? 'Unit ditinggal di toko' : 'Unit dibawa pulang';
            $historyNote = $hasDirectOrder && $indentName !== ''
                ? "Tanda terima dibuat ({$custodyNote}) + Order part langsung: {$indentName} (Qty {$indentQty})"
                : ($unitLeftAtShop ? 'Tanda terima barang dibuat' : 'Order indent part dibuat: '.($indentName !== '' ? $indentName : '-'));

            $this->recordStatusHistory(
                $ticket,
                null,
                $initialStatus,
                $actor,
                $historyNote,
                $now,
            );

            if ($hasDirectOrder && $indentName !== '') {
                $firstCatId = $indentItem?->category_id
                    ?? MasterCategory::query()->where('entity_type', ItemEntityType::BARANG_DAGANG->value)->value('id');
                if ($firstCatId) {
                    $estSellPrice = Money::normalize($data['estimated_part_cost'] ?? 0);
                    if (! Money::isPositive($estSellPrice) && $indentItem) {
                        $estSellPrice = Money::normalize($indentItem->default_sell_price ?? 0);
                    }
                    $bearer = PartCostBearer::tryFrom((string) ($data['cost_bearer'] ?? ''))
                        ?? ($ticket->is_under_warranty ? PartCostBearer::WARRANTY_SHOP : PartCostBearer::CUSTOMER);
                    TicketPartRequest::query()->create([
                        'ticket_id' => $ticket->id,
                        'requested_by_id' => $actor->id,
                        'item_id' => $indentItem?->id,
                        'category_id' => $firstCatId,
                        'brand_id' => $indentItem?->brand_id ?? $deviceBrandId,
                        'series_spec' => $indentName,
                        'locked_params' => $indentItem?->locked_params ?? [],
                        'standardized_part_name' => $indentName,
                        'quantity' => $indentQty,
                        'estimated_sell_price' => $estSellPrice,
                        'cost_bearer' => $bearer,
                        'status' => PartRequestStatus::CUSTOMER_CONFIRMED,
                        'customer_confirmed_at' => $now,
                        'node_origin' => $node,
                        'sync_status' => SyncStatus::PENDING->value,
                    ]);
                }
            }

            $this->audit->log($actor, 'TICKET_CREATED', 'service_tickets', $ticket->id, afterData: [
                'ticket_number' => $ticket->ticket_number,
                'status' => $ticket->status->value,
                'unit_left_at_shop' => $ticket->unit_left_at_shop,
                'direct_part_order' => $hasDirectOrder,
            ]);

            return $ticket->load('device');
        });
    }

    /**
     * Pengajuan order part langsung oleh Admin/Kasir (tanpa menunggu diagnosa teknisi).
     *
     * @param  array<string, mixed>  $data
     */
    public function createDirectPartOrder(string $ticketId, array $data, User $actor): TicketPartRequest
    {
        $ticket = $this->getTicketOrFail($ticketId);
        if (in_array($ticket->status, [TicketStatus::SELESAI, TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Tidak dapat mengajukan order part untuk tiket yang sudah selesai, lunas, atau dibatalkan.');
        }

        $item = ! empty($data['item_id']) ? Item::query()->find($data['item_id']) : null;
        $partName = trim((string) ($data['part_name'] ?? ''));
        if ($partName === '' && $item) {
            $partName = (string) $item->standardized_name;
        }
        if ($partName === '') {
            throw new DomainException('Pilih sparepart dari katalog atau isi nama/spesifikasi part yang di-order.');
        }

        $qty = max(1, (int) ($data['quantity'] ?? 1));
        $estSell = isset($data['estimated_sell_price']) && $data['estimated_sell_price'] !== ''
            ? Money::normalize($data['estimated_sell_price'])
            : ($item ? Money::normalize($item->default_sell_price ?? 0) : '0.00');

        return DB::transaction(function () use ($ticket, $item, $partName, $qty, $estSell, $actor): TicketPartRequest {
            $catId = $item?->category_id
                ?? MasterCategory::query()->where('entity_type', ItemEntityType::BARANG_DAGANG->value)->value('id');
            if (! $catId) {
                throw new DomainException('Kategori barang dagang belum tersedia.');
            }

            $now = now();
            $bearer = PartCostBearer::tryFrom((string) ($data['cost_bearer'] ?? ''))
                ?? ($ticket->is_under_warranty ? PartCostBearer::WARRANTY_SHOP : PartCostBearer::CUSTOMER);
            $req = TicketPartRequest::query()->create([
                'ticket_id' => $ticket->id,
                'requested_by_id' => $actor->id,
                'item_id' => $item?->id,
                'category_id' => $catId,
                'brand_id' => $item?->brand_id ?? $ticket->brand_id,
                'series_spec' => $partName,
                'locked_params' => $item?->locked_params ?? [],
                'standardized_part_name' => $partName,
                'quantity' => $qty,
                'estimated_sell_price' => $estSell,
                'cost_bearer' => $bearer,
                'status' => PartRequestStatus::CUSTOMER_CONFIRMED,
                'customer_confirmed_at' => $now,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $oldStatus = $ticket->status;
            if (in_array($oldStatus, [TicketStatus::MASUK, TicketStatus::DIKERJAKAN, TicketStatus::DIAGNOSA], true)) {
                $ticket->update([
                    'status' => TicketStatus::MENUNGGU_PART,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
                $this->recordStatusHistory(
                    $ticket,
                    $oldStatus,
                    TicketStatus::MENUNGGU_PART,
                    $actor,
                    "Order part langsung diajukan: {$partName} (Qty {$qty})",
                    $now,
                );
            } else {
                $this->recordStatusHistory(
                    $ticket,
                    $oldStatus,
                    $oldStatus,
                    $actor,
                    "Order part tambahan diajukan: {$partName} (Qty {$qty})",
                    $now,
                );
            }

            $this->audit->log($actor, 'DIRECT_PART_ORDER_CREATED', 'ticket_part_requests', $req->id, afterData: [
                'ticket_id' => $ticket->id,
                'part_name' => $partName,
                'quantity' => $qty,
                'status' => PartRequestStatus::CUSTOMER_CONFIRMED->value,
            ]);

            return $req;
        });
    }

    public function markUnitArrived(string $ticketId, User $actor): ServiceTicket
    {
        $ticket = $this->getTicketOrFail($ticketId);
        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Order sudah lunas/dibatalkan.');
        }

        $oldStatus = $ticket->status;
        $newStatus = $ticket->status === TicketStatus::MENUNGGU_PART ? TicketStatus::MASUK : $ticket->status;
        $ticket->update([
            'unit_left_at_shop' => true,
            'status' => $newStatus,
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->recordStatusHistory($ticket, $oldStatus, $newStatus, $actor, 'Unit tiba di toko, masuk antrean teknisi');
        $this->audit->log($actor, 'TICKET_UNIT_ARRIVED', 'service_tickets', $ticket->id, afterData: [
            'ticket_number' => $ticket->ticket_number,
            'status' => $newStatus->value,
        ]);

        return $ticket->fresh();
    }

    /**
     * @return Collection<int, ServiceTicket>
     */
    public function listOpenPool(): Collection
    {
        return ServiceTicket::query()
            ->whereNull('technician_id')
            ->where(function ($q) {
                $q->where('status', TicketStatus::MASUK->value)
                    ->orWhere(function ($sub) {
                        $sub->where('status', TicketStatus::MENUNGGU_PART->value)
                            ->where('unit_left_at_shop', true);
                    });
            })
            ->orderBy('created_at')
            ->get();
    }

    public function claimTicket(string $ticketId, User $actor): ServiceTicket
    {
        $ticket = $this->getTicketOrFail($ticketId);
        $claimable = $ticket->technician_id === null && (
            $ticket->status === TicketStatus::MASUK
            || ($ticket->status === TicketStatus::MENUNGGU_PART && $ticket->unit_left_at_shop)
        );
        if (! $claimable) {
            throw new ConflictException('Tiket sudah diklaim atau tidak berada di bursa antrean.');
        }

        $oldStatus = $ticket->status;
        $newStatus = $oldStatus === TicketStatus::MASUK ? TicketStatus::DIKERJAKAN : TicketStatus::MENUNGGU_PART;

        $ticket->update([
            'technician_id' => $actor->id,
            'claimed_at' => now(),
            'status' => $newStatus,
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->recordStatusHistory($ticket, $oldStatus, $newStatus, $actor, 'Tiket diklaim teknisi');
        $this->audit->log($actor, 'TICKET_CLAIMED', 'service_tickets', $ticket->id, afterData: [
            'technician_id' => $actor->id,
            'status' => $newStatus->value,
        ]);

        return $ticket->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDiagnosis(string $ticketId, array $data, User $actor): ServiceTicket
    {
        $ticket = $this->getTicketOrFail($ticketId);
        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Tiket sudah selesai/dibatalkan dan tidak dapat didiagnosa ulang.');
        }
        $this->assertTicketOwnerOrSpv($ticket, $actor);

        $oldStatus = $ticket->status;
        $newStatus = in_array($oldStatus, [TicketStatus::DIKERJAKAN, TicketStatus::MASUK], true)
            ? TicketStatus::DIAGNOSA
            : $oldStatus;

        $updates = [
            'diagnosis_damage' => $data['diagnosis_damage'] ?? null,
            'diagnosis_action' => $data['diagnosis_action'] ?? null,
            'diagnosis_ic_location' => $data['diagnosis_ic_location'] ?? null,
            'diagnosis_notes' => $data['diagnosis_notes'] ?? null,
            'diagnosed_at' => now(),
            'status' => $newStatus,
            'sync_status' => SyncStatus::PENDING->value,
        ];
        if (array_key_exists('estimated_service_fee', $data) && $data['estimated_service_fee'] !== null) {
            $updates['estimated_service_fee'] = Money::normalize($data['estimated_service_fee']);
        }
        if (array_key_exists('estimated_part_cost', $data) && $data['estimated_part_cost'] !== null) {
            $updates['estimated_part_cost'] = Money::normalize($data['estimated_part_cost']);
        }

        $ticket->update($updates);
        if ($newStatus !== $oldStatus || ! empty($data['diagnosis_damage'])) {
            $this->recordStatusHistory(
                $ticket,
                $oldStatus,
                $newStatus,
                $actor,
                'Diagnosa: '.($data['diagnosis_damage'] ?? '-').' ('.($data['diagnosis_ic_location'] ?? '-').')',
            );
        }

        return $ticket->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestPart(string $ticketId, array $data, User $actor): TicketPartRequest
    {
        $ticket = $this->getTicketOrFail($ticketId);
        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Tidak dapat mengajukan part pada tiket yang sudah lunas/batal.');
        }
        $this->assertTicketOwnerOrSpv($ticket, $actor);

        $category = MasterCategory::query()->with('parameterDefinitions')->find($data['category_id'] ?? null);
        if (! $category) {
            throw new NotFoundDomainException('Kategori sparepart tidak ditemukan.');
        }

        $brand = null;
        if (! empty($data['brand_id'])) {
            $brand = MasterBrand::query()->find($data['brand_id']);
            if (! $brand) {
                throw new NotFoundDomainException('Merk sparepart tidak ditemukan.');
            }
        }

        $validatedParams = $this->inventory->validateLockedParams($category, $data['locked_params'] ?? []);
        $stdName = Item::buildStandardizedName(
            categoryName: $category->name,
            seriesSpec: (string) $data['series_spec'],
            brandName: $brand?->name,
            lockedParams: $validatedParams,
            paramDefinitions: $category->parameterDefinitions,
        );

        return DB::transaction(function () use ($ticket, $category, $brand, $data, $validatedParams, $stdName, $actor): TicketPartRequest {
            $req = TicketPartRequest::query()->create([
                'ticket_id' => $ticket->id,
                'requested_by_id' => $actor->id,
                'item_id' => $data['item_id'] ?? null,
                'category_id' => $category->id,
                'brand_id' => $brand?->id,
                'series_spec' => (string) $data['series_spec'],
                'locked_params' => $validatedParams,
                'standardized_part_name' => $stdName,
                'quantity' => (int) ($data['quantity'] ?? 1),
                'estimated_sell_price' => Money::normalize($data['estimated_sell_price'] ?? 0),
                'status' => PartRequestStatus::REQUESTED,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $oldStatus = $ticket->status;
            $ticket->update([
                'status' => TicketStatus::MENUNGGU_PART,
                'sync_status' => SyncStatus::PENDING->value,
            ]);
            $this->recordStatusHistory($ticket, $oldStatus, TicketStatus::MENUNGGU_PART, $actor, "Request part: {$stdName}");

            return $req;
        });
    }

    public function confirmPartCustomer(string $requestId, User $actor): TicketPartRequest
    {
        $req = TicketPartRequest::query()->find($requestId);
        if (! $req) {
            throw new NotFoundDomainException('Request part tidak ditemukan.');
        }
        if ($req->status !== PartRequestStatus::REQUESTED) {
            throw new DomainException("Request part berstatus {$req->status->value} tidak dapat dikonfirmasi pelanggan.");
        }

        $now = now();
        $req->update([
            'status' => PartRequestStatus::CUSTOMER_CONFIRMED,
            'customer_confirmed_at' => $now,
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        ServiceTicket::query()->whereKey($req->ticket_id)->update([
            'customer_confirmed_at' => $now,
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log($actor, 'PART_REQUEST_CUSTOMER_CONFIRMED', 'ticket_part_requests', $req->id);

        return $req->fresh();
    }

    /**
     * SPV ACC Request Part -> otomatis terbitkan Draf PO & QR Barang unik (ORDERED).
     *
     * @param  array<string, mixed>  $data
     * @return array{request: TicketPartRequest, po: PurchaseOrder, qr_codes: list<string>}
     */
    public function approvePartRequestSpv(string $requestId, array $data, User $actor): array
    {
        $req = TicketPartRequest::query()->find($requestId);
        if (! $req) {
            throw new NotFoundDomainException('Request part tidak ditemukan.');
        }
        if (in_array($req->status, [PartRequestStatus::PO_CREATED, PartRequestStatus::APPROVED_SPV, PartRequestStatus::CANCELLED], true)) {
            throw new ConflictException("Request part sudah diproses (status: {$req->status->value}).");
        }

        return DB::transaction(function () use ($req, $data, $actor): array {
            $node = config('synchtech.node_origin', 'PC');
            $estCost = Money::normalize($data['estimated_unit_cost'] ?? 0);
            $supplierId = ! empty($data['supplier_id']) ? (string) $data['supplier_id'] : $req->supplier_id;
            $bearer = PartCostBearer::tryFrom((string) ($data['cost_bearer'] ?? ''))
                ?? ($req->cost_bearer ?? PartCostBearer::CUSTOMER);
            $etaDate = ! empty($data['expected_arrival_date'])
                ? Carbon::parse($data['expected_arrival_date'])->toDateString()
                : null;
            $trackingRef = isset($data['tracking_ref']) && trim((string) $data['tracking_ref']) !== ''
                ? trim((string) $data['tracking_ref'])
                : null;
            $estSell = isset($data['estimated_sell_price']) && $data['estimated_sell_price'] !== '' && $data['estimated_sell_price'] !== null
                ? Money::normalize($data['estimated_sell_price'])
                : ($bearer === PartCostBearer::CUSTOMER ? $req->estimated_sell_price : Money::ZERO);

            $po = PurchaseOrder::query()->create([
                'po_number' => $this->codes->poNumber(),
                'supplier_id' => $supplierId,
                'ticket_part_request_id' => $req->id,
                'approved_by_id' => $actor->id,
                'status' => PurchaseOrderStatus::ORDERED,
                'expected_arrival_date' => $etaDate,
                'tracking_ref' => $trackingRef,
                'cost_bearer' => $bearer,
                'notes' => $data['notes'] ?? "Auto-PO dari Request Part {$req->standardized_part_name}",
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            PurchaseOrderItem::query()->create([
                'purchase_order_id' => $po->id,
                'item_id' => $req->item_id,
                'description' => $req->standardized_part_name,
                'quantity' => $req->quantity,
                'estimated_unit_cost' => $estCost,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $itemId = $req->item_id;
            if (! $itemId) {
                $newItem = Item::query()->create([
                    'sku' => 'AUTO-'.substr($this->codes->partQrCode(), -8),
                    'entity_type' => ItemEntityType::BARANG_DAGANG,
                    'operational_subtype' => null,
                    'category_id' => $req->category_id,
                    'brand_id' => $req->brand_id,
                    'series_spec' => $req->series_spec,
                    'locked_params' => $req->locked_params ?? [],
                    'standardized_name' => $req->standardized_part_name,
                    'unit' => 'pcs',
                    'hpp_average' => $estCost,
                    'default_sell_price' => $req->estimated_sell_price,
                    'default_warranty_days' => 30,
                    'stock_on_hand' => 0,
                    'stock_reserved' => 0,
                    'min_stock_alert' => 0,
                    'is_active' => true,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
                $itemId = $newItem->id;
            }

            $qrCodes = [];
            for ($i = 0; $i < (int) $req->quantity; $i++) {
                $code = $this->codes->partQrCode();
                SparepartUnitQR::query()->create([
                    'qr_code' => $code,
                    'item_id' => $itemId,
                    'purchase_order_id' => $po->id,
                    'unit_hpp' => $estCost,
                    'status' => SparepartQRStatus::ORDERED,
                    'current_ticket_id' => $req->ticket_id,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
                $qrCodes[] = $code;
            }

            $req->update([
                'item_id' => $itemId,
                'supplier_id' => $supplierId,
                'cost_bearer' => $bearer,
                'estimated_sell_price' => $estSell,
                'status' => PartRequestStatus::PO_CREATED,
                'approved_by_id' => $actor->id,
                'approved_at' => now(),
                'purchase_order_id' => $po->id,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $this->audit->log($actor, 'PART_REQUEST_APPROVED_AUTO_PO_QR', 'ticket_part_requests', $req->id, afterData: [
                'po_number' => $po->po_number,
                'po_status' => PurchaseOrderStatus::ORDERED->value,
                'cost_bearer' => $bearer->value,
                'supplier_id' => $supplierId,
                'expected_arrival_date' => $etaDate,
                'tracking_ref' => $trackingRef,
                'generated_qr_codes' => $qrCodes,
            ]);

            return ['request' => $req->fresh(), 'po' => $po->fresh('items'), 'qr_codes' => $qrCodes];
        });
    }

    public function rejectPartRequest(string $requestId, string $reason, User $actor): TicketPartRequest
    {
        $req = TicketPartRequest::query()->find($requestId);
        if (! $req) {
            throw new NotFoundDomainException('Request part tidak ditemukan.');
        }

        $req->update([
            'status' => PartRequestStatus::REJECTED,
            'rejection_reason' => $reason,
            'approved_by_id' => $actor->id,
            'approved_at' => now(),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log($actor, 'PART_REQUEST_REJECTED', 'ticket_part_requests', $req->id, reason: $reason);

        return $req->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function reservePartToTicket(string $ticketId, array $data, User $actor): TicketPartUsage
    {
        $ticket = $this->getTicketOrFail($ticketId);
        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Tidak dapat memesan part untuk tiket yang sudah lunas/batal.');
        }
        $this->assertTicketOwnerOrSpv($ticket, $actor);

        return DB::transaction(function () use ($ticket, $data, $actor): TicketPartUsage {
            $unitQr = null;
            if (! empty($data['qr_code'])) {
                $unitQr = SparepartUnitQR::query()->where('qr_code', trim((string) $data['qr_code']))->first();
                if (! $unitQr) {
                    throw new NotFoundDomainException("QR sparepart '{$data['qr_code']}' tidak ditemukan.");
                }
                if (! in_array($unitQr->status, [SparepartQRStatus::AVAILABLE, SparepartQRStatus::RETURNED_TO_STOCK], true)) {
                    throw new DomainException("QR sparepart berstatus '{$unitQr->status->value}' dan tidak tersedia untuk dipasang.");
                }
                $item = Item::query()->find($unitQr->item_id);
                $qty = 1;
            } elseif (! empty($data['item_id'])) {
                $item = Item::query()->find($data['item_id']);
                $qty = max(1, (int) ($data['quantity'] ?? 1));
            } else {
                throw new DomainException('Wajib menyertakan qr_code atau item_id untuk reservasi sparepart.');
            }

            if (! $item) {
                throw new NotFoundDomainException('Item sparepart tidak ditemukan.');
            }
            if ($item->stock_available < $qty) {
                throw new DomainException(
                    "Stok available tidak cukup untuk '{$item->standardized_name}' (available={$item->stock_available}, diminta={$qty})."
                );
            }

            $unitHpp = $unitQr ? $unitQr->unit_hpp : $item->hpp_average;
            $this->inventory->recordStockMovement(
                item: $item,
                movementType: StockMovementType::RESERVE_TO_TICKET,
                qtyDelta: 0,
                reservedDelta: $qty,
                unitCostHpp: $unitHpp,
                referenceType: 'SERVICE_TICKET',
                referenceId: $ticket->id,
                createdBy: $actor,
                notes: "Reserve part ke tiket {$ticket->ticket_number}",
            );

            $resolvedBearer = PartCostBearer::tryFrom((string) ($data['cost_bearer'] ?? ''));
            if (! $resolvedBearer) {
                $matchedReq = null;
                if ($unitQr && $unitQr->purchase_order_id) {
                    $matchedReq = TicketPartRequest::query()
                        ->where('purchase_order_id', $unitQr->purchase_order_id)
                        ->first();
                }
                if (! $matchedReq) {
                    $matchedReq = TicketPartRequest::query()
                        ->where('ticket_id', $ticket->id)
                        ->where('item_id', $item->id)
                        ->latest()
                        ->first();
                }
                $resolvedBearer = $matchedReq?->cost_bearer
                    ?? ($ticket->is_under_warranty ? PartCostBearer::WARRANTY_SHOP : PartCostBearer::CUSTOMER);
            }

            $sellPrice = $resolvedBearer !== PartCostBearer::CUSTOMER
                ? Money::ZERO
                : (isset($data['unit_sell_price']) && $data['unit_sell_price'] !== null
                    ? Money::normalize($data['unit_sell_price'])
                    : $item->default_sell_price);

            $usage = TicketPartUsage::query()->create([
                'ticket_id' => $ticket->id,
                'item_id' => $item->id,
                'sparepart_unit_qr_id' => $unitQr?->id,
                'quantity' => $qty,
                'unit_hpp_snapshot' => $unitHpp,
                'unit_sell_price' => $sellPrice,
                'cost_bearer' => $resolvedBearer,
                'warranty_days' => isset($data['warranty_days']) && $data['warranty_days'] !== null
                    ? (int) $data['warranty_days']
                    : (int) $item->default_warranty_days,
                'usage_status' => PartUsageStatus::RESERVED,
                'reserved_by_id' => $actor->id,
                'reserved_at' => now(),
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            if ($unitQr) {
                $unitQr->update([
                    'status' => SparepartQRStatus::RESERVED,
                    'current_ticket_id' => $ticket->id,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            $oldStatus = $ticket->status;
            if (in_array($oldStatus, [TicketStatus::DIKERJAKAN, TicketStatus::DIAGNOSA, TicketStatus::MENUNGGU_PART], true)) {
                $ticket->update([
                    'status' => TicketStatus::PERBAIKAN,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
                $this->recordStatusHistory($ticket, $oldStatus, TicketStatus::PERBAIKAN, $actor, "Part dipasang/reserved: {$item->standardized_name}");
            }

            return $usage;
        });
    }

    public function unreservePart(string $usageId, string $reason, User $actor, bool $allowCancelCascade = false): TicketPartUsage
    {
        $usage = TicketPartUsage::query()->find($usageId);
        if (! $usage) {
            throw new NotFoundDomainException('Data pemakaian sparepart tidak ditemukan.');
        }
        if (! in_array($usage->usage_status, [PartUsageStatus::RESERVED, PartUsageStatus::INSTALLED], true)) {
            throw new DomainException("Part berstatus '{$usage->usage_status->value}' tidak dapat di-unreserve.");
        }

        $ticket = $this->getTicketOrFail($usage->ticket_id);
        if ($ticket->status === TicketStatus::LUNAS) {
            throw new DomainException('Tiket sudah lunas; koreksi wajib melalui Void/Retur oleh SPV+.');
        }
        if (! $allowCancelCascade) {
            $this->assertTicketOwnerOrSpv($ticket, $actor);
        }

        return DB::transaction(function () use ($usage, $ticket, $reason, $actor): TicketPartUsage {
            $item = Item::query()->findOrFail($usage->item_id);
            $this->inventory->recordStockMovement(
                item: $item,
                movementType: StockMovementType::UNRESERVE_TO_STOCK,
                qtyDelta: 0,
                reservedDelta: -((int) $usage->quantity),
                unitCostHpp: $usage->unit_hpp_snapshot,
                referenceType: 'SERVICE_TICKET_UNRESERVE',
                referenceId: $ticket->id,
                createdBy: $actor,
                notes: "Unreserve {$ticket->ticket_number}: {$reason}",
            );

            $usage->update([
                'usage_status' => PartUsageStatus::UNRESERVED,
                'unreserved_by_id' => $actor->id,
                'unreserved_at' => now(),
                'unreserve_reason' => $reason,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            if ($usage->sparepart_unit_qr_id) {
                SparepartUnitQR::query()->whereKey($usage->sparepart_unit_qr_id)->update([
                    'status' => SparepartQRStatus::AVAILABLE->value,
                    'current_ticket_id' => null,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            $this->audit->log($actor, 'PART_UNRESERVED', 'ticket_part_usages', $usage->id, reason: $reason, afterData: [
                'ticket_number' => $ticket->ticket_number,
                'qty' => $usage->quantity,
            ]);

            return $usage->fresh();
        });
    }

    public function startRunningTest(string $ticketId, User $actor): ServiceTicket
    {
        $ticket = $this->getTicketOrFail($ticketId);
        $this->assertTicketOwnerOrSpv($ticket, $actor);
        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Tiket sudah lunas/batal.');
        }

        $missing = [];
        foreach ([
            'Kerusakan' => $ticket->diagnosis_damage,
            'Tindakan' => $ticket->diagnosis_action,
            'Kode Lokasi IC' => $ticket->diagnosis_ic_location,
        ] as $label => $val) {
            if ($val === null || trim((string) $val) === '') {
                $missing[] = $label;
            }
        }

        if (! empty($missing)) {
            throw new DomainException(
                'SOP Gatekeeper: tidak dapat masuk RUNNING_TEST karena parameter diagnosa kosong: '.implode(', ', $missing).'.'
            );
        }

        $oldStatus = $ticket->status;
        $ticket->update([
            'status' => TicketStatus::RUNNING_TEST,
            'running_test_started_at' => now(),
            'sync_status' => SyncStatus::PENDING->value,
        ]);
        $this->recordStatusHistory($ticket, $oldStatus, TicketStatus::RUNNING_TEST, $actor, 'Mulai Running Test (QC)');

        return $ticket->fresh();
    }

    public function finishTicket(string $ticketId, User $actor, bool $isInterrupted = false, ?string $interruptionReason = null): ServiceTicket
    {
        $ticket = $this->getTicketOrFail($ticketId);
        $this->assertTicketOwnerOrSpv($ticket, $actor);
        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Tiket sudah lunas/batal.');
        }

        $now = now();
        $oldStatus = $ticket->status;

        if ($isInterrupted) {
            if ($interruptionReason === null || trim($interruptionReason) === '') {
                throw new DomainException('Interupsi Selesai (Customer Urgent) wajib menyertakan alasan.');
            }
            $ticket->update([
                'is_interrupted_finish' => true,
                'interruption_reason' => trim($interruptionReason),
                'interrupted_by_id' => $actor->id,
                'status' => TicketStatus::SELESAI,
                'completed_at' => $now,
                'sync_status' => SyncStatus::PENDING->value,
            ]);
            $this->recordStatusHistory($ticket, $oldStatus, TicketStatus::SELESAI, $actor, 'Interupsi Selesai: '.trim($interruptionReason), $now);
            $this->audit->log($actor, 'INTERUPSI_SELESAI', 'service_tickets', $ticket->id, reason: trim($interruptionReason), afterData: [
                'ticket_number' => $ticket->ticket_number,
            ]);

            return $ticket->fresh();
        }

        if ($ticket->status !== TicketStatus::RUNNING_TEST) {
            throw new DomainException('Penyelesaian normal hanya diizinkan dari status RUNNING_TEST. Gunakan Interupsi Selesai jika darurat.');
        }

        $durationMinutes = $ticket->running_test_started_at
            ? max(0, (int) $ticket->running_test_started_at->diffInMinutes($now))
            : 0;

        $ticket->update([
            'running_test_completed_at' => $now,
            'running_test_duration_minutes' => $durationMinutes,
            'status' => TicketStatus::SELESAI,
            'completed_at' => $now,
            'sync_status' => SyncStatus::PENDING->value,
        ]);
        $this->recordStatusHistory($ticket, $oldStatus, TicketStatus::SELESAI, $actor, 'Lolos Running Test & siap diambil', $now);

        return $ticket->fresh();
    }

    /**
     * @return array{ticket: ServiceTicket, unreserved_part_count: int, active_dp_ids: list<string>, active_dp_total: string}
     */
    public function cancelTicket(string $ticketId, string $reason, User $actor): array
    {
        $ticket = $this->getTicketOrFail($ticketId);
        if ($ticket->status === TicketStatus::LUNAS) {
            throw new DomainException('Tiket sudah lunas; gunakan mekanisme Void/Retur oleh SPV+.');
        }
        if ($ticket->status === TicketStatus::BATAL) {
            throw new ConflictException('Tiket sudah dibatalkan sebelumnya.');
        }

        return DB::transaction(function () use ($ticket, $reason, $actor): array {
            $activeUsages = TicketPartUsage::query()
                ->where('ticket_id', $ticket->id)
                ->whereIn('usage_status', [PartUsageStatus::RESERVED->value, PartUsageStatus::INSTALLED->value])
                ->get();

            foreach ($activeUsages as $usage) {
                $this->unreservePart($usage->id, "Pembatalan tiket: {$reason}", $actor, allowCancelCascade: true);
            }

            $oldStatus = $ticket->status;
            $ticket->update([
                'status' => TicketStatus::BATAL,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
                'sync_status' => SyncStatus::PENDING->value,
            ]);
            $this->recordStatusHistory($ticket, $oldStatus, TicketStatus::BATAL, $actor, "Dibatalkan: {$reason}");

            $activeDps = DownPaymentNote::query()
                ->where('ticket_id', $ticket->id)
                ->where('status', DPStatus::ACTIVE->value)
                ->get();

            $dpTotal = Money::ZERO;
            foreach ($activeDps as $dp) {
                $dpTotal = Money::add($dpTotal, $dp->amount);
            }

            $this->audit->log($actor, 'TICKET_CANCELLED', 'service_tickets', $ticket->id, reason: $reason, afterData: [
                'unreserved_parts' => $activeUsages->count(),
                'active_dp_total' => $dpTotal,
            ]);

            return [
                'ticket' => $ticket->fresh(),
                'unreserved_part_count' => $activeUsages->count(),
                'active_dp_ids' => $activeDps->pluck('id')->all(),
                'active_dp_total' => $dpTotal,
            ];
        });
    }

    public function createWarrantyRma(
        string $parentSalesInvoiceId,
        string $complaint,
        User $actor,
        ?string $physicalConditionNotes = null,
    ): ServiceTicket {
        $parentInv = SalesInvoice::query()->with('items')->find($parentSalesInvoiceId);
        if (! $parentInv) {
            throw new NotFoundDomainException('Faktur Jual asal tidak ditemukan.');
        }
        if ($parentInv->status === SalesInvoiceStatus::VOIDED) {
            throw new DomainException('Tidak dapat membuat klaim RMA dari Faktur Jual yang telah di-void.');
        }

        $today = now()->toDateString();
        $inWarranty = $parentInv->items->contains(
            fn ($item) => $item->warranty_expires_at !== null && $item->warranty_expires_at->toDateString() >= $today
        );

        $brandId = null;
        $deviceId = null;
        $deviceModel = 'Perangkat RMA';
        $serialNumber = null;

        if ($parentInv->ticket_id) {
            $origTicket = ServiceTicket::query()->find($parentInv->ticket_id);
            if ($origTicket) {
                $brandId = $origTicket->brand_id;
                $deviceId = $origTicket->device_id;
                $deviceModel = $origTicket->device_model;
                $serialNumber = $origTicket->serial_number;
            }
        }
        if (! $brandId) {
            $fallback = MasterBrand::query()->first();
            if (! $fallback) {
                throw new DomainException('Master merk belum tersedia untuk membuat tiket RMA.');
            }
            $brandId = $fallback->id;
        }

        return DB::transaction(function () use ($parentInv, $inWarranty, $brandId, $deviceId, $deviceModel, $serialNumber, $complaint, $physicalConditionNotes, $actor): ServiceTicket {
            $rmaTicket = ServiceTicket::query()->create([
                'ticket_number' => $this->codes->ticketNumber(),
                'public_qr_token' => $this->codes->publicQrToken(),
                'unit_qr_code' => $this->codes->unitQrCode(),
                'receipt_qr_code' => $this->codes->receiptQrCode(),
                'ticket_type' => TicketType::GARANSI_RMA,
                'parent_sales_invoice_id' => $parentInv->id,
                'is_under_warranty' => $inWarranty,
                'customer_id' => $parentInv->customer_id,
                'received_by_id' => $actor->id,
                'technician_id' => null,
                'device_id' => $deviceId,
                'brand_id' => $brandId,
                'device_model' => $deviceModel,
                'serial_number' => $serialNumber,
                'initial_complaint' => $complaint,
                'physical_condition_notes' => $physicalConditionNotes,
                'status' => TicketStatus::MASUK,
                'estimated_service_fee' => Money::ZERO,
                'estimated_part_cost' => Money::ZERO,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $this->recordStatusHistory($rmaTicket, null, TicketStatus::MASUK, $actor, "Klaim Garansi (RMA) dari {$parentInv->invoice_number}");
            $this->audit->log($actor, 'TICKET_RMA_CREATED', 'service_tickets', $rmaTicket->id, afterData: [
                'parent_invoice' => $parentInv->invoice_number,
                'is_under_warranty' => $inWarranty,
            ]);

            return $rmaTicket;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listStatusHistory(string $ticketId): array
    {
        $ticket = $this->getTicketOrFail($ticketId);
        $rows = TicketStatusHistory::query()
            ->with('changedBy')
            ->where('ticket_id', $ticket->id)
            ->orderBy('changed_at')
            ->get();

        return $rows->map(fn (TicketStatusHistory $row) => [
            'id' => $row->id,
            'ticket_id' => $row->ticket_id,
            'from_status' => $row->from_status,
            'to_status' => $row->to_status->value,
            'to_status_label' => $row->to_status->portalLabel(),
            'changed_by_name' => $row->changedBy?->full_name ?? 'Sistem',
            'notes' => $row->notes,
            'changed_at' => $row->changed_at?->toIso8601String(),
        ])->all();
    }

    /**
     * Portal publik tanpa login: sembunyikan nama teknisi, HPP, & samarkan nomor HP.
     *
     * @return array<string, mixed>
     */
    public function getPublicTracking(string $publicQrToken): array
    {
        $ticket = ServiceTicket::query()
            ->with(['customer', 'brand'])
            ->where('public_qr_token', $publicQrToken)
            ->first();

        if (! $ticket) {
            throw new NotFoundDomainException('Tiket pelacakan tidak ditemukan.');
        }

        $estService = Money::normalize($ticket->estimated_service_fee);
        $estPart = Money::normalize($ticket->estimated_part_cost);
        $estTotal = Money::add($estService, $estPart);

        $dpPaidTotal = Money::normalize(
            DownPaymentNote::query()
                ->where('ticket_id', $ticket->id)
                ->whereIn('status', [DPStatus::ACTIVE->value, DPStatus::APPLIED->value])
                ->sum('amount')
        );

        $approvedParts = TicketPartUsage::query()
            ->with('item')
            ->where('ticket_id', $ticket->id)
            ->whereIn('usage_status', [
                PartUsageStatus::RESERVED->value,
                PartUsageStatus::INSTALLED->value,
                PartUsageStatus::INVOICED->value,
            ])
            ->orderBy('created_at')
            ->get()
            ->map(fn (TicketPartUsage $u) => [
                'name' => $u->item?->standardized_name ?? '-',
                'quantity' => (int) $u->quantity,
                'sell_price' => Money::normalize($u->unit_sell_price),
            ])->all();

        $statusHistory = TicketStatusHistory::query()
            ->where('ticket_id', $ticket->id)
            ->orderBy('changed_at')
            ->get()
            ->map(fn (TicketStatusHistory $row) => [
                'status_code' => $row->to_status->value,
                'status_label' => $row->to_status->portalLabel(),
                'notes' => $row->notes,
                'changed_at' => $row->changed_at?->toIso8601String(),
            ])->all();

        return [
            'ticket_number' => $ticket->ticket_number,
            'ticket_type' => $ticket->ticket_type->value,
            'device_brand' => $ticket->brand?->name ?? '-',
            'device_model' => $ticket->device_model,
            'masked_phone' => QRCodeService::maskPhone($ticket->customer?->phone ?? ''),
            'status_code' => $ticket->status->value,
            'status_label' => $ticket->status->portalLabel(),
            'initial_complaint' => $ticket->initial_complaint,
            'accessories_included' => $ticket->accessories_included,
            'estimated_duration' => $ticket->estimated_duration,
            'estimated_due_at' => $ticket->estimated_due_at?->toIso8601String(),
            'estimated_service_fee' => $estService,
            'estimated_part_cost' => $estPart,
            'estimated_total' => Money::isPositive($estTotal) ? $estTotal : null,
            'dp_paid_total' => $dpPaidTotal,
            'approved_parts' => $approvedParts,
            'status_history' => $statusHistory,
            'is_under_warranty' => (bool) $ticket->is_under_warranty,
            'created_at' => $ticket->created_at?->toIso8601String(),
            'updated_at' => $ticket->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{ticket_number: string, customer_phone: string, whatsapp_url: string, message: string}
     */
    public function buildWhatsAppLink(string $ticketId): array
    {
        $ticket = ServiceTicket::query()->with('customer')->find($ticketId);
        if (! $ticket) {
            throw new NotFoundDomainException('Tiket servis tidak ditemukan.');
        }

        $phone = preg_replace('/[\s+\-]/', '', trim($ticket->customer?->phone ?? '')) ?? '';
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        $trackUrl = $this->qr->buildPublicTrackingUrl($ticket->public_qr_token);
        $message = sprintf(
            'Halo %s, pembaruan tiket servis SynchTech #%s (%s): status *%s*. Pantau progres di: %s',
            $ticket->customer?->full_name ?? 'Pelanggan',
            $ticket->ticket_number,
            $ticket->device_model,
            $ticket->status->portalLabel(),
            $trackUrl,
        );

        return [
            'ticket_number' => $ticket->ticket_number,
            'customer_phone' => $ticket->customer?->phone ?? '',
            'whatsapp_url' => 'https://wa.me/'.$phone.'?text='.rawurlencode($message),
            'message' => $message,
        ];
    }
}
