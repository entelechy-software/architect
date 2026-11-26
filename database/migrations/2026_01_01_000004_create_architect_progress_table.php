<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the architect_progress table behind progress notifications: one row per (recipient, key) holding the
 * live state of a long-running job. A queued job writes it; the browser polls it.
 *
 * Uses the same connection as the inbox notifications: config('architect.notifications.connection').
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = config('architect.notifications.connection', config('database.default'));

        Schema::connection($connection)->create('architect_progress', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('recipient_id')->comment('FK to the host app user/admin table.');
            $table->string('key', 191)->comment('Caller-chosen job key, unique per recipient.');
            $table->string('label')->nullable();
            $table->string('status', 16)->default('running')->comment('running | completed | failed');
            $table->unsignedBigInteger('current')->default(0);
            $table->unsignedBigInteger('total')->nullable()->comment('Null while the amount of work is unknown.');
            $table->string('message')->nullable();
            $table->string('action_url')->nullable();
            $table->string('action_label')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['recipient_id', 'key']);
            $table->index(['recipient_id', 'dismissed_at']);
        });
    }

    public function down(): void
    {
        $connection = config('architect.notifications.connection', config('database.default'));

        Schema::connection($connection)->dropIfExists('architect_progress');
    }
};
