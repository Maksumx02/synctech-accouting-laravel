<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('username', 64)->unique();
            $table->string('full_name', 120);
            $table->string('role', 20)->index();
            $table->string('password', 255);
            $table->string('qr_card_token', 96)->unique();
            $table->string('pin_hash', 255);
            $table->string('telegram_chat_id', 64)->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index('updated_at');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->uuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('actor_id')->nullable()->index();
            $table->string('actor_role', 20);
            $table->string('action', 80)->index();
            $table->string('entity_type', 64)->index();
            $table->uuid('entity_id')->nullable()->index();
            $table->text('reason')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->string('node_origin', 10)->default('PC');
            $table->string('sync_status', 16)->default('PENDING')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
