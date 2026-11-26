<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The consent ledger: one row for each time a subject agreed to a version of a consent policy. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('architect.governance.connection'))->create('architect_consents', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->string('subject_id');
            $table->string('policy', 120);
            $table->string('version', 60);
            $table->timestamp('granted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('source', 60)->nullable()->comment('Where it was given: form, api, import ...');
            $table->string('recorded_by')->nullable()->comment('Who recorded it, when that is not the subject.');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'policy'], 'architect_consents_subject_policy');
        });
    }

    public function down(): void
    {
        Schema::connection(config('architect.governance.connection'))->dropIfExists('architect_consents');
    }
};
