<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_brands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by_id')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index('updated_at');

            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('master_device_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by_id')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('master_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100)->unique();
            $table->string('entity_type', 24)->index();
            $table->string('operational_subtype', 20)->nullable();
            $table->boolean('is_sparepart')->default(false);
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by_id')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('category_parameter_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('category_id')->index();
            $table->integer('param_order');
            $table->string('param_name', 64);
            $table->json('allowed_values');
            $table->boolean('is_required')->default(true);
            $table->string('format_template', 40)->default('{value}');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['category_id', 'param_order'], 'uq_cat_param_order');
            $table->foreign('category_id')->references('id')->on('master_categories')->cascadeOnDelete();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('supplier_code', 32)->unique();
            $table->string('name', 120)->index();
            $table->string('phone', 32)->nullable();
            $table->text('address')->nullable();
            $table->string('bank_account', 120)->nullable();
            $table->text('qris_payload')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('customer_code', 32)->unique();
            $table->string('full_name', 120)->index();
            $table->string('phone', 32)->index();
            $table->text('address')->nullable();
            $table->boolean('is_corporate')->default(false);
            $table->decimal('credit_limit', 15, 2)->default(0.00);
            $table->text('qris_payload')->nullable();
            $table->uuid('linked_supplier_id')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('linked_supplier_id')->references('id')->on('suppliers')->nullOnDelete();
        });

        Schema::create('customer_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('device_code', 48)->unique();
            $table->uuid('customer_id')->index();
            $table->uuid('brand_id');
            $table->uuid('device_type_id')->nullable();
            $table->string('device_model', 120);
            $table->string('serial_number', 120)->nullable()->index();
            $table->string('asset_label', 120)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('brand_id')->references('id')->on('master_brands')->restrictOnDelete();
            $table->foreign('device_type_id')->references('id')->on('master_device_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_devices');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('category_parameter_definitions');
        Schema::dropIfExists('master_categories');
        Schema::dropIfExists('master_device_types');
        Schema::dropIfExists('master_brands');
    }
};
