<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Change requests held for approval, with who asked, who decided and what the decision was. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('architect.governance.connection'))->create('architect_approvals', function (Blueprint $table) {
            $table->id();
            $table->string('definition_class');
            $table->string('action', 20)->comment('create | update | delete | archive | restore');
            $table->unsignedBigInteger('record_id')->nullable()->comment('Null for a create until it is approved.');
            $table->string('record_label')->nullable();
            $table->string('record_version')->nullable()->comment('The record updated_at when asked, to spot a change since.');
            $table->json('payload')->nullable()->comment('The submitted values.');
            $table->json('original')->nullable()->comment('The current values of the same fields when asked.');
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending')->comment('pending | approved | rejected | cancelled');
            $table->string('requested_by');
            $table->string('requested_by_label')->nullable();
            $table->string('decided_by')->nullable();
            $table->string('decided_by_label')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['definition_class', 'status'], 'architect_approvals_definition_status');
            $table->index(['definition_class', 'record_id'], 'architect_approvals_record');
        });
    }

    public function down(): void
    {
        Schema::connection(config('architect.governance.connection'))->dropIfExists('architect_approvals');
    }
};
