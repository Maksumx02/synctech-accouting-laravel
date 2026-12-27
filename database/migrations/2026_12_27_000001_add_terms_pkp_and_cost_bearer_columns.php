<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('default_payment_method', 20)->default('CREDIT_AP')->after('bank_account');
            $table->unsignedSmallInteger('default_payment_terms_days')->default(14)->after('default_payment_method');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('default_payment_method', 20)->nullable()->after('credit_limit');
            $table->unsignedSmallInteger('default_payment_terms_days')->default(0)->after('default_payment_method');
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->unsignedSmallInteger('payment_terms_days')->default(0)->after('payment_method');
            $table->date('due_date')->nullable()->index()->after('payment_terms_days');
            $table->decimal('discount_amount', 15, 2)->default(0.00)->after('subtotal');
            $table->boolean('is_pkp')->default(false)->after('shipping_cost');
            $table->decimal('tax_rate', 5, 2)->default(0.00)->after('is_pkp');
            $table->decimal('tax_amount', 15, 2)->default(0.00)->after('tax_rate');
            $table->decimal('paid_amount', 15, 2)->default(0.00)->after('total_amount');
            $table->decimal('payable_amount', 15, 2)->default(0.00)->after('paid_amount');
            $table->string('payment_status', 16)->default('PAID')->index()->after('payable_amount');
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->unsignedSmallInteger('payment_terms_days')->default(0)->after('receivable_amount');
            $table->date('due_date')->nullable()->index()->after('payment_terms_days');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->date('expected_arrival_date')->nullable()->after('status');
            $table->string('tracking_ref', 160)->nullable()->after('expected_arrival_date');
            $table->string('cost_bearer', 24)->default('CUSTOMER')->after('tracking_ref');
        });

        Schema::table('ticket_part_requests', function (Blueprint $table) {
            $table->string('cost_bearer', 24)->default('CUSTOMER')->after('estimated_sell_price');
            $table->uuid('supplier_id')->nullable()->after('cost_bearer');
        });

        Schema::table('ticket_part_usages', function (Blueprint $table) {
            $table->string('cost_bearer', 24)->default('CUSTOMER')->after('unit_sell_price');
        });

        // Backfill existing purchase_invoices payment tracking fields
        $existing = DB::table('purchase_invoices')->get();
        foreach ($existing as $row) {
            if (($row->status ?? '') === 'VOIDED') {
                DB::table('purchase_invoices')->where('id', $row->id)->update([
                    'payment_status' => 'VOIDED',
                    'paid_amount' => 0,
                    'payable_amount' => 0,
                ]);
            } elseif (($row->payment_method ?? '') === 'CREDIT_AP') {
                $due = $row->invoice_date
                    ? Carbon::parse($row->invoice_date)->addDays(14)->toDateString()
                    : null;
                DB::table('purchase_invoices')->where('id', $row->id)->update([
                    'payment_status' => 'UNPAID',
                    'paid_amount' => 0,
                    'payable_amount' => $row->total_amount,
                    'payment_terms_days' => 14,
                    'due_date' => $due,
                ]);
            } else {
                DB::table('purchase_invoices')->where('id', $row->id)->update([
                    'payment_status' => 'PAID',
                    'paid_amount' => $row->total_amount,
                    'payable_amount' => 0,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('ticket_part_usages', function (Blueprint $table) {
            $table->dropColumn(['cost_bearer']);
        });
        Schema::table('ticket_part_requests', function (Blueprint $table) {
            $table->dropColumn(['cost_bearer', 'supplier_id']);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['expected_arrival_date', 'tracking_ref', 'cost_bearer']);
        });
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn(['payment_terms_days', 'due_date']);
        });
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropColumn([
                'payment_terms_days', 'due_date', 'discount_amount', 'is_pkp',
                'tax_rate', 'tax_amount', 'paid_amount', 'payable_amount', 'payment_status',
            ]);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['default_payment_method', 'default_payment_terms_days']);
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['default_payment_method', 'default_payment_terms_days']);
        });
    }
};
