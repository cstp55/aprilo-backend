<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Real eKYC & Employee Verification Records (PAN, Aadhaar, Education, Bank, BGV)
        Schema::create('hr_employee_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('verification_type', 40)->index(); // pan, aadhaar, education, bank_account, bgv
            $table->string('document_number_masked', 64)->nullable();
            $table->string('document_number_hash', 128)->nullable()->index();
            $table->string('storage_disk', 32)->default('local');
            $table->string('storage_path')->nullable();
            $table->string('provider', 40)->default('manual_hr'); // manual_hr, uidai_ekyc, nsdl_pan
            $table->boolean('format_valid')->default(false);
            $table->string('status', 32)->default('pending_review')->index(); // not_submitted, pending_review, verified, rejected, failed
            $table->foreignUuid('verified_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('feedback_notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'verification_type'], 'hr_emp_verif_unique');
        });

        // 2. Upgrade hr_checklist_items with Real Verification Gates & Blocker Tracking (No Fake Checkboxes)
        Schema::table('hr_checklist_items', function (Blueprint $table) {
            $table->string('verification_rule', 60)->nullable()->after('owner_team'); // kyc_pan_verified, kyc_aadhaar_verified, offer_letter_issued, id_card_active, human_evidence_required
            $table->string('status', 24)->default('pending')->after('is_completed')->index(); // pending, blocked, in_review, verified, rejected
            $table->text('blocked_reason')->nullable()->after('status');
            $table->text('evidence_notes')->nullable()->after('blocked_reason');
            $table->foreignUuid('verified_by')->nullable()->after('completed_by')->references('id')->on('users')->nullOnDelete();
        });

        // 3. Immutable Onboarding & Offboarding Pipeline Audit Logs (Where Stopped & Why Pending)
        Schema::create('hr_onboarding_pipeline_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('checklist_id')->references('id')->on('hr_checklists')->cascadeOnDelete();
            $table->foreignUuid('checklist_item_id')->nullable()->references('id')->on('hr_checklist_items')->nullOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 48)->index(); // gate_blocked, document_uploaded, kyc_verified, kyc_rejected, step_verified, pipeline_completed
            $table->string('status', 24)->default('info'); // passed, blocked, failed, info
            $table->text('reason');
            $table->foreignUuid('actor_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });

        // 4. Per-Tenant AI Usage & Governance Metering (PRD v2.0 Section 13 & 15)
        Schema::create('hr_ai_usage_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('feature', 48)->index(); // jd_generator, resume_parser, candidate_screening
            $table->string('model_name', 80);
            $table->string('prompt_version', 32)->default('v2.0');
            $table->string('status', 24)->default('success')->index(); // success, fallback, failed
            $table->unsignedInteger('tokens_estimated')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_ai_usage_logs');
        Schema::dropIfExists('hr_onboarding_pipeline_logs');

        Schema::table('hr_checklist_items', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
            $table->dropColumn(['verification_rule', 'status', 'blocked_reason', 'evidence_notes', 'verified_by']);
        });

        Schema::dropIfExists('hr_employee_verifications');
    }
};
