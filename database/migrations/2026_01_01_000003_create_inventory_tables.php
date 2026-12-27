<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('sku', 48)->unique();
            $table->string('entity_type', 24)->index();
            $table->string('operational_subtype', 20)->nullable();
            $table->uuid('category_id')->index();
            $table->uuid('brand_id')->nullable()->index();
            $table->string('series_spec', 160);
            $table->json('locked_params');
            $table->string('standardized_name', 255)->index();
            $table->string('unit', 24)->default('pcs');
            $table->decimal('hpp_average', 15, 2)->default(0.00);
            $table->decimal('default_sell_price', 15, 2)->default(0.00);
            $table->integer('default_warranty_days')->default(30);
            $table->integer('stock_on_hand')->default(0);
            $table->integer('stock_reserved')->default(0);
            $table->integer('min_stock_alert')->default(0);
            $table->uuid('default_expense_account_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('category_id')->references('id')->on('master_categories')->restrictOnDelete();
            $table->foreign('brand_id')->references('id')->on('master_brands')->restrictOnDelete();
            $table->foreign('default_expense_account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('item_id')->index();
            $table->string('movement_type', 24)->index();
            $table->integer('qty_delta')->default(0);
            $table->integer('reserved_delta')->default(0);
            $table->decimal('unit_cost_hpp', 15, 2)->default(0.00);
            $table->string('reference_type', 48);
            $table->uuid('reference_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('opname_number', 48)->unique();
            $table->string('status', 16)->default('DRAFT');
            $table->text('notes')->nullable();
            $table->uuid('created_by_id');
            $table->uuid('approved_by_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->uuid('journal_entry_id')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
        });

        Schema::create('stock_opname_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('opname_id');
            $table->uuid('item_id');
            $table->integer('system_qty');
            $table->integer('physical_qty');
            $table->integer('variance_qty');
            $table->decimal('unit_hpp_snapshot', 15, 2)->default(0.00);
            $table->text('notes')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['opname_id', 'item_id'], 'uq_opname_item');
            $table->foreign('opname_id')->references('id')->on('stock_opnames')->cascadeOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_lines');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('items');
    }
};
