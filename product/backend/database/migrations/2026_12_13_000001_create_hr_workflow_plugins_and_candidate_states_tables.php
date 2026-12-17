<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_workflow_plugins', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('plugin_key', 64);
            $table->string('display_name', 120);
            $table->string('category', 40)->default('sourcing'); // sourcing, enrichment, outreach, assessment, custom
            $table->string('provider_type', 40)->default('job_portal'); // internal_db, public_web, job_portal, api, webhook
            $table->string('description', 500)->nullable();
            $table->string('endpoint_url', 255)->nullable();
            $table->json('config_schema')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_system')->default(false);
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'plugin_key']);
            $table->index(['category', 'is_active']);
        });

        Schema::create('hr_workflow_candidate_states', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workflow_definition_id')->references('id')->on('hr_workflow_definitions')->cascadeOnDelete();
            $table->foreignUuid('execution_id')->references('id')->on('hr_workflow_executions')->cascadeOnDelete();
            $table->foreignUuid('candidate_id')->nullable()->references('id')->on('hr_candidates')->nullOnDelete();
            $table->string('candidate_name', 160);
            $table->string('candidate_email', 160)->nullable();
            $table->string('candidate_phone', 40)->nullable();
            $table->string('current_role_title', 140)->nullable();
            $table->decimal('experience_years', 4, 1)->nullable();
            $table->string('location', 120)->nullable();
            $table->json('skills_json')->nullable();
            $table->string('source_plugin_key', 64)->default('internal_db');
            $table->unsignedSmallInteger('match_score')->default(0);
            $table->string('current_node_key', 48)->default('discovery')->index();
            // trigger, discovery, hr_approval, outreach_wait, interview, offer, onboarding, rejected, offer_hold
            $table->string('node_status', 48)->default('pending')->index();
            // discovered, pending_approval, shortlisted, enquiry_sent, pending_reply, no_reply_call, follow_up_sent,
            // replied, interview_scheduled, interview_passed, interview_rejected, offer_pending, offer_released,
            // offer_hold, offer_accepted, onboarding_started
            $table->timestamp('last_contacted_at')->nullable();
            $table->unsignedSmallInteger('follow_up_count')->default(0);
            $table->text('notes')->nullable();
            $table->json('history_json')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'workflow_definition_id', 'current_node_key'], 'hr_wf_cand_org_wf_node_idx');
            $table->index(['execution_id', 'current_node_key'], 'hr_wf_cand_exec_node_idx');
        });

        Schema::table('hr_workflow_definitions', function (Blueprint $table): void {
            if (! Schema::hasColumn('hr_workflow_definitions', 'attached_plugins_json')) {
                $table->json('attached_plugins_json')->nullable()->after('steps_json');
            }
            if (! Schema::hasColumn('hr_workflow_definitions', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable()->after('attached_plugins_json');
            }
            if (! Schema::hasColumn('hr_workflow_definitions', 'cache_hit_count')) {
                $table->unsignedInteger('cache_hit_count')->default(0)->after('last_synced_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_workflow_definitions', function (Blueprint $table): void {
            foreach (['cache_hit_count', 'last_synced_at', 'attached_plugins_json'] as $col) {
                if (Schema::hasColumn('hr_workflow_definitions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('hr_workflow_candidate_states');
        Schema::dropIfExists('hr_workflow_plugins');
    }
};
