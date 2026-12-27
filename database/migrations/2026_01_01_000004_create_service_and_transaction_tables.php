<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('ticket_number', 48)->unique();
            $table->string('public_qr_token', 96)->unique();
            $table->string('unit_qr_code', 80)->unique();
            $table->string('receipt_qr_code', 80)->unique();
            $table->string('ticket_type', 16)->default('REGULER')->index();
            $table->uuid('parent_sales_invoice_id')->nullable()->index();
            $table->boolean('is_under_warranty')->default(false);
            $table->uuid('customer_id')->index();
            $table->uuid('received_by_id');
            $table->uuid('technician_id')->nullable()->index();
            $table->timestamp('claimed_at')->nullable();
            $table->uuid('device_id')->nullable();
            $table->uuid('device_type_id')->nullable();
            $table->boolean('unit_left_at_shop')->default(true);
            $table->uuid('brand_id');
            $table->string('device_model', 120);
            $table->string('serial_number', 120)->nullable();
            $table->text('accessories_included')->nullable();
            $table->text('initial_complaint');
            $table->text('physical_condition_notes')->nullable();
            $table->string('status', 20)->default('MASUK')->index();
            $table->text('diagnosis_damage')->nullable();
            $table->text('diagnosis_action')->nullable();
            $table->string('diagnosis_ic_location', 120)->nullable();
            $table->text('diagnosis_notes')->nullable();
            $table->timestamp('diagnosed_at')->nullable();
            $table->string('estimated_duration', 80)->nullable();
            $table->timestamp('estimated_due_at')->nullable()->index();
            $table->decimal('estimated_service_fee', 15, 2)->default(0.00);
            $table->decimal('estimated_part_cost', 15, 2)->default(0.00);
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->timestamp('running_test_started_at')->nullable();
            $table->timestamp('running_test_completed_at')->nullable();
            $table->integer('running_test_duration_minutes')->nullable();
            $table->boolean('is_interrupted_finish')->default(false);
            $table->text('interruption_reason')->nullable();
            $table->uuid('interrupted_by_id')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index('updated_at');

            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('received_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('technician_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('device_id')->references('id')->on('customer_devices')->restrictOnDelete();
            $table->foreign('device_type_id')->references('id')->on('master_device_types')->restrictOnDelete();
            $table->foreign('brand_id')->references('id')->on('master_brands')->restrictOnDelete();
            $table->foreign('interrupted_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('ticket_status_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id')->index();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->index();
            $table->uuid('changed_by_id');
            $table->text('notes')->nullable();
            $table->timestamp('changed_at')->useCurrent()->index();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('ticket_id')->references('id')->on('service_tickets')->restrictOnDelete();
            $table->foreign('changed_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('po_number', 48)->unique();
            $table->uuid('supplier_id')->nullable()->index();
            $table->uuid('ticket_part_request_id')->nullable()->index();
            $table->uuid('approved_by_id')->nullable();
            $table->string('status', 24)->default('DRAFT')->index();
            $table->text('notes')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('approved_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('purchase_order_id')->index();
            $table->uuid('item_id')->nullable();
            $table->string('description', 255);
            $table->integer('quantity')->default(1);
            $table->decimal('estimated_unit_cost', 15, 2)->default(0.00);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->cascadeOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
        });

        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('invoice_number', 48)->unique();
            $table->string('supplier_invoice_ref', 64)->nullable();
            $table->string('invoice_type', 24)->index();
            $table->uuid('supplier_id')->nullable()->index();
            $table->uuid('purchase_order_id')->nullable();
            $table->date('invoice_date')->index();
            $table->string('payment_method', 20);
            $table->uuid('credit_account_id');
            $table->decimal('subtotal', 15, 2)->default(0.00);
            $table->decimal('shipping_cost', 15, 2)->default(0.00);
            $table->decimal('total_amount', 15, 2)->default(0.00);
            $table->string('status', 12)->default('POSTED')->index();
            $table->text('notes')->nullable();
            $table->text('void_reason')->nullable();
            $table->uuid('voided_by_id')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('void_journal_entry_id')->nullable();
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->restrictOnDelete();
            $table->foreign('credit_account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
            $table->foreign('voided_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('void_journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('purchase_invoice_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('purchase_invoice_id')->index();
            $table->uuid('item_id');
            $table->string('description', 255);
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('allocated_shipping', 15, 2)->default(0.00);
            $table->decimal('effective_unit_hpp', 15, 2)->default(0.00);
            $table->decimal('line_total', 15, 2);
            $table->uuid('expense_account_id')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('purchase_invoice_id')->references('id')->on('purchase_invoices')->cascadeOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('expense_account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
        });

        Schema::create('sparepart_unit_qrs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('qr_code', 80)->unique();
            $table->uuid('item_id')->index();
            $table->uuid('purchase_order_id')->nullable()->index();
            $table->uuid('purchase_invoice_item_id')->nullable();
            $table->decimal('unit_hpp', 15, 2)->default(0.00);
            $table->string('status', 24)->default('ORDERED')->index();
            $table->uuid('current_ticket_id')->nullable()->index();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->restrictOnDelete();
            $table->foreign('purchase_invoice_item_id')->references('id')->on('purchase_invoice_items')->restrictOnDelete();
            $table->foreign('current_ticket_id')->references('id')->on('service_tickets')->restrictOnDelete();
        });

        Schema::create('ticket_part_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id')->index();
            $table->uuid('requested_by_id');
            $table->uuid('item_id')->nullable();
            $table->uuid('category_id');
            $table->uuid('brand_id')->nullable();
            $table->string('series_spec', 160);
            $table->json('locked_params');
            $table->string('standardized_part_name', 255);
            $table->integer('quantity')->default(1);
            $table->decimal('estimated_sell_price', 15, 2)->default(0.00);
            $table->string('status', 24)->default('REQUESTED')->index();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->uuid('approved_by_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->uuid('purchase_order_id')->nullable()->index();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('ticket_id')->references('id')->on('service_tickets')->restrictOnDelete();
            $table->foreign('requested_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('category_id')->references('id')->on('master_categories')->restrictOnDelete();
            $table->foreign('brand_id')->references('id')->on('master_brands')->restrictOnDelete();
            $table->foreign('approved_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->restrictOnDelete();
        });

        Schema::create('ticket_part_usages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id')->index();
            $table->uuid('item_id')->index();
            $table->uuid('sparepart_unit_qr_id')->nullable();
            $table->integer('quantity')->default(1);
            $table->decimal('unit_hpp_snapshot', 15, 2)->default(0.00);
            $table->decimal('unit_sell_price', 15, 2)->default(0.00);
            $table->integer('warranty_days')->default(30);
            $table->string('usage_status', 16)->default('RESERVED')->index();
            $table->uuid('reserved_by_id');
            $table->timestamp('reserved_at');
            $table->uuid('unreserved_by_id')->nullable();
            $table->timestamp('unreserved_at')->nullable();
            $table->text('unreserve_reason')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('ticket_id')->references('id')->on('service_tickets')->restrictOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('sparepart_unit_qr_id')->references('id')->on('sparepart_unit_qrs')->restrictOnDelete();
            $table->foreign('reserved_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('unreserved_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('sales_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('invoice_number', 48)->unique();
            $table->uuid('ticket_id')->nullable()->index();
            $table->uuid('customer_id')->index();
            $table->string('warranty_qr_code', 80)->unique();
            $table->decimal('service_subtotal', 15, 2)->default(0.00);
            $table->decimal('parts_subtotal', 15, 2)->default(0.00);
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('grand_total', 15, 2)->default(0.00);
            $table->decimal('dp_deducted_amount', 15, 2)->default(0.00);
            $table->decimal('net_payable_amount', 15, 2)->default(0.00);
            $table->decimal('paid_amount', 15, 2)->default(0.00);
            $table->decimal('receivable_amount', 15, 2)->default(0.00);
            $table->decimal('total_hpp', 15, 2)->default(0.00);
            $table->text('interruption_reason_snapshot')->nullable();
            $table->string('status', 12)->default('PAID')->index();
            $table->text('void_reason')->nullable();
            $table->uuid('voided_by_id')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('void_journal_entry_id')->nullable();
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('ticket_id')->references('id')->on('service_tickets')->restrictOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('voided_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('void_journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('sales_invoice_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sales_invoice_id')->index();
            $table->string('item_type', 16);
            $table->uuid('item_id')->nullable();
            $table->uuid('ticket_part_usage_id')->nullable();
            $table->string('description', 255);
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('unit_hpp', 15, 2)->default(0.00);
            $table->decimal('line_total', 15, 2);
            $table->integer('warranty_days')->default(0);
            $table->date('warranty_expires_at')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('sales_invoice_id')->references('id')->on('sales_invoices')->cascadeOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('ticket_part_usage_id')->references('id')->on('ticket_part_usages')->restrictOnDelete();
        });

        Schema::create('down_payment_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('dp_number', 48)->unique();
            $table->uuid('ticket_id')->index();
            $table->uuid('customer_id')->index();
            $table->decimal('amount', 15, 2);
            $table->string('payment_method', 20);
            $table->uuid('cash_account_id');
            $table->string('status', 24)->default('ACTIVE')->index();
            $table->uuid('applied_invoice_id')->nullable();
            $table->decimal('refund_amount', 15, 2)->default(0.00);
            $table->decimal('check_fee_amount', 15, 2)->default(0.00);
            $table->text('settlement_notes')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('settlement_journal_entry_id')->nullable();
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('ticket_id')->references('id')->on('service_tickets')->restrictOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('cash_account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
            $table->foreign('applied_invoice_id')->references('id')->on('sales_invoices')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('settlement_journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('payment_splits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sales_invoice_id')->index();
            $table->string('payment_method', 20);
            $table->uuid('account_id');
            $table->decimal('amount', 15, 2);
            $table->string('reference_number', 80)->nullable();
            $table->timestamp('paid_at');
            $table->uuid('received_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('sales_invoice_id')->references('id')->on('sales_invoices')->cascadeOnDelete();
            $table->foreign('account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
            $table->foreign('received_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('recurring_expense_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120)->unique();
            $table->integer('due_day_of_month');
            $table->integer('reminder_days_before')->default(3);
            $table->decimal('estimated_amount', 15, 2)->default(0.00);
            $table->uuid('item_id');
            $table->uuid('expense_account_id');
            $table->timestamp('last_reminded_at')->nullable();
            $table->string('last_paid_period', 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('expense_account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
        });

        // Foreign key siklik khusus MySQL / MariaDB / PostgreSQL (SQLite tidak mendukung alter add FK)
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('service_tickets', function (Blueprint $table) {
                $table->foreign('parent_sales_invoice_id', 'fk_service_tickets_parent_sales_inv')
                    ->references('id')->on('sales_invoices')->restrictOnDelete();
            });

            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->foreign('ticket_part_request_id', 'fk_purchase_orders_part_request')
                    ->references('id')->on('ticket_part_requests')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->dropForeign('fk_purchase_orders_part_request');
            });
            Schema::table('service_tickets', function (Blueprint $table) {
                $table->dropForeign('fk_service_tickets_parent_sales_inv');
            });
        }

        Schema::dropIfExists('recurring_expense_schedules');
        Schema::dropIfExists('payment_splits');
        Schema::dropIfExists('down_payment_notes');
        Schema::dropIfExists('sales_invoice_items');
        Schema::dropIfExists('sales_invoices');
        Schema::dropIfExists('ticket_part_usages');
        Schema::dropIfExists('ticket_part_requests');
        Schema::dropIfExists('sparepart_unit_qrs');
        Schema::dropIfExists('purchase_invoice_items');
        Schema::dropIfExists('purchase_invoices');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('ticket_status_histories');
        Schema::dropIfExists('service_tickets');
    }
};
