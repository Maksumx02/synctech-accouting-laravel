<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('account_type', 16)->index();
            $table->string('normal_balance', 10);
            $table->uuid('parent_id')->nullable()->index();
            $table->boolean('is_system_account')->default(true);
            $table->boolean('is_cash_or_bank')->default(false);
            $table->decimal('opening_balance', 15, 2)->default(0.00);
            $table->boolean('is_active')->default(true);
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('journal_number', 48)->unique();
            $table->date('entry_date')->index();
            $table->text('description');
            $table->string('reference_type', 32)->index();
            $table->uuid('reference_id')->nullable()->index();
            $table->boolean('is_reversal')->default(false);
            $table->uuid('reversed_entry_id')->nullable()->index();
            $table->boolean('is_posted')->default(true);
            $table->uuid('created_by_id');
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('journal_entry_id')->index();
            $table->uuid('account_id')->index();
            $table->decimal('debit', 15, 2)->default(0.00);
            $table->decimal('credit', 15, 2)->default(0.00);
            $table->string('memo', 255)->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $table->foreign('account_id')->references('id')->on('chart_of_accounts')->restrictOnDelete();
        });

        Schema::create('daily_closing_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('closing_date')->unique();
            $table->decimal('total_revenue', 15, 2)->default(0.00);
            $table->decimal('total_cogs', 15, 2)->default(0.00);
            $table->decimal('total_operating_expense', 15, 2)->default(0.00);
            $table->decimal('net_profit', 15, 2)->default(0.00);
            $table->decimal('total_dp_received', 15, 2)->default(0.00);
            $table->decimal('total_dp_refunded', 15, 2)->default(0.00);
            $table->integer('tickets_closed_count')->default(0);
            $table->json('summary_payload')->nullable();
            $table->timestamp('sent_to_owner_at')->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_closing_logs');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('chart_of_accounts');
    }
};
