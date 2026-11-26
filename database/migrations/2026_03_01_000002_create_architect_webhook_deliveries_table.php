<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every webhook Architect has sent or tried to send: what, to whom, and how it went. Secrets and full URLs are never stored. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('architect.integrations.connection'))->create('architect_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('endpoint_key')->comment('Which endpoint: a name from config or code, or table:Class:index.');
            $table->string('endpoint_name');
            $table->string('host')->comment('The receiving host, without path, query or credentials.');
            $table->string('event', 191)->comment('resource.event, e.g. orders.created');
            $table->json('payload');
            $table->string('status', 12)->default('pending')->comment('pending | delivered | failed');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('response_excerpt', 500)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'architect_webhook_status');
            $table->index(['endpoint_key', 'created_at'], 'architect_webhook_endpoint');
            $table->index('event', 'architect_webhook_event');
        });
    }

    public function down(): void
    {
        Schema::connection(config('architect.integrations.connection'))->dropIfExists('architect_webhook_deliveries');
    }
};
