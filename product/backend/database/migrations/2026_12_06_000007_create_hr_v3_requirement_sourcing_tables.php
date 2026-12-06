<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_hiring_requirements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('department_id')->nullable()->references('id')->on('hr_departments')->nullOnDelete();
            $table->foreignUuid('job_posting_id')->nullable()->references('id')->on('hr_job_postings')->nullOnDelete();
            $table->foreignUuid('consultancy_client_id')->nullable()->references('id')->on('hr_consultancy_clients')->nullOnDelete();
            $table->string('requirement_code', 40);
            $table->string('title');
            $table->string('role_family', 80)->nullable();
            $table->text('raw_prompt')->nullable();
            $table->text('summary')->nullable();
            $table->unsignedInteger('headcount')->default(1);
            $table->unsignedInteger('filled_count')->default(0);
            $table->decimal('min_experience_years', 4, 1)->nullable();
            $table->decimal('max_experience_years', 4, 1)->nullable();
            $table->string('location', 120)->nullable();
            $table->string('work_mode', 30)->default('hybrid');
            $table->string('employment_type', 30)->default('full_time');
            $table->string('currency', 10)->default('INR');
            $table->unsignedBigInteger('salary_min')->nullable();
            $table->unsignedBigInteger('salary_max')->nullable();
            $table->string('notice_period_preference', 60)->nullable();
            $table->string('priority', 20)->default('high');
            $table->string('status', 40)->default('draft');
            $table->json('clarifying_questions')->nullable();
            $table->json('clarification_answers')->nullable();
            $table->json('ai_extraction_meta')->nullable();
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'requirement_code']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('hr_requirement_skills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requirement_id')->references('id')->on('hr_hiring_requirements')->cascadeOnDelete();
            $table->string('skill_name', 120);
            $table->string('category', 20)->default('mandatory');
            $table->unsignedSmallInteger('weight')->default(20);
            $table->decimal('min_years', 4, 1)->nullable();
            $table->json('synonyms')->nullable();
            $table->timestamps();

            $table->index(['requirement_id', 'category']);
        });

        Schema::create('hr_source_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider_key', 60);
            $table->string('display_name', 120);
            $table->string('provider_type', 40)->default('internal');
            $table->string('status', 30)->default('not_configured');
            $table->boolean('is_demo')->default(false);
            $table->json('capabilities')->nullable();
            $table->json('config')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'provider_key']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('hr_sourcing_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requirement_id')->references('id')->on('hr_hiring_requirements')->cascadeOnDelete();
            $table->foreignUuid('triggered_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('status', 30)->default('running');
            $table->json('selected_source_ids')->nullable();
            $table->json('source_summary')->nullable();
            $table->unsignedInteger('total_fetched')->default(0);
            $table->unsignedInteger('total_normalized')->default(0);
            $table->unsignedInteger('duplicates_merged')->default(0);
            $table->unsignedInteger('high_match_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'requirement_id']);
        });

        Schema::create('hr_sourcing_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requirement_id')->references('id')->on('hr_hiring_requirements')->cascadeOnDelete();
            $table->foreignUuid('sourcing_run_id')->references('id')->on('hr_sourcing_runs')->cascadeOnDelete();
            $table->foreignUuid('source_connection_id')->references('id')->on('hr_source_connections')->cascadeOnDelete();
            $table->foreignUuid('candidate_id')->nullable()->references('id')->on('hr_candidates')->nullOnDelete();
            $table->string('external_ref', 120)->nullable();
            $table->string('dedupe_key', 190);
            $table->boolean('is_duplicate')->default(false);
            $table->uuid('duplicate_of_result_id')->nullable();
            $table->string('candidate_name', 160);
            $table->string('candidate_email', 160)->nullable();
            $table->string('candidate_phone', 40)->nullable();
            $table->string('current_title', 160)->nullable();
            $table->string('current_company', 160)->nullable();
            $table->string('location', 120)->nullable();
            $table->decimal('experience_years', 4, 1)->nullable();
            $table->string('notice_period', 60)->nullable();
            $table->unsignedBigInteger('expected_ctc')->nullable();
            $table->json('skills')->nullable();
            $table->json('normalized_profile')->nullable();
            $table->unsignedTinyInteger('match_score')->default(0);
            $table->unsignedTinyInteger('mandatory_coverage')->default(0);
            $table->unsignedTinyInteger('preferred_coverage')->default(0);
            $table->json('match_explanation')->nullable();
            $table->json('missing_fields')->nullable();
            $table->string('hr_selection_status', 30)->default('discovered');
            $table->foreignUuid('hr_selected_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('hr_selected_at')->nullable();
            $table->text('hr_notes')->nullable();
            $table->timestamps();

            $table->index(['requirement_id', 'match_score']);
            $table->index(['requirement_id', 'dedupe_key']);
            $table->index(['requirement_id', 'hr_selection_status']);
        });

        Schema::create('hr_agent_executions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requirement_id')->nullable()->references('id')->on('hr_hiring_requirements')->cascadeOnDelete();
            $table->foreignUuid('sourcing_run_id')->nullable()->references('id')->on('hr_sourcing_runs')->nullOnDelete();
            $table->string('agent_key', 60);
            $table->string('agent_name', 120);
            $table->string('action', 80);
            $table->string('model_provider', 60)->default('deterministic_engine');
            $table->string('execution_mode', 40)->default('deterministic_fallback');
            $table->string('status', 30)->default('completed');
            $table->text('input_summary')->nullable();
            $table->text('output_summary')->nullable();
            $table->json('metadata')->nullable();
            $table->decimal('confidence_score', 4, 2)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error_message')->nullable();
            $table->foreignUuid('actor_user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'requirement_id']);
            $table->index(['organization_id', 'agent_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_agent_executions');
        Schema::dropIfExists('hr_sourcing_results');
        Schema::dropIfExists('hr_sourcing_runs');
        Schema::dropIfExists('hr_source_connections');
        Schema::dropIfExists('hr_requirement_skills');
        Schema::dropIfExists('hr_hiring_requirements');
    }
};
