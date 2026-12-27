<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Index & FK fixes on existing tables
        Schema::table('ticket_part_requests', function (Blueprint $table) {
            $table->index('supplier_id', 'idx_ticket_part_requests_supplier_id');
        });

        // 2. PKP columns on sales_invoices (symmetry with purchase_invoices)
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->boolean('is_pkp')->default(false)->after('discount_amount');
            $table->decimal('tax_rate', 5, 2)->default(0.00)->after('is_pkp');
            $table->decimal('tax_amount', 15, 2)->default(0.00)->after('tax_rate');
        });

        // 3. purchase_payments (symmetry with payment_splits)
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('purchase_invoice_id')->index();
            $table->string('payment_method', 20);
            $table->uuid('account_id');
            $table->decimal('amount', 15, 2);
            $table->string('reference_number', 80)->nullable();
            $table->timestamp('paid_at')->index();
            $table->uuid('paid_by_id');
            $table->uuid('journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('purchase_invoice_id')->references('id')->on('purchase_invoices')->cascadeOnDelete();
            $table->foreign('account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
            $table->foreign('paid_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
        });

        // Backfill existing paid / partially-paid purchase_invoices into purchase_payments
        $existingPi = DB::table('purchase_invoices')
            ->where('status', '!=', 'VOIDED')
            ->where('paid_amount', '>', 0)
            ->get();

        foreach ($existingPi as $pi) {
            $fallbackCashAcct = DB::table('chart_of_accounts')->where('code', '1-101')->value('id');
            $acctId = $pi->credit_account_id;
            $isCashOrBank = (bool) DB::table('chart_of_accounts')->where('id', $acctId)->value('is_cash_or_bank');
            if (! $isCashOrBank && $fallbackCashAcct) {
                $acctId = $fallbackCashAcct;
            }
            $method = ($pi->payment_method === 'CREDIT_AP') ? 'CASH' : ($pi->payment_method ?: 'CASH');

            DB::table('purchase_payments')->insert([
                'id' => (string) Str::uuid(),
                'purchase_invoice_id' => $pi->id,
                'payment_method' => $method,
                'account_id' => $acctId,
                'amount' => $pi->paid_amount,
                'reference_number' => $pi->supplier_invoice_ref,
                'paid_at' => $pi->created_at ?? now(),
                'paid_by_id' => $pi->created_by_id,
                'journal_entry_id' => $pi->journal_entry_id,
                'notes' => 'Backfill pembayaran awal faktur ' . $pi->invoice_number,
                'node_origin' => $pi->node_origin ?? 'PC',
                'sync_status' => 'SYNCED',
                'created_at' => $pi->created_at ?? now(),
                'updated_at' => $pi->updated_at ?? now(),
            ]);
        }

        // 4. sales_returns & sales_return_items
        Schema::create('sales_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('return_number', 48)->unique();
            $table->uuid('sales_invoice_id')->index();
            $table->uuid('customer_id')->index();
            $table->date('return_date')->index();
            $table->decimal('subtotal', 15, 2)->default(0.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            $table->decimal('total_amount', 15, 2)->default(0.00);
            $table->string('refund_method', 20);
            $table->uuid('refund_account_id')->nullable();
            $table->text('reason');
            $table->string('status', 16)->default('POSTED')->index();
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('sales_invoice_id')->references('id')->on('sales_invoices')->restrictOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('refund_account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('sales_return_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sales_return_id')->index();
            $table->uuid('sales_invoice_item_id')->nullable();
            $table->uuid('item_id')->nullable();
            $table->string('description', 255);
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('unit_hpp', 15, 2)->default(0.00);
            $table->decimal('line_total', 15, 2);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('sales_return_id')->references('id')->on('sales_returns')->cascadeOnDelete();
            $table->foreign('sales_invoice_item_id')->references('id')->on('sales_invoice_items')->restrictOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
        });

        // 5. purchase_returns & purchase_return_items
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('return_number', 48)->unique();
            $table->uuid('purchase_invoice_id')->index();
            $table->uuid('supplier_id')->nullable()->index();
            $table->date('return_date')->index();
            $table->decimal('subtotal', 15, 2)->default(0.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            $table->decimal('total_amount', 15, 2)->default(0.00);
            $table->string('refund_method', 20);
            $table->uuid('refund_account_id')->nullable();
            $table->text('reason');
            $table->string('status', 16)->default('POSTED')->index();
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('purchase_invoice_id')->references('id')->on('purchase_invoices')->restrictOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('refund_account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('purchase_return_id')->index();
            $table->uuid('purchase_invoice_item_id')->nullable();
            $table->uuid('item_id');
            $table->string('description', 255);
            $table->integer('quantity')->default(1);
            $table->decimal('unit_cost', 15, 2);
            $table->decimal('line_total', 15, 2);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('purchase_return_id')->references('id')->on('purchase_returns')->cascadeOnDelete();
            $table->foreign('purchase_invoice_item_id')->references('id')->on('purchase_invoice_items')->restrictOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
        });

        // 6. accounting_periods (monthly closing lock)
        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('period_ym', 7)->unique();
            $table->boolean('is_closed')->default(false)->index();
            $table->uuid('closed_by_id')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->uuid('reopened_by_id')->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->uuid('closing_journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('closed_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reopened_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('closing_journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
        });

        // 7. payroll_records (structured payroll linked to users & 1-202 deductions)
        Schema::create('payroll_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('payroll_number', 48)->unique();
            $table->uuid('user_id')->nullable()->index();
            $table->string('recipient_name', 120);
            $table->string('category', 20)->index();
            $table->string('period_ym', 7)->nullable()->index();
            $table->string('period_label', 60)->nullable();
            $table->decimal('gross_amount', 15, 2);
            $table->decimal('deduction_amount', 15, 2)->default(0.00);
            $table->decimal('net_amount', 15, 2);
            $table->uuid('account_id');
            $table->uuid('journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->index();
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('ticket_part_usages', function (Blueprint $table) {
            $table->uuid('deducted_payroll_record_id')->nullable()->after('cost_bearer');
            $table->index('deducted_payroll_record_id', 'idx_tpu_deducted_payroll_id');
        });

        // Explicit FK constraints for MySQL / MariaDB / PostgreSQL (SQLite cannot alter add FK)
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('ticket_part_requests', function (Blueprint $table) {
                $table->foreign('supplier_id', 'fk_tpr_supplier_id')
                    ->references('id')->on('suppliers')->nullOnDelete();
            });
            Schema::table('chart_of_accounts', function (Blueprint $table) {
                $table->foreign('parent_id', 'fk_coa_parent_id')
                    ->references('id')->on('chart_of_accounts')->restrictOnDelete();
            });
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->foreign('reversed_entry_id', 'fk_je_reversed_entry_id')
                    ->references('id')->on('journal_entries')->restrictOnDelete();
            });
            Schema::table('ticket_part_usages', function (Blueprint $table) {
                $table->foreign('deducted_payroll_record_id', 'fk_tpu_deducted_payroll_id')
                    ->references('id')->on('payroll_records')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('ticket_part_usages', function (Blueprint $table) {
                $table->dropForeign('fk_tpu_deducted_payroll_id');
            });
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropForeign('fk_je_reversed_entry_id');
            });
            Schema::table('chart_of_accounts', function (Blueprint $table) {
                $table->dropForeign('fk_coa_parent_id');
            });
            Schema::table('ticket_part_requests', function (Blueprint $table) {
                $table->dropForeign('fk_tpr_supplier_id');
            });
        }

        Schema::table('ticket_part_usages', function (Blueprint $table) {
            $table->dropIndex('idx_tpu_deducted_payroll_id');
            $table->dropColumn('deducted_payroll_record_id');
        });
        Schema::dropIfExists('payroll_records');
        Schema::dropIfExists('accounting_periods');
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('sales_return_items');
        Schema::dropIfExists('sales_returns');
        Schema::dropIfExists('purchase_payments');

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn(['is_pkp', 'tax_rate', 'tax_amount']);
        });
        Schema::table('ticket_part_requests', function (Blueprint $table) {
            $table->dropIndex('idx_ticket_part_requests_supplier_id');
        });
    }
};
