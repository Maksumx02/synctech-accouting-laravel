<?php

namespace App\Services;

use App\Enums\SyncStatus;
use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\CategoryParameterDefinition;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\DailyClosingLog;
use App\Models\DownPaymentNote;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\PaymentSplit;
use App\Models\PayrollRecord;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\RecurringExpenseSchedule;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\ServiceTicket;
use App\Models\SparepartUnitQR;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\Supplier;
use App\Models\SyncWatermark;
use App\Models\TicketPartRequest;
use App\Models\TicketPartUsage;
use App\Models\TicketStatusHistory;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * InternalSyncService — Sinkronisasi 2-arah idempoten parent-before-child (PC <-> Gateway).
 */
class InternalSyncService
{
    /**
     * Urutan sinkronisasi ketat parent-before-child untuk menjaga referential integrity.
     *
     * @var array<string, class-string<Model>>
     */
    public const SYNC_MODEL_MAP = [
        'users' => User::class,
        'master_brands' => MasterBrand::class,
        'master_device_types' => MasterDeviceType::class,
        'master_categories' => MasterCategory::class,
        'category_parameter_definitions' => CategoryParameterDefinition::class,
        'customers' => Customer::class,
        'suppliers' => Supplier::class,
        'chart_of_accounts' => ChartOfAccount::class,
        'items' => Item::class,
        'customer_devices' => CustomerDevice::class,
        'service_tickets' => ServiceTicket::class,
        'ticket_status_histories' => TicketStatusHistory::class,
        'purchase_orders' => PurchaseOrder::class,
        'purchase_order_items' => PurchaseOrderItem::class,
        'journal_entries' => JournalEntry::class,
        'journal_lines' => JournalLine::class,
        'accounting_periods' => AccountingPeriod::class,
        'payroll_records' => PayrollRecord::class,
        'purchase_invoices' => PurchaseInvoice::class,
        'purchase_invoice_items' => PurchaseInvoiceItem::class,
        'purchase_payments' => PurchasePayment::class,
        'purchase_returns' => PurchaseReturn::class,
        'purchase_return_items' => PurchaseReturnItem::class,
        'sparepart_unit_qrs' => SparepartUnitQR::class,
        'ticket_part_requests' => TicketPartRequest::class,
        'ticket_part_usages' => TicketPartUsage::class,
        'stock_movements' => StockMovement::class,
        'stock_opnames' => StockOpname::class,
        'stock_opname_lines' => StockOpnameLine::class,
        'sales_invoices' => SalesInvoice::class,
        'sales_invoice_items' => SalesInvoiceItem::class,
        'sales_returns' => SalesReturn::class,
        'sales_return_items' => SalesReturnItem::class,
        'down_payment_notes' => DownPaymentNote::class,
        'payment_splits' => PaymentSplit::class,
        'recurring_expense_schedules' => RecurringExpenseSchedule::class,
        'daily_closing_logs' => DailyClosingLog::class,
        'audit_logs' => AuditLog::class,
    ];

    public const APPEND_ONLY_TABLES = [
        'audit_logs',
        'stock_movements',
        'ticket_status_histories',
    ];

    /**
     * @return array{records: list<array{table: string, id: string, data: array<string, mixed>}>, record_ids: list<string>}
     */
    public function getPendingRecords(int $limitPerTable = 200): array
    {
        $records = [];
        $recordIds = [];

        foreach (self::SYNC_MODEL_MAP as $table => $modelClass) {
            $rows = DB::table($table)
                ->where('sync_status', SyncStatus::PENDING->value)
                ->limit($limitPerTable)
                ->get();

            foreach ($rows as $row) {
                $arr = (array) $row;
                $id = (string) $arr['id'];
                $records[] = [
                    'table' => $table,
                    'id' => $id,
                    'data' => $arr,
                ];
                $recordIds[] = "{$table}:{$id}";
            }
        }

        return [
            'records' => $records,
            'record_ids' => $recordIds,
        ];
    }

    public function updateWatermark(
        string $peerNode,
        string $direction,
        string $status = 'OK',
        ?string $error = null,
    ): SyncWatermark {
        $peer = strtoupper(trim($peerNode)) ?: 'GATEWAY';
        $now = now();
        $data = [
            'last_status' => $status,
            'last_error' => $error,
            'last_synced_timestamp' => $this->getLastTimestamp() ?? $now,
        ];
        if (strtolower($direction) === 'push') {
            $data['last_push_at'] = $now;
        } elseif (strtolower($direction) === 'pull') {
            $data['last_pull_at'] = $now;
        }

        return SyncWatermark::query()->updateOrCreate(
            ['peer_node' => $peer],
            $data,
        );
    }

    /**
     * @param  list<array{table: string, id: string, data: array<string, mixed>}>  $records
     * @return array{applied: int, skipped: int, errors: list<string>}
     */
    public function applyRecords(array $records, ?string $peerNode = null): array
    {
        $applied = 0;
        $skipped = 0;
        $errors = [];
        $now = now()->toDateTimeString();

        foreach ($records as $env) {
            $table = $env['table'] ?? '';
            $id = (string) ($env['id'] ?? '');
            $data = $env['data'] ?? [];

            if (! isset(self::SYNC_MODEL_MAP[$table]) || $id === '') {
                $errors[] = "Tabel tidak dikenal atau ID kosong: {$table}";

                continue;
            }

            try {
                $existing = DB::table($table)->where('id', $id)->exists();
                if ($existing && in_array($table, self::APPEND_ONLY_TABLES, true)) {
                    $skipped++;

                    continue;
                }

                $columns = Schema::getColumnListing($table);
                $filtered = [];
                foreach ($columns as $col) {
                    if (array_key_exists($col, $data)) {
                        $filtered[$col] = is_array($data[$col]) ? json_encode($data[$col]) : $data[$col];
                    }
                }
                $filtered['sync_status'] = SyncStatus::SYNCED->value;
                $filtered['synced_at'] = $now;

                if (! $existing) {
                    $filtered['id'] = $id;
                    DB::table($table)->insert($filtered);
                } else {
                    unset($filtered['id']);
                    DB::table($table)->where('id', $id)->update($filtered);
                }
                $applied++;
            } catch (Throwable $e) {
                $errors[] = "{$table}:{$id} -> ".$e->getMessage();
            }
        }

        if ($peerNode !== null) {
            $this->updateWatermark(
                peerNode: $peerNode,
                direction: 'pull',
                status: empty($errors) ? 'OK' : 'PARTIAL',
                error: empty($errors) ? null : implode('; ', array_slice($errors, 0, 3)),
            );
        }

        return [
            'applied' => $applied,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<string>  $ids
     */
    public function markSynced(array $ids, ?string $peerNode = null): int
    {
        $now = now()->toDateTimeString();
        $marked = 0;

        foreach ($ids as $item) {
            if (! str_contains($item, ':')) {
                continue;
            }
            [$table, $id] = explode(':', $item, 2);
            if (! isset(self::SYNC_MODEL_MAP[$table])) {
                continue;
            }
            $updated = DB::table($table)
                ->where('id', $id)
                ->where('sync_status', '!=', SyncStatus::SYNCED->value)
                ->update([
                    'sync_status' => SyncStatus::SYNCED->value,
                    'synced_at' => $now,
                ]);
            $marked += $updated;
        }

        if ($peerNode !== null) {
            $this->updateWatermark(peerNode: $peerNode, direction: 'push', status: 'OK');
        }

        return $marked;
    }

    public function getLastTimestamp(): ?Carbon
    {
        $latest = null;

        foreach (array_keys(self::SYNC_MODEL_MAP) as $table) {
            $tsCol = Schema::hasColumn($table, 'updated_at') ? 'updated_at' : 'created_at';
            $raw = DB::table($table)->max($tsCol);
            if ($raw) {
                $parsed = Carbon::parse($raw);
                if ($latest === null || $parsed->greaterThan($latest)) {
                    $latest = $parsed;
                }
            }
        }

        return $latest;
    }

    /**
     * @return array{records: list<array{table: string, id: string, data: array<string, mixed>}>, record_ids: list<string>, latest_timestamp: string|null}
     */
    public function getDeltaSince(?CarbonInterface $since = null, int $limitPerTable = 200): array
    {
        $records = [];
        $recordIds = [];
        $latest = null;

        foreach (array_keys(self::SYNC_MODEL_MAP) as $table) {
            $tsCol = Schema::hasColumn($table, 'updated_at') ? 'updated_at' : 'created_at';
            $query = DB::table($table)->orderBy($tsCol)->limit($limitPerTable);
            if ($since !== null) {
                $query->where($tsCol, '>', $since->toDateTimeString());
            }

            foreach ($query->get() as $row) {
                $arr = (array) $row;
                $id = (string) $arr['id'];
                $records[] = [
                    'table' => $table,
                    'id' => $id,
                    'data' => $arr,
                ];
                $recordIds[] = "{$table}:{$id}";

                if (! empty($arr[$tsCol])) {
                    $ts = Carbon::parse($arr[$tsCol]);
                    if ($latest === null || $ts->greaterThan($latest)) {
                        $latest = $ts;
                    }
                }
            }
        }

        return [
            'records' => $records,
            'record_ids' => $recordIds,
            'latest_timestamp' => $latest?->toIso8601String(),
        ];
    }
}
