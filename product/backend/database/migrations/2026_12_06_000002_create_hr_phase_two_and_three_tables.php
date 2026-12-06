<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_checklists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24)->index(); // onboarding, offboarding
            $table->string('title');
            $table->string('status', 24)->default('in_progress')->index(); // in_progress, completed, cancelled
            $table->date('target_date')->nullable();
            $table->foreignUuid('initiated_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_checklist_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('checklist_id')->references('id')->on('hr_checklists')->cascadeOnDelete();
            $table->string('title');
            $table->string('owner_team', 24)->default('hr'); // hr, it, manager, finance, employee
            $table->boolean('is_completed')->default(false);
            $table->foreignUuid('completed_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('hr_resignations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('resignation_date');
            $table->date('last_working_day');
            $table->unsignedSmallInteger('notice_period_days')->default(30);
            $table->text('reason');
            $table->string('status', 24)->default('submitted')->index(); // submitted, approved, retained, completed
            $table->text('exit_interview_notes')->nullable();
            $table->string('fnf_status', 24)->default('pending'); // pending, processed, settled
            $table->foreignUuid('approved_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_document_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug', 80);
            $table->string('category', 40)->default('custom')->index();
            $table->string('subject');
            $table->longText('body_html');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });

        Schema::create('hr_issued_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('template_id')->nullable()->references('id')->on('hr_document_templates')->nullOnDelete();
            $table->string('reference_number', 40)->unique();
            $table->string('title');
            $table->longText('rendered_html');
            $table->foreignUuid('issued_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->timestamps();
        });

        Schema::create('hr_job_postings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('department_id')->nullable()->references('id')->on('hr_departments')->nullOnDelete();
            $table->string('title');
            $table->string('slug', 120);
            $table->string('employment_type', 32)->default('full_time');
            $table->string('work_mode', 32)->default('hybrid');
            $table->string('location')->nullable();
            $table->string('experience_range', 60)->nullable();
            $table->string('salary_range', 80)->nullable();
            $table->json('skills_required')->nullable();
            $table->longText('description');
            $table->unsignedSmallInteger('openings_count')->default(1);
            $table->string('status', 24)->default('open')->index(); // draft, open, paused, closed
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });

        Schema::create('hr_candidates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('job_posting_id')->references('id')->on('hr_job_postings')->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->string('current_company')->nullable();
            $table->decimal('experience_years', 4, 1)->nullable();
            $table->string('expected_ctc', 60)->nullable();
            $table->longText('resume_text')->nullable();
            $table->string('stage', 24)->default('applied')->index(); // applied, screening, interview, offer, hired, rejected
            $table->unsignedTinyInteger('ai_match_score')->nullable();
            $table->text('ai_summary')->nullable();
            $table->timestamp('interview_at')->nullable();
            $table->foreignUuid('interviewer_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_candidates');
        Schema::dropIfExists('hr_job_postings');
        Schema::dropIfExists('hr_issued_documents');
        Schema::dropIfExists('hr_document_templates');
        Schema::dropIfExists('hr_resignations');
        Schema::dropIfExists('hr_checklist_items');
        Schema::dropIfExists('hr_checklists');
    }
};
