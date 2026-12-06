<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_workflow_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('trigger_event', 64)->index(); // candidate_applied, application_shortlisted, interview_scheduled, offer_approved, offer_accepted, employee_joined
            $table->json('conditions_json')->nullable();
            $table->json('actions_json'); // [{ type: 'create_task' | 'log_notification', ... }]
            $table->boolean('is_active')->default(false)->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_workflow_executions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workflow_definition_id')->references('id')->on('hr_workflow_definitions')->cascadeOnDelete();
            $table->string('trigger_event', 64);
            $table->string('idempotency_key', 120)->unique();
            $table->string('subject_type', 80)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('status', 24)->default('queued')->index(); // queued, running, completed, failed, skipped
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_workflow_execution_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('execution_id')->references('id')->on('hr_workflow_executions')->cascadeOnDelete();
            $table->unsignedSmallInteger('step_index');
            $table->string('action_type', 48);
            $table->string('status', 24)->default('completed'); // completed, failed, skipped
            $table->json('output_json')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('executed_at');
            $table->timestamps();
        });

        Schema::create('hr_automation_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('execution_id')->nullable()->references('id')->on('hr_workflow_executions')->nullOnDelete();
            $table->foreignUuid('assigned_to_user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 24)->default('open')->index(); // open, in_progress, done
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_automation_tasks');
        Schema::dropIfExists('hr_workflow_execution_steps');
        Schema::dropIfExists('hr_workflow_executions');
        Schema::dropIfExists('hr_workflow_definitions');
    }
};
