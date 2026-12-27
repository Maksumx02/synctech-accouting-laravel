<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\DocumentStatus;
use App\Enums\DPStatus;
use App\Enums\ItemEntityType;
use App\Enums\JournalReferenceType;
use App\Enums\NormalBalance;
use App\Enums\PartCostBearer;
use App\Enums\PartRequestStatus;
use App\Enums\PartUsageStatus;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseInvoiceType;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesItemType;
use App\Enums\SparepartQRStatus;
use App\Enums\StockMovementType;
use App\Enums\SyncStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Exceptions\ConflictException;
use App\Exceptions\DomainException;
use App\Exceptions\NotFoundDomainException;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\DownPaymentNote;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\PaymentSplit;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseOrder;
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
use App\Models\Supplier;
use App\Models\TicketPartRequest;
use App\Models\TicketPartUsage;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * TransactionService — Pembelian Multi-Item (Ongkir Proporsional HPP / Beban Operasional),
 * Nota DP, Checkout Auto-Potong DP, Split Payment / Piutang Korporat, Pelunasan AR/AP,
 * Void/Retur & Pengingat Beban Rutin H-3.
 */
class TransactionService
{
    public function __construct(
        private readonly AccountingLedgerService $ledger = new AccountingLedgerService(),
        private readonly InventoryService $inventory = new InventoryService(),
        private readonly AuditService $audit = new AuditService(),
        private readonly DocumentCodeGenerator $codes = new DocumentCodeGenerator(),
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPurchaseInvoice(array $data, User $actor): PurchaseInvoice
    {
        $invoiceType = $data['invoice_type'] instanceof PurchaseInvoiceType
            ? $data['invoice_type']
            : PurchaseInvoiceType::from((string) $data['invoice_type']);
        $paymentMethod = $data['payment_method'] instanceof PaymentMethod
            ? $data['payment_method']
            : PaymentMethod::from((string) $data['payment_method']);

        $invDate = ! empty($data['invoice_date'])
            ? Carbon::parse($data['invoice_date'])->toDateString()
            : now()->toDateString();

        $creditAcct = $this->ledger->resolvePaymentAccount($paymentMethod, $data['account_id'] ?? null);

        $rawItems = $data['items'] ?? [];
        if (empty($rawItems)) {
            throw new DomainException('Faktur Pembelian minimal harus memuat 1 item.');
        }

        return DB::transaction(function () use ($data, $invoiceType, $paymentMethod, $invDate, $creditAcct, $rawItems, $actor): PurchaseInvoice {
            $node = config('synchtech.node_origin', 'PC');
            $resolvedItems = [];
            $lineSubtotals = [];
            $quantities = [];
            $subtotal = Money::ZERO;

            foreach ($rawItems as $line) {
                $item = Item::query()->find($line['item_id'] ?? null);
                if (! $item) {
                    throw new NotFoundDomainException('Item pembelian tidak ditemukan.');
                }
                if ($invoiceType === PurchaseInvoiceType::SPAREPART_INVENTORY && $item->entity_type !== ItemEntityType::BARANG_DAGANG) {
                    throw new DomainException("Faktur Beli Sparepart hanya boleh memuat BARANG_DAGANG (item '{$item->standardized_name}').");
                }
                if ($invoiceType === PurchaseInvoiceType::OPERATIONAL_EXPENSE && $item->entity_type !== ItemEntityType::BARANG_OPERASIONAL) {
                    throw new DomainException("Faktur Beli Operasional hanya boleh memuat BARANG_OPERASIONAL (item '{$item->standardized_name}').");
                }

                $qty = max(1, (int) ($line['quantity'] ?? 1));
                $unitPrice = Money::normalize($line['unit_price'] ?? 0);
                $lineSub = Money::mul($unitPrice, (string) $qty);

                $resolvedItems[] = [
                    'item' => $item,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'description' => ! empty($line['description']) ? (string) $line['description'] : $item->standardized_name,
                    'expense_account_id' => $line['expense_account_id'] ?? null,
                ];
                $lineSubtotals[] = $lineSub;
                $quantities[] = $qty;
                $subtotal = Money::add($subtotal, $lineSub);
            }

            $discount = Money::normalize($data['discount_amount'] ?? 0);
            if (Money::compare($discount, $subtotal) > 0) {
                throw new DomainException('Diskon pembelian tidak boleh melebihi subtotal barang.');
            }
            $netSubtotal = Money::sub($subtotal, $discount);
            $shipping = Money::normalize($data['shipping_cost'] ?? 0);
            $discAllocations = InventoryService::allocateShippingProportionally($lineSubtotals, $quantities, $discount);
            $allocations = InventoryService::allocateShippingProportionally($lineSubtotals, $quantities, $shipping);
            $invOrExpTotal = Money::add($netSubtotal, $shipping);

            $isPkp = ! empty($data['is_pkp']);
            $taxRate = $isPkp ? '11.00' : '0.00';
            $taxAmount = $isPkp
                ? Money::normalize(round(((float) $netSubtotal) * 0.11, 2))
                : Money::ZERO;
            $totalAmount = Money::add($invOrExpTotal, $taxAmount);

            $supplier = ! empty($data['supplier_id']) ? Supplier::query()->find($data['supplier_id']) : null;
            $termsDays = 0;
            $dueDate = null;
            if ($paymentMethod === PaymentMethod::CREDIT_AP) {
                $termsDays = array_key_exists('payment_terms_days', $data) && $data['payment_terms_days'] !== '' && $data['payment_terms_days'] !== null
                    ? max(0, (int) $data['payment_terms_days'])
                    : max(0, (int) ($supplier?->default_payment_terms_days ?? 14));
                $dueDate = ! empty($data['due_date'])
                    ? Carbon::parse($data['due_date'])->toDateString()
                    : Carbon::parse($invDate)->addDays($termsDays)->toDateString();
            }

            $paidNowAmount = Money::ZERO;
            $payableAmount = Money::ZERO;
            $paidNowAcct = null;
            $paymentStatus = 'PAID';

            if ($paymentMethod === PaymentMethod::CREDIT_AP) {
                $paidNowAmount = Money::min($totalAmount, Money::normalize($data['paid_now_amount'] ?? 0));
                $payableAmount = Money::sub($totalAmount, $paidNowAmount);
                if (Money::isPositive($paidNowAmount)) {
                    $paidNowMethod = PaymentMethod::tryFrom((string) ($data['paid_now_method'] ?? 'CASH')) ?? PaymentMethod::CASH;
                    if ($paidNowMethod === PaymentMethod::CREDIT_AP || $paidNowMethod === PaymentMethod::RECEIVABLE_AR) {
                        $paidNowMethod = PaymentMethod::CASH;
                    }
                    $paidNowAcct = $this->ledger->resolvePaymentAccount($paidNowMethod, $data['paid_now_account_id'] ?? null);
                }
                if (Money::isZero($payableAmount)) {
                    $paymentStatus = 'PAID';
                } elseif (Money::isPositive($paidNowAmount)) {
                    $paymentStatus = 'PARTIAL';
                } else {
                    $paymentStatus = 'UNPAID';
                }
            } else {
                $paidNowAmount = $totalAmount;
                $payableAmount = Money::ZERO;
                $paymentStatus = 'PAID';
            }

            $invNo = ! empty($data['invoice_number'])
                ? trim((string) $data['invoice_number'])
                : $this->codes->purchaseInvoiceNumber();

            if (PurchaseInvoice::query()->where('invoice_number', $invNo)->exists()) {
                throw new ConflictException("Nomor Faktur Pembelian '{$invNo}' sudah digunakan.");
            }

            $inv = PurchaseInvoice::query()->create([
                'invoice_number' => $invNo,
                'supplier_invoice_ref' => $data['supplier_invoice_ref'] ?? null,
                'invoice_type' => $invoiceType,
                'supplier_id' => $supplier?->id,
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'invoice_date' => $invDate,
                'payment_method' => $paymentMethod,
                'payment_terms_days' => $termsDays,
                'due_date' => $dueDate,
                'credit_account_id' => $creditAcct->id,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'shipping_cost' => $shipping,
                'is_pkp' => $isPkp,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'paid_amount' => $paidNowAmount,
                'payable_amount' => $payableAmount,
                'payment_status' => $paymentStatus,
                'status' => DocumentStatus::POSTED,
                'notes' => $data['notes'] ?? null,
                'created_by_id' => $actor->id,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $expenseDebits = [];
            $linkedPoQrs = collect();
            if (! empty($data['purchase_order_id'])) {
                $linkedPoQrs = SparepartUnitQR::query()
                    ->where('purchase_order_id', $data['purchase_order_id'])
                    ->where('status', SparepartQRStatus::ORDERED->value)
                    ->get();
            }

            foreach ($resolvedItems as $idx => $entry) {
                /** @var Item $item */
                $item = $entry['item'];
                $qty = $entry['quantity'];
                $allocDisc = $discAllocations[$idx];
                $allocShip = $allocations[$idx];
                $lineNetBeforeShip = Money::sub($lineSubtotals[$idx], $allocDisc);
                $lineTotal = Money::add($lineNetBeforeShip, $allocShip);
                $effUnitHpp = Money::div($lineTotal, (string) $qty);

                $expAcctFinal = null;
                if ($invoiceType === PurchaseInvoiceType::OPERATIONAL_EXPENSE) {
                    $targetExpId = $entry['expense_account_id'] ?? $item->default_expense_account_id;
                    $expAcct = $targetExpId
                        ? ChartOfAccount::query()->find($targetExpId)
                        : $this->ledger->getAccountByCode('6-101');
                    if (! $expAcct) {
                        throw new NotFoundDomainException('Akun beban operasional tidak ditemukan.');
                    }
                    $expenseDebits[] = [
                        'account' => $expAcct,
                        'amount' => $lineTotal,
                        'memo' => "{$entry['description']} ({$inv->invoice_number})",
                    ];
                    $expAcctFinal = $expAcct->id;
                }

                $invItem = PurchaseInvoiceItem::query()->create([
                    'purchase_invoice_id' => $inv->id,
                    'item_id' => $item->id,
                    'description' => $entry['description'],
                    'quantity' => $qty,
                    'unit_price' => $entry['unit_price'],
                    'allocated_shipping' => $allocShip,
                    'effective_unit_hpp' => $invoiceType === PurchaseInvoiceType::SPAREPART_INVENTORY ? $effUnitHpp : Money::ZERO,
                    'line_total' => $lineTotal,
                    'expense_account_id' => $expAcctFinal,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);

                if ($invoiceType === PurchaseInvoiceType::SPAREPART_INVENTORY) {
                    $oldQty = (int) $item->stock_on_hand;
                    $oldVal = Money::mul($item->hpp_average, (string) $oldQty);
                    $newAvg = Money::div(Money::add($oldVal, $lineTotal), (string) ($oldQty + $qty));
                    $item->update([
                        'hpp_average' => $newAvg,
                        'sync_status' => SyncStatus::PENDING->value,
                    ]);

                    $this->inventory->recordStockMovement(
                        item: $item,
                        movementType: StockMovementType::PURCHASE_IN,
                        qtyDelta: $qty,
                        reservedDelta: 0,
                        unitCostHpp: $effUnitHpp,
                        referenceType: 'PURCHASE_INVOICE',
                        referenceId: $inv->id,
                        createdBy: $actor,
                        notes: "Penerimaan {$inv->invoice_number}",
                    );

                    $assigned = 0;
                    foreach ($linkedPoQrs as $key => $qr) {
                        if ($assigned >= $qty) {
                            break;
                        }
                        if ($qr->item_id === $item->id) {
                            $qr->update([
                                'purchase_invoice_item_id' => $invItem->id,
                                'unit_hpp' => $effUnitHpp,
                                'status' => SparepartQRStatus::AVAILABLE,
                                'sync_status' => SyncStatus::PENDING->value,
                            ]);
                            $linkedPoQrs->forget($key);
                            $assigned++;
                        }
                    }

                    for ($i = 0; $i < ($qty - $assigned); $i++) {
                        SparepartUnitQR::query()->create([
                            'qr_code' => $this->codes->partQrCode(),
                            'item_id' => $item->id,
                            'purchase_order_id' => $data['purchase_order_id'] ?? null,
                            'purchase_invoice_item_id' => $invItem->id,
                            'unit_hpp' => $effUnitHpp,
                            'status' => SparepartQRStatus::AVAILABLE,
                            'node_origin' => $node,
                            'sync_status' => SyncStatus::PENDING->value,
                        ]);
                    }
                }
            }

            $isSplitAp = $paymentMethod === PaymentMethod::CREDIT_AP
                && $paidNowAcct !== null
                && Money::isPositive($paidNowAmount)
                && Money::isPositive($payableAmount);
            $effectiveCreditAcct = ($paymentMethod === PaymentMethod::CREDIT_AP && Money::isZero($payableAmount) && $paidNowAcct)
                ? $paidNowAcct
                : ($isSplitAp ? $paidNowAcct : $creditAcct);

            $journal = $invoiceType === PurchaseInvoiceType::SPAREPART_INVENTORY
                ? $this->ledger->postPurchaseSparepart(
                    invoiceId: $inv->id,
                    invoiceNumber: $inv->invoice_number,
                    totalInventoryCost: $invOrExpTotal,
                    creditAccount: $effectiveCreditAcct,
                    actor: $actor,
                    entryDate: $invDate,
                    taxAmount: $taxAmount,
                    payableAccount: $isSplitAp ? $creditAcct : null,
                    paidNowAmount: $isSplitAp ? $paidNowAmount : 0,
                    payableAmount: $isSplitAp ? $payableAmount : 0,
                )
                : $this->ledger->postPurchaseOperational(
                    invoiceId: $inv->id,
                    invoiceNumber: $inv->invoice_number,
                    expenseDebits: $expenseDebits,
                    creditAccount: $effectiveCreditAcct,
                    actor: $actor,
                    entryDate: $invDate,
                    taxAmount: $taxAmount,
                    payableAccount: $isSplitAp ? $creditAcct : null,
                    paidNowAmount: $isSplitAp ? $paidNowAmount : 0,
                    payableAmount: $isSplitAp ? $payableAmount : 0,
                );

            $inv->update(['journal_entry_id' => $journal->id]);

            if (Money::isPositive($paidNowAmount)) {
                $initialMethod = $paymentMethod === PaymentMethod::CREDIT_AP
                    ? (PaymentMethod::tryFrom((string) ($data['paid_now_method'] ?? 'CASH')) ?? PaymentMethod::CASH)
                    : $paymentMethod;
                if ($initialMethod === PaymentMethod::CREDIT_AP || $initialMethod === PaymentMethod::RECEIVABLE_AR) {
                    $initialMethod = PaymentMethod::CASH;
                }
                PurchasePayment::query()->create([
                    'purchase_invoice_id' => $inv->id,
                    'payment_method' => $initialMethod,
                    'account_id' => $effectiveCreditAcct->id,
                    'amount' => $paidNowAmount,
                    'reference_number' => $data['payment_reference'] ?? ($data['supplier_invoice_ref'] ?? null),
                    'paid_at' => now(),
                    'paid_by_id' => $actor->id,
                    'journal_entry_id' => $journal->id,
                    'notes' => $isSplitAp ? "DP awal faktur {$inv->invoice_number}" : "Pembayaran awal faktur {$inv->invoice_number}",
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            if (! empty($data['purchase_order_id'])) {
                PurchaseOrder::query()->whereKey($data['purchase_order_id'])->update([
                    'status' => PurchaseOrderStatus::RECEIVED->value,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);

                $linkedReqs = TicketPartRequest::query()
                    ->where('purchase_order_id', $data['purchase_order_id'])
                    ->get();

                foreach ($linkedReqs as $linkedReq) {
                    $linkedReq->update([
                        'status' => PartRequestStatus::RECEIVED->value,
                        'sync_status' => SyncStatus::PENDING->value,
                    ]);

                    $linkedTicket = ServiceTicket::query()->find($linkedReq->ticket_id);
                    if (
                        $linkedTicket
                        && $linkedTicket->unit_left_at_shop
                        && $linkedTicket->status === TicketStatus::MENUNGGU_PART
                        && $linkedTicket->technician_id === null
                    ) {
                        $linkedTicket->update([
                            'status' => TicketStatus::MASUK->value,
                            'sync_status' => SyncStatus::PENDING->value,
                        ]);
                        TicketStatusHistory::query()->create([
                            'ticket_id' => $linkedTicket->id,
                            'from_status' => TicketStatus::MENUNGGU_PART->value,
                            'to_status' => TicketStatus::MASUK->value,
                            'changed_by_id' => $actor->id,
                            'notes' => 'Part PO telah tiba di toko, siap dikerjakan teknisi',
                            'changed_at' => now(),
                            'node_origin' => $node,
                            'sync_status' => SyncStatus::PENDING->value,
                        ]);
                    }
                }
            }

            return $inv->fresh(['items', 'journalEntry']);
        });
    }

    /**
     * Pembayaran hutang supplier (AP) yang terikat langsung ke 1 faktur pembelian.
     *
     * @param  array<string, mixed>  $data
     */
    public function payPurchaseInvoice(string $purchaseInvoiceId, array $data, User $actor): PurchaseInvoice
    {
        $inv = PurchaseInvoice::query()->with('supplier')->find($purchaseInvoiceId);
        if (! $inv) {
            throw new NotFoundDomainException('Faktur Pembelian tidak ditemukan.');
        }
        if ($inv->status === DocumentStatus::VOIDED) {
            throw new DomainException('Faktur Pembelian sudah di-void.');
        }
        $remaining = Money::normalize($inv->payable_amount);
        if (! Money::isPositive($remaining)) {
            throw new DomainException("Faktur {$inv->invoice_number} sudah lunas.");
        }

        $amt = Money::normalize($data['amount'] ?? 0);
        if (! Money::isPositive($amt)) {
            throw new DomainException('Nominal pembayaran hutang harus lebih dari Rp 0.');
        }
        if (Money::compare($amt, $remaining) > 0) {
            throw new DomainException("Nominal bayar ({$amt}) melebihi sisa hutang faktur ({$remaining}).");
        }

        $method = $data['payment_method'] instanceof PaymentMethod
            ? $data['payment_method']
            : PaymentMethod::from((string) ($data['payment_method'] ?? 'CASH'));
        if ($method === PaymentMethod::CREDIT_AP || $method === PaymentMethod::RECEIVABLE_AR) {
            throw new DomainException('Metode pelunasan hutang harus Kas, Transfer Bank, atau QRIS.');
        }

        return DB::transaction(function () use ($inv, $amt, $remaining, $method, $data, $actor): PurchaseInvoice {
            $apAcct = $this->ledger->getAccountByCode('2-101');
            $cashAcct = $this->ledger->resolvePaymentAccount($method, $data['account_id'] ?? null);
            $supplierName = $inv->supplier?->name ?? 'Supplier';
            $notes = trim((string) ($data['notes'] ?? ''));
            $desc = "Pembayaran Hutang {$inv->invoice_number} ({$supplierName})".($notes !== '' ? " — {$notes}" : '');

            $journal = $this->ledger->createBalancedJournal(
                entryDate: now()->toDateString(),
                description: $desc,
                referenceType: JournalReferenceType::AP_PAYMENT,
                referenceId: $inv->id,
                lines: [
                    ['account' => $apAcct, 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => "Pelunasan AP {$inv->invoice_number}"],
                    ['account' => $cashAcct, 'debit' => Money::ZERO, 'credit' => $amt, 'memo' => "{$method->value} {$inv->invoice_number}"],
                ],
                createdBy: $actor,
            );

            PurchasePayment::query()->create([
                'purchase_invoice_id' => $inv->id,
                'payment_method' => $method,
                'account_id' => $cashAcct->id,
                'amount' => $amt,
                'reference_number' => ! empty($data['reference_number']) ? trim((string) $data['reference_number']) : null,
                'paid_at' => now(),
                'paid_by_id' => $actor->id,
                'journal_entry_id' => $journal->id,
                'notes' => $notes !== '' ? $notes : null,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $newPaid = Money::add($inv->paid_amount, $amt);
            $newPayable = Money::sub($remaining, $amt);
            $newStatus = Money::isZero($newPayable) ? 'PAID' : 'PARTIAL';

            $inv->update([
                'paid_amount' => $newPaid,
                'payable_amount' => $newPayable,
                'payment_status' => $newStatus,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $this->audit->log($actor, 'AP_INVOICE_PAYMENT', 'purchase_invoices', $inv->id, afterData: [
                'invoice_number' => $inv->invoice_number,
                'paid_now' => $amt,
                'payable_remaining' => $newPayable,
                'payment_status' => $newStatus,
            ]);

            return $inv->fresh(['supplier', 'items', 'payments']);
        });
    }

    public function voidPurchaseInvoice(string $invoiceId, string $reason, User $actor): PurchaseInvoice
    {
        $inv = PurchaseInvoice::query()->with('items')->find($invoiceId);
        if (! $inv) {
            throw new NotFoundDomainException('Faktur Beli tidak ditemukan.');
        }
        if ($inv->status === DocumentStatus::VOIDED) {
            throw new ConflictException('Faktur Beli sudah di-void.');
        }
        if (trim($reason) === '') {
            throw new DomainException('Alasan void faktur pembelian wajib diisi.');
        }

        return DB::transaction(function () use ($inv, $reason, $actor): PurchaseInvoice {
            if ($inv->invoice_type === PurchaseInvoiceType::SPAREPART_INVENTORY) {
                foreach ($inv->items as $line) {
                    $item = Item::query()->find($line->item_id);
                    if ($item) {
                        $this->inventory->recordStockMovement(
                            item: $item,
                            movementType: StockMovementType::VOID_RESTORE,
                            qtyDelta: -((int) $line->quantity),
                            reservedDelta: 0,
                            unitCostHpp: $line->effective_unit_hpp,
                            referenceType: 'VOID_PURCHASE_INVOICE',
                            referenceId: $inv->id,
                            createdBy: $actor,
                            notes: "Void Faktur Beli {$inv->invoice_number}: {$reason}",
                        );
                    }
                }
            }

            $reversal = $inv->journal_entry_id
                ? $this->ledger->postReversalEntry($inv->journal_entry_id, $actor, $reason, $inv->id)
                : null;

            $inv->update([
                'status' => DocumentStatus::VOIDED,
                'payment_status' => 'VOIDED',
                'payable_amount' => Money::ZERO,
                'void_reason' => trim($reason),
                'voided_by_id' => $actor->id,
                'voided_at' => now(),
                'void_journal_entry_id' => $reversal?->id,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $this->audit->log($actor, 'PURCHASE_INVOICE_VOIDED', 'purchase_invoices', $inv->id, reason: $reason, afterData: [
                'invoice_number' => $inv->invoice_number,
            ]);

            return $inv->fresh(['items', 'voidJournalEntry']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDownPayment(array $data, User $actor): DownPaymentNote
    {
        $ticket = ServiceTicket::query()->find($data['ticket_id'] ?? null);
        if (! $ticket) {
            throw new NotFoundDomainException('Tiket servis tidak ditemukan.');
        }
        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
            throw new DomainException('Tidak dapat menerima DP pada tiket yang sudah lunas/batal.');
        }

        $method = $data['payment_method'] instanceof PaymentMethod
            ? $data['payment_method']
            : PaymentMethod::from((string) $data['payment_method']);
        $cashAcct = $this->ledger->resolvePaymentAccount($method, $data['account_id'] ?? null);
        $amount = Money::normalize($data['amount'] ?? 0);
        if (! Money::isPositive($amount)) {
            throw new DomainException('Nominal DP harus lebih dari Rp 0.');
        }

        $dpNo = ! empty($data['dp_number']) ? trim((string) $data['dp_number']) : $this->codes->dpNumber();
        if (DownPaymentNote::query()->where('dp_number', $dpNo)->exists()) {
            throw new ConflictException("Nomor Nota DP '{$dpNo}' sudah digunakan.");
        }

        return DB::transaction(function () use ($ticket, $method, $cashAcct, $amount, $dpNo, $actor): DownPaymentNote {
            $dp = DownPaymentNote::query()->create([
                'dp_number' => $dpNo,
                'ticket_id' => $ticket->id,
                'customer_id' => $ticket->customer_id,
                'amount' => $amount,
                'payment_method' => $method,
                'cash_account_id' => $cashAcct->id,
                'status' => DPStatus::ACTIVE,
                'created_by_id' => $actor->id,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $journal = $this->ledger->postNotaDp($dp->id, $dp->dp_number, $amount, $cashAcct, $actor);
            $dp->update(['journal_entry_id' => $journal->id]);

            return $dp->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function settleCancelledDp(string $dpId, array $data, User $actor): DownPaymentNote
    {
        $dp = DownPaymentNote::query()->find($dpId);
        if (! $dp) {
            throw new NotFoundDomainException('Nota DP tidak ditemukan.');
        }
        if ($dp->status !== DPStatus::ACTIVE) {
            throw new ConflictException("Nota DP berstatus '{$dp->status->value}' dan tidak dapat diselesaikan lagi.");
        }

        $ticket = ServiceTicket::query()->find($dp->ticket_id);
        if (! $ticket || $ticket->status !== TicketStatus::BATAL) {
            throw new DomainException('Penyelesaian Refund/Potong Biaya Cek hanya berlaku untuk tiket berstatus BATAL.');
        }

        $refund = Money::normalize($data['refund_amount'] ?? 0);
        $checkFee = Money::normalize($data['check_fee_amount'] ?? 0);
        if (Money::compare(Money::add($refund, $checkFee), $dp->amount) !== 0) {
            throw new DomainException("Total refund ({$refund}) + biaya cek ({$checkFee}) wajib tepat sama dengan nilai DP ({$dp->amount}).");
        }

        $method = $data['refund_method'] instanceof PaymentMethod
            ? $data['refund_method']
            : PaymentMethod::from((string) ($data['refund_method'] ?? PaymentMethod::CASH->value));
        $refundAcct = $this->ledger->resolvePaymentAccount($method, $data['account_id'] ?? null);

        return DB::transaction(function () use ($dp, $refund, $checkFee, $refundAcct, $data, $actor): DownPaymentNote {
            $journal = $this->ledger->postCancelDpSettlement($dp->id, $dp->dp_number, $dp->amount, $refund, $checkFee, $refundAcct, $actor);

            if (Money::isZero($checkFee)) {
                $status = DPStatus::REFUNDED_FULL;
            } elseif (Money::isZero($refund)) {
                $status = DPStatus::FORFEITED_CHECK_FEE;
            } else {
                $status = DPStatus::PARTIAL_CHECK_FEE;
            }

            $dp->update([
                'status' => $status,
                'refund_amount' => $refund,
                'check_fee_amount' => $checkFee,
                'settlement_notes' => $data['settlement_notes'] ?? null,
                'settled_at' => now(),
                'settlement_journal_entry_id' => $journal->id,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $this->audit->log($actor, 'DP_SETTLED_ON_CANCEL', 'down_payment_notes', $dp->id, reason: $data['settlement_notes'] ?? null, afterData: [
                'status' => $status->value,
                'refund_amount' => $refund,
                'check_fee_amount' => $checkFee,
            ]);

            return $dp->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function checkoutSalesInvoice(array $data, User $actor): SalesInvoice
    {
        return DB::transaction(function () use ($data, $actor): SalesInvoice {
            $node = config('synchtech.node_origin', 'PC');
            $ticket = null;

            if (! empty($data['ticket_id'])) {
                $ticket = ServiceTicket::query()->find($data['ticket_id']);
            } elseif (! empty($data['receipt_qr_code'])) {
                $ticket = ServiceTicket::query()->where('receipt_qr_code', trim((string) $data['receipt_qr_code']))->first();
                if (! $ticket) {
                    throw new NotFoundDomainException("QR Tanda Terima '{$data['receipt_qr_code']}' tidak ditemukan.");
                }
            }

            if ($ticket) {
                if ($ticket->status === TicketStatus::LUNAS) {
                    throw new ConflictException('Tiket sudah dilunasi sebelumnya.');
                }
                if ($ticket->status === TicketStatus::BATAL) {
                    throw new DomainException('Tiket berstatus BATAL tidak dapat diterbitkan Faktur Jual.');
                }
                $customer = Customer::query()->find($ticket->customer_id);
            } else {
                if (empty($data['customer_id'])) {
                    throw new DomainException('Wajib menyertakan ticket_id/receipt_qr_code atau customer_id.');
                }
                $customer = Customer::query()->find($data['customer_id']);
            }

            if (! $customer) {
                throw new NotFoundDomainException('Pelanggan tidak ditemukan.');
            }

            $linesData = [];
            $serviceSub = Money::ZERO;
            $partsSub = Money::ZERO;
            $checkSub = Money::ZERO;
            $totalHpp = Money::ZERO;
            $today = now()->toDateString();

            $effServiceFee = Money::normalize($data['service_fee'] ?? 0);
            if ($ticket && $ticket->is_under_warranty && $ticket->ticket_type === TicketType::GARANSI_RMA) {
                $effServiceFee = Money::ZERO;
            }
            if (Money::isPositive($effServiceFee)) {
                $serviceSub = Money::add($serviceSub, $effServiceFee);
                $linesData[] = [
                    'item_type' => SalesItemType::SERVICE_FEE,
                    'item_id' => null,
                    'ticket_part_usage_id' => null,
                    'description' => (string) ($data['service_description'] ?? 'Jasa Servis'),
                    'quantity' => 1,
                    'unit_price' => $effServiceFee,
                    'unit_hpp' => Money::ZERO,
                    'line_total' => $effServiceFee,
                    'warranty_days' => (int) ($data['service_warranty_days'] ?? 30),
                ];
            }

            if ($ticket) {
                $activeUsages = TicketPartUsage::query()
                    ->where('ticket_id', $ticket->id)
                    ->whereIn('usage_status', [PartUsageStatus::RESERVED->value, PartUsageStatus::INSTALLED->value])
                    ->get();

                foreach ($activeUsages as $usage) {
                    $item = Item::query()->findOrFail($usage->item_id);
                    $lt = Money::mul($usage->unit_sell_price, (string) $usage->quantity);
                    $hppLine = Money::mul($usage->unit_hpp_snapshot, (string) $usage->quantity);
                    $partsSub = Money::add($partsSub, $lt);
                    $totalHpp = Money::add($totalHpp, $hppLine);
                    $linesData[] = [
                        'item_type' => SalesItemType::SPAREPART,
                        'item_id' => $item->id,
                        'ticket_part_usage_id' => $usage->id,
                        'description' => $item->standardized_name,
                        'quantity' => (int) $usage->quantity,
                        'unit_price' => Money::normalize($usage->unit_sell_price),
                        'unit_hpp' => Money::normalize($usage->unit_hpp_snapshot),
                        'line_total' => $lt,
                        'warranty_days' => (int) $usage->warranty_days,
                        '_usage' => $usage,
                        '_item' => $item,
                    ];
                }
            }

            foreach ($data['extra_items'] ?? [] as $extra) {
                $itemType = $extra['item_type'] instanceof SalesItemType
                    ? $extra['item_type']
                    : SalesItemType::from((string) $extra['item_type']);
                $qty = max(1, (int) ($extra['quantity'] ?? 1));
                $unitPrice = Money::normalize($extra['unit_price'] ?? 0);
                $lt = Money::mul($unitPrice, (string) $qty);
                $uHpp = Money::ZERO;
                $itemObj = null;

                if ($itemType === SalesItemType::SPAREPART) {
                    if (empty($extra['item_id'])) {
                        throw new DomainException('Item sparepart ekstra wajib menyertakan item_id.');
                    }
                    $itemObj = Item::query()->find($extra['item_id']);
                    if (! $itemObj) {
                        throw new NotFoundDomainException('Item sparepart ekstra tidak ditemukan.');
                    }
                    $uHpp = Money::normalize($itemObj->hpp_average);
                    $totalHpp = Money::add($totalHpp, Money::mul($uHpp, (string) $qty));
                    $partsSub = Money::add($partsSub, $lt);
                } elseif ($itemType === SalesItemType::CHECK_FEE) {
                    $checkSub = Money::add($checkSub, $lt);
                } else {
                    $serviceSub = Money::add($serviceSub, $lt);
                }

                $linesData[] = [
                    'item_type' => $itemType,
                    'item_id' => $itemObj?->id,
                    'ticket_part_usage_id' => null,
                    'description' => (string) ($extra['description'] ?? $itemObj?->standardized_name ?? 'Item'),
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'unit_hpp' => $uHpp,
                    'line_total' => $lt,
                    'warranty_days' => (int) ($extra['warranty_days'] ?? 0),
                    '_item' => $itemObj,
                ];
            }

            $grossTotal = Money::add(Money::add($serviceSub, $partsSub), $checkSub);
            $discount = Money::normalize($data['discount_amount'] ?? 0);
            if (Money::compare($discount, $grossTotal) > 0) {
                throw new DomainException('Diskon tidak boleh melebihi total tagihan.');
            }
            $netBeforeTax = Money::sub($grossTotal, $discount);
            $isPkp = ! empty($data['is_pkp']);
            $taxRate = $isPkp ? '11.00' : '0.00';
            $taxAmount = $isPkp
                ? Money::normalize(round(((float) $netBeforeTax) * 0.11, 2))
                : Money::ZERO;
            $grandTotal = Money::add($netBeforeTax, $taxAmount);

            // Alokasi diskon deterministik: jasa -> sparepart -> jasa cek
            $remDisc = $discount;
            $svcDisc = Money::min($serviceSub, $remDisc);
            $serviceNet = Money::sub($serviceSub, $svcDisc);
            $remDisc = Money::sub($remDisc, $svcDisc);
            $partDisc = Money::min($partsSub, $remDisc);
            $partsNet = Money::sub($partsSub, $partDisc);
            $remDisc = Money::sub($remDisc, $partDisc);
            $checkNet = Money::sub($checkSub, $remDisc);

            $activeDps = collect();
            $dpAvailable = Money::ZERO;
            if ($ticket) {
                $activeDps = DownPaymentNote::query()
                    ->where('ticket_id', $ticket->id)
                    ->where('status', DPStatus::ACTIVE->value)
                    ->get();
                foreach ($activeDps as $dp) {
                    $dpAvailable = Money::add($dpAvailable, $dp->amount);
                }
            }

            if (Money::compare($dpAvailable, $grandTotal) > 0) {
                throw new DomainException("Saldo DP aktif ({$dpAvailable}) melebihi total tagihan ({$grandTotal}); selesaikan kelebihan refund DP terlebih dahulu.");
            }
            $dpDeducted = $dpAvailable;
            $netPayable = Money::sub($grandTotal, $dpDeducted);

            $splits = $data['payment_splits'] ?? [];
            $splitsTotal = Money::ZERO;
            $paidAmount = Money::ZERO;
            $receivableAmount = Money::ZERO;

            foreach ($splits as $split) {
                $method = $split['payment_method'] instanceof PaymentMethod
                    ? $split['payment_method']
                    : PaymentMethod::from((string) $split['payment_method']);
                $amt = Money::normalize($split['amount'] ?? 0);
                $splitsTotal = Money::add($splitsTotal, $amt);

                if ($method === PaymentMethod::RECEIVABLE_AR) {
                    if (! $customer->is_corporate) {
                        throw new DomainException('Pembayaran tempo / Piutang Usaha hanya diperbolehkan untuk pelanggan korporat terdaftar.');
                    }
                    $receivableAmount = Money::add($receivableAmount, $amt);
                } else {
                    $paidAmount = Money::add($paidAmount, $amt);
                }
            }

            if (Money::compare($splitsTotal, $netPayable) !== 0) {
                throw new DomainException("Total pembayaran split ({$splitsTotal}) wajib tepat sama dengan sisa tagihan ({$netPayable}).");
            }

            if (Money::isPositive($receivableAmount) && Money::isPositive($customer->credit_limit)) {
                $existingAr = Money::normalize(
                    SalesInvoice::query()
                        ->where('customer_id', $customer->id)
                        ->whereIn('status', [SalesInvoiceStatus::UNPAID->value, SalesInvoiceStatus::PARTIAL->value])
                        ->sum('receivable_amount')
                );
                if (Money::compare(Money::add($existingAr, $receivableAmount), $customer->credit_limit) > 0) {
                    throw new DomainException('Total piutang melampaui limit kredit pelanggan korporat.');
                }
            }

            if (Money::isZero($netPayable) || Money::isZero($receivableAmount)) {
                $invStatus = SalesInvoiceStatus::PAID;
            } elseif (Money::isPositive($paidAmount)) {
                $invStatus = SalesInvoiceStatus::PARTIAL;
            } else {
                $invStatus = SalesInvoiceStatus::UNPAID;
            }

            $salesNo = ! empty($data['invoice_number']) ? trim((string) $data['invoice_number']) : $this->codes->salesInvoiceNumber();
            if (SalesInvoice::query()->where('invoice_number', $salesNo)->exists()) {
                throw new ConflictException("Nomor Faktur Penjualan '{$salesNo}' sudah digunakan.");
            }

            $salesTermsDays = 0;
            $salesDueDate = null;
            if (Money::isPositive($receivableAmount)) {
                $salesTermsDays = array_key_exists('payment_terms_days', $data) && $data['payment_terms_days'] !== '' && $data['payment_terms_days'] !== null
                    ? max(0, (int) $data['payment_terms_days'])
                    : max(0, (int) ($customer->default_payment_terms_days ?? 0));
                $salesDueDate = ! empty($data['due_date'])
                    ? Carbon::parse($data['due_date'])->toDateString()
                    : ($salesTermsDays > 0 ? Carbon::parse($today)->addDays($salesTermsDays)->toDateString() : null);
            }

            $salesInv = SalesInvoice::query()->create([
                'invoice_number' => $salesNo,
                'ticket_id' => $ticket?->id,
                'customer_id' => $customer->id,
                'warranty_qr_code' => $this->codes->warrantyQrCode(),
                'service_subtotal' => $serviceSub,
                'parts_subtotal' => $partsSub,
                'discount_amount' => $discount,
                'is_pkp' => $isPkp,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'dp_deducted_amount' => $dpDeducted,
                'net_payable_amount' => $netPayable,
                'paid_amount' => $paidAmount,
                'receivable_amount' => $receivableAmount,
                'payment_terms_days' => $salesTermsDays,
                'due_date' => $salesDueDate,
                'total_hpp' => $totalHpp,
                'interruption_reason_snapshot' => ($ticket && $ticket->is_interrupted_finish) ? $ticket->interruption_reason : null,
                'status' => $invStatus,
                'created_by_id' => $actor->id,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            foreach ($linesData as $line) {
                $wDays = (int) $line['warranty_days'];
                $expiresAt = $wDays > 0 ? Carbon::parse($today)->addDays($wDays)->toDateString() : null;
                SalesInvoiceItem::query()->create([
                    'sales_invoice_id' => $salesInv->id,
                    'item_type' => $line['item_type'],
                    'item_id' => $line['item_id'],
                    'ticket_part_usage_id' => $line['ticket_part_usage_id'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'unit_hpp' => $line['unit_hpp'],
                    'line_total' => $line['line_total'],
                    'warranty_days' => $wDays,
                    'warranty_expires_at' => $expiresAt,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);

                /** @var TicketPartUsage|null $usageObj */
                $usageObj = $line['_usage'] ?? null;
                /** @var Item|null $itemObj */
                $itemObj = $line['_item'] ?? null;

                if ($usageObj && $itemObj) {
                    $this->inventory->recordStockMovement(
                        item: $itemObj,
                        movementType: StockMovementType::SALE_OUT,
                        qtyDelta: -((int) $usageObj->quantity),
                        reservedDelta: -((int) $usageObj->quantity),
                        unitCostHpp: $usageObj->unit_hpp_snapshot,
                        referenceType: 'SALES_INVOICE',
                        referenceId: $salesInv->id,
                        createdBy: $actor,
                        notes: "Terjual pada {$salesInv->invoice_number}",
                    );
                    $usageObj->update([
                        'usage_status' => PartUsageStatus::INVOICED,
                        'sync_status' => SyncStatus::PENDING->value,
                    ]);
                    if ($usageObj->sparepart_unit_qr_id) {
                        SparepartUnitQR::query()->whereKey($usageObj->sparepart_unit_qr_id)->update([
                            'status' => SparepartQRStatus::INSTALLED->value,
                            'sync_status' => SyncStatus::PENDING->value,
                        ]);
                    }
                } elseif ($itemObj) {
                    $this->inventory->recordStockMovement(
                        item: $itemObj,
                        movementType: StockMovementType::SALE_OUT,
                        qtyDelta: -((int) $line['quantity']),
                        reservedDelta: 0,
                        unitCostHpp: $line['unit_hpp'],
                        referenceType: 'SALES_INVOICE',
                        referenceId: $salesInv->id,
                        createdBy: $actor,
                        notes: "Penjualan langsung {$salesInv->invoice_number}",
                    );
                }
            }

            $now = now();
            $paymentDebits = [];
            foreach ($splits as $split) {
                $method = $split['payment_method'] instanceof PaymentMethod
                    ? $split['payment_method']
                    : PaymentMethod::from((string) $split['payment_method']);
                $acct = $this->ledger->resolvePaymentAccount($method, $split['account_id'] ?? null);
                $amt = Money::normalize($split['amount'] ?? 0);

                PaymentSplit::query()->create([
                    'sales_invoice_id' => $salesInv->id,
                    'payment_method' => $method,
                    'account_id' => $acct->id,
                    'amount' => $amt,
                    'reference_number' => $split['reference_number'] ?? null,
                    'paid_at' => $now,
                    'received_by_id' => $actor->id,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
                $paymentDebits[] = ['account' => $acct, 'amount' => $amt, 'memo' => "{$method->value} {$salesInv->invoice_number}"];
            }

            foreach ($activeDps as $dp) {
                $dp->update([
                    'status' => DPStatus::APPLIED,
                    'applied_invoice_id' => $salesInv->id,
                    'settled_at' => $now,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            if (Money::isPositive($grandTotal) || Money::isPositive($totalHpp)) {
                $hppDebits = [];
                foreach ($linesData as $line) {
                    $lineHpp = Money::mul($line['unit_hpp'], (string) $line['quantity']);
                    if (! Money::isPositive($lineHpp)) {
                        continue;
                    }
                    /** @var TicketPartUsage|null $usageObj */
                    $usageObj = $line['_usage'] ?? null;
                    $bearer = $usageObj?->cost_bearer ?? PartCostBearer::CUSTOMER;
                    if ($bearer === PartCostBearer::WARRANTY_SHOP) {
                        $acct = $this->ledger->ensureStandardAccount('5-102', 'Beban Garansi Servis (RMA)', AccountType::COGS, NormalBalance::DEBIT);
                        $memo = "Garansi RMA {$salesInv->invoice_number}: {$line['description']}";
                    } elseif ($bearer === PartCostBearer::SHOP_INTERNAL) {
                        $acct = $this->ledger->ensureStandardAccount('6-106', 'Beban Kerusakan & Selisih Servis', AccountType::EXPENSE, NormalBalance::DEBIT);
                        $memo = "Tanggungan toko {$salesInv->invoice_number}: {$line['description']}";
                    } elseif ($bearer === PartCostBearer::TECHNICIAN_DEDUCTION) {
                        $acct = $this->ledger->ensureStandardAccount('1-202', 'Piutang Karyawan (Potongan Part)', AccountType::ASSET, NormalBalance::DEBIT);
                        $techName = $ticket?->technician?->full_name ?? 'Teknisi';
                        $memo = "Potongan {$techName} ({$ticket?->ticket_number}): {$line['description']}";
                    } else {
                        $acct = $this->ledger->getAccountByCode('5-101');
                        $memo = "HPP {$salesInv->invoice_number}: {$line['description']}";
                    }
                    $hppDebits[] = ['account' => $acct, 'amount' => $lineHpp, 'memo' => $memo];
                }

                $journal = $this->ledger->postSalesInvoice(
                    invoiceId: $salesInv->id,
                    invoiceNumber: $salesInv->invoice_number,
                    paymentDebits: $paymentDebits,
                    dpDeducted: $dpDeducted,
                    serviceRevenue: $serviceNet,
                    partsRevenue: $partsNet,
                    checkFeeRevenue: $checkNet,
                    totalHpp: $totalHpp,
                    actor: $actor,
                    hppDebits: $hppDebits,
                    taxAmount: $taxAmount,
                );
                $salesInv->update(['journal_entry_id' => $journal->id]);
            }

            if ($ticket) {
                $oldStatus = $ticket->status;
                $ticket->update([
                    'status' => TicketStatus::LUNAS,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
                TicketStatusHistory::query()->create([
                    'ticket_id' => $ticket->id,
                    'from_status' => $oldStatus->value,
                    'to_status' => TicketStatus::LUNAS,
                    'changed_by_id' => $actor->id,
                    'notes' => "Lunas via Faktur {$salesInv->invoice_number}",
                    'changed_at' => $now,
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            return $salesInv->fresh(['items', 'paymentSplits', 'journalEntry']);
        });
    }

    public function voidSalesInvoice(string $invoiceId, string $reason, User $actor): SalesInvoice
    {
        $salesInv = SalesInvoice::query()->with('items')->find($invoiceId);
        if (! $salesInv) {
            throw new NotFoundDomainException('Faktur Jual tidak ditemukan.');
        }
        if ($salesInv->status === SalesInvoiceStatus::VOIDED) {
            throw new ConflictException('Faktur Jual sudah di-void.');
        }
        if (trim($reason) === '') {
            throw new DomainException('Alasan void faktur penjualan wajib diisi.');
        }

        return DB::transaction(function () use ($salesInv, $reason, $actor): SalesInvoice {
            foreach ($salesInv->items as $line) {
                if ($line->item_type === SalesItemType::SPAREPART && $line->item_id !== null) {
                    $item = Item::query()->find($line->item_id);
                    if ($item) {
                        $this->inventory->recordStockMovement(
                            item: $item,
                            movementType: StockMovementType::VOID_RESTORE,
                            qtyDelta: (int) $line->quantity,
                            reservedDelta: 0,
                            unitCostHpp: $line->unit_hpp,
                            referenceType: 'VOID_SALES_INVOICE',
                            referenceId: $salesInv->id,
                            createdBy: $actor,
                            notes: "Void Faktur Jual {$salesInv->invoice_number}: {$reason}",
                        );
                    }
                }
            }

            $reversal = $salesInv->journal_entry_id
                ? $this->ledger->postReversalEntry($salesInv->journal_entry_id, $actor, $reason, $salesInv->id)
                : null;

            $salesInv->update([
                'status' => SalesInvoiceStatus::VOIDED,
                'void_reason' => trim($reason),
                'voided_by_id' => $actor->id,
                'voided_at' => now(),
                'void_journal_entry_id' => $reversal?->id,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $this->audit->log($actor, 'SALES_INVOICE_VOIDED', 'sales_invoices', $salesInv->id, reason: $reason, afterData: [
                'invoice_number' => $salesInv->invoice_number,
            ]);

            return $salesInv->fresh(['items', 'voidJournalEntry']);
        });
    }

    /**
     * Pelunasan piutang usaha pelanggan (Debit Kas/Bank/QRIS, Kredit Piutang 1-201).
     */
    public function recordArPayment(
        string $salesInvoiceId,
        string|int|float $amount,
        PaymentMethod $method,
        User $actor,
        ?string $accountId = null,
        ?string $notes = null,
    ): JournalEntry {
        $inv = SalesInvoice::query()->find($salesInvoiceId);
        if (! $inv) {
            throw new NotFoundDomainException('Faktur Jual tidak ditemukan.');
        }
        if ($inv->status === SalesInvoiceStatus::VOIDED) {
            throw new DomainException('Faktur Jual sudah di-void.');
        }

        $amt = Money::normalize($amount);
        if (! Money::isPositive($amt) || Money::compare($amt, $inv->receivable_amount) > 0) {
            throw new DomainException("Nominal pelunasan ({$amt}) harus > 0 dan <= sisa piutang ({$inv->receivable_amount}).");
        }

        $cashAcct = $this->ledger->resolvePaymentAccount($method, $accountId);
        $arAcct = $this->ledger->getAccountByCode('1-201');

        return DB::transaction(function () use ($inv, $amt, $cashAcct, $arAcct, $method, $actor, $notes): JournalEntry {
            $entry = $this->ledger->createBalancedJournal(
                entryDate: now()->toDateString(),
                description: $notes ?: "Pelunasan Piutang {$inv->invoice_number}",
                referenceType: JournalReferenceType::AR_PAYMENT,
                referenceId: $inv->id,
                lines: [
                    ['account' => $cashAcct, 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => "Terima {$inv->invoice_number}"],
                    ['account' => $arAcct, 'debit' => Money::ZERO, 'credit' => $amt, 'memo' => "Lunas piutang {$inv->invoice_number}"],
                ],
                createdBy: $actor,
            );

            $newPaid = Money::add($inv->paid_amount, $amt);
            $newAr = Money::sub($inv->receivable_amount, $amt);
            $newStatus = Money::isZero($newAr) ? SalesInvoiceStatus::PAID : SalesInvoiceStatus::PARTIAL;

            $inv->update([
                'paid_amount' => $newPaid,
                'receivable_amount' => $newAr,
                'status' => $newStatus,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            PaymentSplit::query()->create([
                'sales_invoice_id' => $inv->id,
                'payment_method' => $method,
                'account_id' => $cashAcct->id,
                'amount' => $amt,
                'reference_number' => $entry->journal_number,
                'paid_at' => now(),
                'received_by_id' => $actor->id,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            return $entry;
        });
    }

    /**
     * Pelunasan hutang usaha supplier (Debit Hutang 2-101, Kredit Kas/Bank/QRIS).
     */
    public function recordApPayment(
        string $supplierId,
        string|int|float $amount,
        PaymentMethod $method,
        User $actor,
        ?string $accountId = null,
        ?string $notes = null,
    ): JournalEntry {
        $supplier = Supplier::query()->find($supplierId);
        if (! $supplier) {
            throw new NotFoundDomainException('Supplier tidak ditemukan.');
        }

        $amt = Money::normalize($amount);
        if (! Money::isPositive($amt)) {
            throw new DomainException('Nominal pembayaran hutang harus lebih dari Rp 0.');
        }

        $apAcct = $this->ledger->getAccountByCode('2-101');
        $cashAcct = $this->ledger->resolvePaymentAccount($method, $accountId);

        return $this->ledger->createBalancedJournal(
            entryDate: now()->toDateString(),
            description: $notes ?: "Pembayaran Hutang Supplier {$supplier->name}",
            referenceType: JournalReferenceType::AP_PAYMENT,
            referenceId: $supplier->id,
            lines: [
                ['account' => $apAcct, 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => "Bayar hutang {$supplier->supplier_code}"],
                ['account' => $cashAcct, 'debit' => Money::ZERO, 'credit' => $amt, 'memo' => "Keluar ke {$supplier->name}"],
            ],
            createdBy: $actor,
        );
    }

    /**
     * Daftar jadwal beban rutin bulanan yang masuk jendela pengingat H-3.
     *
     * @return list<array<string, mixed>>
     */
    public function listDueRecurringExpenses(?CarbonInterface $now = null): array
    {
        $ref = $now ? Carbon::instance($now) : now();
        $period = $ref->format('Y-m');
        $schedules = RecurringExpenseSchedule::query()
            ->with(['item', 'expenseAccount'])
            ->where('is_active', true)
            ->orderBy('due_day_of_month')
            ->get();

        $due = [];
        foreach ($schedules as $s) {
            if ($s->last_paid_period === $period) {
                continue;
            }
            $dueDate = Carbon::create($ref->year, $ref->month, min((int) $s->due_day_of_month, $ref->daysInMonth));
            $daysUntil = (int) $ref->copy()->startOfDay()->diffInDays($dueDate->copy()->startOfDay(), false);

            if ($daysUntil <= (int) $s->reminder_days_before) {
                $due[] = [
                    'id' => $s->id,
                    'name' => $s->name,
                    'due_date' => $dueDate->toDateString(),
                    'days_until_due' => $daysUntil,
                    'estimated_amount' => Money::normalize($s->estimated_amount),
                    'account_code' => $s->expenseAccount?->code,
                    'account_name' => $s->expenseAccount?->name,
                ];
            }
        }

        return $due;
    }

    /**
     * Retur Penjualan Parsial (Nota Kredit): kembalikan stok, catat jurnal 4-104 (+ 2-104 PPN Keluaran bila PKP).
     *
     * @param  array<string, mixed>  $data
     */
    public function createSalesReturn(string $salesInvoiceId, array $data, User $actor): SalesReturn
    {
        $invoice = SalesInvoice::query()->with(['items', 'customer'])->find($salesInvoiceId);
        if (! $invoice) {
            throw new NotFoundDomainException('Faktur Penjualan tidak ditemukan.');
        }
        if ($invoice->status === SalesInvoiceStatus::VOIDED) {
            throw new DomainException('Faktur Penjualan sudah di-void.');
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new DomainException('Alasan retur penjualan wajib diisi.');
        }
        $rawItems = array_values(array_filter($data['items'] ?? [], fn ($r) => (int) ($r['quantity'] ?? 0) > 0));
        if (empty($rawItems)) {
            throw new DomainException('Pilih minimal 1 barang dengan jumlah retur > 0.');
        }

        $refundMethod = strtoupper(trim((string) ($data['refund_method'] ?? 'CASH')));
        if (! in_array($refundMethod, ['CASH', 'BANK_TRANSFER', 'QRIS', 'REDUCE_AR'], true)) {
            throw new DomainException("Metode refund retur penjualan '{$refundMethod}' tidak valid.");
        }

        return DB::transaction(function () use ($invoice, $reason, $rawItems, $refundMethod, $data, $actor): SalesReturn {
            $node = config('synchtech.node_origin', 'PC');
            $returnDate = ! empty($data['return_date']) ? Carbon::parse($data['return_date'])->toDateString() : now()->toDateString();

            $existingReturned = SalesReturnItem::query()
                ->whereHas('salesReturn', fn ($q) => $q->where('sales_invoice_id', $invoice->id))
                ->selectRaw('sales_invoice_item_id, SUM(quantity) as qty_sum')
                ->groupBy('sales_invoice_item_id')
                ->pluck('qty_sum', 'sales_invoice_item_id');

            $subtotal = Money::ZERO;
            $hppTotal = Money::ZERO;
            $resolved = [];

            foreach ($rawItems as $line) {
                $invItem = $invoice->items->firstWhere('id', $line['sales_invoice_item_id'] ?? null);
                if (! $invItem) {
                    throw new NotFoundDomainException('Baris item faktur penjualan tidak ditemukan.');
                }
                $qty = (int) $line['quantity'];
                $already = (int) ($existingReturned[$invItem->id] ?? 0);
                $maxQty = (int) $invItem->quantity - $already;
                if ($qty <= 0 || $qty > $maxQty) {
                    throw new DomainException("Qty retur untuk '{$invItem->description}' melebihi sisa yang dapat diretur ({$maxQty}).");
                }
                $lt = Money::mul($invItem->unit_price, (string) $qty);
                $hppLine = Money::mul($invItem->unit_hpp, (string) $qty);
                $subtotal = Money::add($subtotal, $lt);
                $hppTotal = Money::add($hppTotal, $hppLine);
                $resolved[] = ['invItem' => $invItem, 'qty' => $qty, 'lineTotal' => $lt, 'hppLine' => $hppLine];
            }

            $taxAmount = $invoice->is_pkp
                ? Money::normalize(round(((float) $subtotal) * 0.11, 2))
                : Money::ZERO;
            $totalAmount = Money::add($subtotal, $taxAmount);

            if ($refundMethod === 'REDUCE_AR') {
                $remainingAr = Money::normalize($invoice->receivable_amount);
                if (Money::compare($totalAmount, $remainingAr) > 0) {
                    throw new DomainException("Total retur ({$totalAmount}) melebihi sisa piutang faktur ({$remainingAr}).");
                }
                $creditAcct = $this->ledger->getAccountByCode('1-201');
                $refundAcctId = $creditAcct->id;
            } else {
                $creditAcct = $this->ledger->resolvePaymentAccount(PaymentMethod::from($refundMethod), $data['refund_account_id'] ?? null);
                $refundAcctId = $creditAcct->id;
            }

            $ret = SalesReturn::query()->create([
                'return_number' => $this->codes->salesReturnNumber(),
                'sales_invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'return_date' => $returnDate,
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'refund_method' => $refundMethod,
                'refund_account_id' => $refundAcctId,
                'reason' => $reason,
                'status' => 'POSTED',
                'created_by_id' => $actor->id,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            foreach ($resolved as $row) {
                /** @var SalesInvoiceItem $invItem */
                $invItem = $row['invItem'];
                SalesReturnItem::query()->create([
                    'sales_return_id' => $ret->id,
                    'sales_invoice_item_id' => $invItem->id,
                    'item_id' => $invItem->item_id,
                    'description' => $invItem->description,
                    'quantity' => $row['qty'],
                    'unit_price' => $invItem->unit_price,
                    'unit_hpp' => $invItem->unit_hpp,
                    'line_total' => $row['lineTotal'],
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);

                if ($invItem->item_id && $invItem->item_type === SalesItemType::SPAREPART) {
                    $item = Item::query()->find($invItem->item_id);
                    if ($item) {
                        $this->inventory->recordStockMovement(
                            item: $item,
                            movementType: StockMovementType::SALES_RETURN_IN,
                            qtyDelta: $row['qty'],
                            reservedDelta: 0,
                            unitCostHpp: $invItem->unit_hpp,
                            referenceType: 'SALES_RETURN',
                            referenceId: $ret->id,
                            createdBy: $actor,
                            notes: "Retur Jual {$ret->return_number} ({$invoice->invoice_number})",
                        );
                    }
                }
            }

            $retSalesAcct = $this->ledger->ensureStandardAccount('4-104', 'Retur & Potongan Penjualan', AccountType::REVENUE, NormalBalance::DEBIT);
            $lines = [
                ['account' => $retSalesAcct, 'debit' => $subtotal, 'credit' => Money::ZERO, 'memo' => "Retur {$ret->return_number}"],
            ];
            if (Money::isPositive($taxAmount)) {
                $ppnOutAcct = $this->ledger->ensureStandardAccount('2-104', 'PPN Keluaran (PKP)', AccountType::LIABILITY, NormalBalance::CREDIT);
                $lines[] = ['account' => $ppnOutAcct, 'debit' => $taxAmount, 'credit' => Money::ZERO, 'memo' => "Koreksi PPN Keluaran {$ret->return_number}"];
            }
            $lines[] = ['account' => $creditAcct, 'debit' => Money::ZERO, 'credit' => $totalAmount, 'memo' => "Refund {$refundMethod} {$ret->return_number}"];

            if (Money::isPositive($hppTotal)) {
                $lines[] = ['account' => $this->ledger->getAccountByCode('1-301'), 'debit' => $hppTotal, 'credit' => Money::ZERO, 'memo' => "Stok masuk retur {$ret->return_number}"];
                $lines[] = ['account' => $this->ledger->getAccountByCode('5-101'), 'debit' => Money::ZERO, 'credit' => $hppTotal, 'memo' => "Pembalikan HPP {$ret->return_number}"];
            }

            $journal = $this->ledger->createBalancedJournal(
                entryDate: $returnDate,
                description: "Retur Penjualan {$ret->return_number} ({$invoice->invoice_number}): {$reason}",
                referenceType: JournalReferenceType::SALES_RETURN,
                referenceId: $ret->id,
                lines: $lines,
                createdBy: $actor,
            );
            $ret->update(['journal_entry_id' => $journal->id]);

            if ($refundMethod === 'REDUCE_AR') {
                $newAr = Money::sub($invoice->receivable_amount, $totalAmount);
                $newStatus = Money::isZero($newAr) ? SalesInvoiceStatus::PAID : SalesInvoiceStatus::PARTIAL;
                $invoice->update([
                    'receivable_amount' => $newAr,
                    'status' => $newStatus,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            $this->audit->log($actor, 'SALES_RETURN_POSTED', 'sales_returns', $ret->id, reason: $reason, afterData: [
                'return_number' => $ret->return_number,
                'invoice_number' => $invoice->invoice_number,
                'total_amount' => $totalAmount,
                'refund_method' => $refundMethod,
            ]);

            return $ret->fresh(['items', 'journalEntry', 'customer', 'salesInvoice']);
        });
    }

    /**
     * Retur Pembelian Parsial (Nota Debit): kurangi stok, catat jurnal 2-101/Kas vs 1-301 (+ 1-401 PPN bila PKP).
     *
     * @param  array<string, mixed>  $data
     */
    public function createPurchaseReturn(string $purchaseInvoiceId, array $data, User $actor): PurchaseReturn
    {
        $invoice = PurchaseInvoice::query()->with(['items', 'supplier'])->find($purchaseInvoiceId);
        if (! $invoice) {
            throw new NotFoundDomainException('Faktur Pembelian tidak ditemukan.');
        }
        if ($invoice->status === DocumentStatus::VOIDED) {
            throw new DomainException('Faktur Pembelian sudah di-void.');
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new DomainException('Alasan retur pembelian wajib diisi.');
        }
        $rawItems = array_values(array_filter($data['items'] ?? [], fn ($r) => (int) ($r['quantity'] ?? 0) > 0));
        if (empty($rawItems)) {
            throw new DomainException('Pilih minimal 1 barang dengan jumlah retur > 0.');
        }

        $refundMethod = strtoupper(trim((string) ($data['refund_method'] ?? 'REDUCE_AP')));
        if (! in_array($refundMethod, ['CASH', 'BANK_TRANSFER', 'QRIS', 'REDUCE_AP'], true)) {
            throw new DomainException("Metode penyelesaian retur pembelian '{$refundMethod}' tidak valid.");
        }

        return DB::transaction(function () use ($invoice, $reason, $rawItems, $refundMethod, $data, $actor): PurchaseReturn {
            $node = config('synchtech.node_origin', 'PC');
            $returnDate = ! empty($data['return_date']) ? Carbon::parse($data['return_date'])->toDateString() : now()->toDateString();

            $existingReturned = PurchaseReturnItem::query()
                ->whereHas('purchaseReturn', fn ($q) => $q->where('purchase_invoice_id', $invoice->id))
                ->selectRaw('purchase_invoice_item_id, SUM(quantity) as qty_sum')
                ->groupBy('purchase_invoice_item_id')
                ->pluck('qty_sum', 'purchase_invoice_item_id');

            $subtotal = Money::ZERO;
            $resolved = [];

            foreach ($rawItems as $line) {
                $invItem = $invoice->items->firstWhere('id', $line['purchase_invoice_item_id'] ?? null);
                if (! $invItem) {
                    throw new NotFoundDomainException('Baris item faktur pembelian tidak ditemukan.');
                }
                $qty = (int) $line['quantity'];
                $already = (int) ($existingReturned[$invItem->id] ?? 0);
                $maxQty = (int) $invItem->quantity - $already;
                if ($qty <= 0 || $qty > $maxQty) {
                    throw new DomainException("Qty retur untuk '{$invItem->description}' melebihi sisa yang dapat diretur ({$maxQty}).");
                }
                $item = Item::query()->findOrFail($invItem->item_id);
                if ($invoice->invoice_type === PurchaseInvoiceType::SPAREPART_INVENTORY && $qty > (int) $item->stock_on_hand) {
                    throw new DomainException("Stok tersedia '{$item->standardized_name}' ({$item->stock_on_hand}) kurang dari qty retur ({$qty}).");
                }
                $unitCost = Money::isPositive($invItem->effective_unit_hpp)
                    ? Money::normalize($invItem->effective_unit_hpp)
                    : Money::normalize($invItem->unit_price);
                $lt = Money::mul($unitCost, (string) $qty);
                $subtotal = Money::add($subtotal, $lt);
                $resolved[] = ['invItem' => $invItem, 'item' => $item, 'qty' => $qty, 'unitCost' => $unitCost, 'lineTotal' => $lt];
            }

            $taxAmount = $invoice->is_pkp
                ? Money::normalize(round(((float) $subtotal) * 0.11, 2))
                : Money::ZERO;
            $totalAmount = Money::add($subtotal, $taxAmount);

            if ($refundMethod === 'REDUCE_AP') {
                $remainingAp = Money::normalize($invoice->payable_amount);
                if (Money::compare($totalAmount, $remainingAp) > 0) {
                    throw new DomainException("Total retur ({$totalAmount}) melebihi sisa hutang faktur ({$remainingAp}).");
                }
                $debitAcct = $this->ledger->getAccountByCode('2-101');
                $refundAcctId = $debitAcct->id;
            } else {
                $debitAcct = $this->ledger->resolvePaymentAccount(PaymentMethod::from($refundMethod), $data['refund_account_id'] ?? null);
                $refundAcctId = $debitAcct->id;
            }

            $ret = PurchaseReturn::query()->create([
                'return_number' => $this->codes->purchaseReturnNumber(),
                'purchase_invoice_id' => $invoice->id,
                'supplier_id' => $invoice->supplier_id,
                'return_date' => $returnDate,
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'refund_method' => $refundMethod,
                'refund_account_id' => $refundAcctId,
                'reason' => $reason,
                'status' => 'POSTED',
                'created_by_id' => $actor->id,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            $lines = [
                ['account' => $debitAcct, 'debit' => $totalAmount, 'credit' => Money::ZERO, 'memo' => "Retur Beli {$ret->return_number}"],
            ];

            foreach ($resolved as $row) {
                /** @var PurchaseInvoiceItem $invItem */
                $invItem = $row['invItem'];
                /** @var Item $item */
                $item = $row['item'];
                PurchaseReturnItem::query()->create([
                    'purchase_return_id' => $ret->id,
                    'purchase_invoice_item_id' => $invItem->id,
                    'item_id' => $item->id,
                    'description' => $invItem->description,
                    'quantity' => $row['qty'],
                    'unit_cost' => $row['unitCost'],
                    'line_total' => $row['lineTotal'],
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);

                if ($invoice->invoice_type === PurchaseInvoiceType::SPAREPART_INVENTORY) {
                    $this->inventory->recordStockMovement(
                        item: $item,
                        movementType: StockMovementType::PURCHASE_RETURN_OUT,
                        qtyDelta: -$row['qty'],
                        reservedDelta: 0,
                        unitCostHpp: $row['unitCost'],
                        referenceType: 'PURCHASE_RETURN',
                        referenceId: $ret->id,
                        createdBy: $actor,
                        notes: "Retur Beli {$ret->return_number} ({$invoice->invoice_number})",
                    );
                } else {
                    $expAcct = $invItem->expense_account_id
                        ? ChartOfAccount::query()->find($invItem->expense_account_id)
                        : $this->ledger->getAccountByCode('6-101');
                    $lines[] = ['account' => $expAcct, 'debit' => Money::ZERO, 'credit' => $row['lineTotal'], 'memo' => "Retur beban {$ret->return_number}"];
                }
            }

            if ($invoice->invoice_type === PurchaseInvoiceType::SPAREPART_INVENTORY) {
                $lines[] = ['account' => $this->ledger->getAccountByCode('1-301'), 'debit' => Money::ZERO, 'credit' => $subtotal, 'memo' => "Stok keluar retur {$ret->return_number}"];
            }
            if (Money::isPositive($taxAmount)) {
                $ppnInAcct = $this->ledger->ensureStandardAccount('1-401', 'PPN Masukan', AccountType::ASSET, NormalBalance::DEBIT);
                $lines[] = ['account' => $ppnInAcct, 'debit' => Money::ZERO, 'credit' => $taxAmount, 'memo' => "Koreksi PPN Masukan {$ret->return_number}"];
            }

            $journal = $this->ledger->createBalancedJournal(
                entryDate: $returnDate,
                description: "Retur Pembelian {$ret->return_number} ({$invoice->invoice_number}): {$reason}",
                referenceType: JournalReferenceType::PURCHASE_RETURN,
                referenceId: $ret->id,
                lines: $lines,
                createdBy: $actor,
            );
            $ret->update(['journal_entry_id' => $journal->id]);

            if ($refundMethod === 'REDUCE_AP') {
                $newAp = Money::sub($invoice->payable_amount, $totalAmount);
                $newStatus = Money::isZero($newAp) ? 'PAID' : (Money::isPositive($invoice->paid_amount) ? 'PARTIAL' : 'UNPAID');
                $invoice->update([
                    'payable_amount' => $newAp,
                    'payment_status' => $newStatus,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            $this->audit->log($actor, 'PURCHASE_RETURN_POSTED', 'purchase_returns', $ret->id, reason: $reason, afterData: [
                'return_number' => $ret->return_number,
                'invoice_number' => $invoice->invoice_number,
                'total_amount' => $totalAmount,
                'refund_method' => $refundMethod,
            ]);

            return $ret->fresh(['items', 'journalEntry', 'supplier', 'purchaseInvoice']);
        });
    }
}
