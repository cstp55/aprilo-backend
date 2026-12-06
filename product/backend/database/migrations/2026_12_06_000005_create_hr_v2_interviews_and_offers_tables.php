<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Interviews, Panel Assignment & Scorecards (PRD v2.0 Section 4.7)
        Schema::create('hr_interviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('application_id')->references('id')->on('hr_applications')->cascadeOnDelete();
            $table->string('round_name', 100); // e.g. Technical Round 1, HR Round
            $table->unsignedTinyInteger('round_number')->default(1);
            $table->string('mode', 24)->default('video'); // video, phone, in_person
            $table->string('meeting_link', 500)->nullable();
            $table->string('location', 255)->nullable();
            $table->timestamp('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes')->default(45);
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('status', 24)->default('scheduled')->index(); // scheduled, rescheduled, completed, cancelled, no_show
            $table->string('outcome', 24)->default('pending'); // pending, strong_yes, pass, fail, no_decision
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_interviewers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('interview_id')->references('id')->on('hr_interviews')->cascadeOnDelete();
            $table->foreignUuid('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('role', 24)->default('panel'); // lead, panel, observer
            $table->timestamps();

            $table->unique(['interview_id', 'user_id'], 'hr_interviewer_unique');
        });

        Schema::create('hr_interview_feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('interview_id')->references('id')->on('hr_interviews')->cascadeOnDelete();
            $table->foreignUuid('interviewer_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('overall_rating'); // 1 to 5
            $table->json('scorecard_json')->nullable(); // technical, communication, problem_solving, culture_fit
            $table->string('recommendation', 24); // strong_yes, yes, no, strong_no
            $table->text('strengths')->nullable();
            $table->text('concerns')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['interview_id', 'interviewer_user_id'], 'hr_interview_feedback_unique');
        });

        // 2. Offer Management & Mandatory Approval Workflow (PRD v2.0 Section 4.8)
        Schema::create('hr_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('application_id')->references('id')->on('hr_applications')->cascadeOnDelete();
            $table->foreignUuid('template_id')->nullable()->references('id')->on('hr_document_templates')->nullOnDelete();
            $table->string('offer_number', 40)->unique();
            $table->string('designation', 150);
            $table->json('compensation_json'); // base_salary, variable_bonus, total_ctc, notes
            $table->string('currency', 8)->default('INR');
            $table->date('joining_date');
            $table->foreignUuid('reporting_manager_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('employment_type', 32)->default('full_time');
            $table->timestamp('expires_at')->nullable();
            $table->unsignedSmallInteger('revision_number')->default(1);
            $table->string('status', 24)->default('draft')->index(); // draft, pending_approval, approved, sent, accepted, declined, expired, withdrawn
            $table->string('acceptance_token', 64)->nullable()->unique();
            $table->foreignUuid('approved_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->text('candidate_response_notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_offer_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('offer_id')->references('id')->on('hr_offers')->cascadeOnDelete();
            $table->foreignUuid('approver_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('decision', 24); // approved, rejected
            $table->text('comments')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_offer_approvals');
        Schema::dropIfExists('hr_offers');
        Schema::dropIfExists('hr_interview_feedback');
        Schema::dropIfExists('hr_interviewers');
        Schema::dropIfExists('hr_interviews');
    }
};
