<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_watermarks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('peer_node', 10)->unique();
            $table->timestamp('last_synced_timestamp')->nullable();
            $table->timestamp('last_push_at')->nullable();
            $table->timestamp('last_pull_at')->nullable();
            $table->string('last_status', 16)->default('IDLE');
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_response_caches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('prompt_hash', 64)->unique();
            $table->string('ai_provider', 16)->index();
            $table->string('task_type', 48)->index();
            $table->text('sanitized_prompt');
            $table->text('response_text');
            $table->integer('hit_count')->default(0);
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 64)->unique();
            $table->json('value');
            $table->uuid('updated_by_id')->nullable();
            $table->timestamps();

            $table->foreign('updated_by_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('ai_response_caches');
        Schema::dropIfExists('sync_watermarks');
    }
};
