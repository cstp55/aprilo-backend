<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Multi-Client Consultancy Management
        Schema::create('hr_consultancies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug', 120)->unique();
            $table->string('status', 24)->default('active')->index(); // active, suspended
            $table->json('branding')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_consultancy_clients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('consultancy_id')->references('id')->on('hr_consultancies')->cascadeOnDelete();
            $table->foreignUuid('client_organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->string('status', 24)->default('active')->index(); // active, paused, terminated
            $table->boolean('career_portal_authorized')->default(false);
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->unique(['consultancy_id', 'client_organization_id'], 'hr_cons_client_unique');
        });

        Schema::create('hr_client_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('consultancy_client_id')->references('id')->on('hr_consultancy_clients')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->string('role_type', 40)->default('client_hiring_manager'); // client_admin, client_hiring_manager
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_service_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('consultancy_client_id')->references('id')->on('hr_consultancy_clients')->cascadeOnDelete();
            $table->foreignUuid('recruiter_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreignUuid('job_posting_id')->nullable()->references('id')->on('hr_job_postings')->cascadeOnDelete();
            $table->string('assignment_role', 32)->default('recruiter'); // lead, recruiter, reviewer
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['consultancy_client_id', 'recruiter_user_id'], 'hr_svc_assign_recruiter_idx');
        });

        // 2. Upgrade hr_job_postings for Requisition Approvals, ISO Currency, Weights & Revisions
        Schema::table('hr_job_postings', function (Blueprint $table) {
            $table->foreignUuid('consultancy_id')->nullable()->after('organization_id')->references('id')->on('hr_consultancies')->nullOnDelete();
            $table->string('currency', 8)->default('INR')->after('salary_range');
            $table->foreignUuid('hiring_manager_id')->nullable()->after('created_by')->references('id')->on('users')->nullOnDelete();
            $table->string('approval_status', 32)->default('approved')->after('status')->index(); // draft, pending_approval, approved, rejected
            $table->foreignUuid('approved_by')->nullable()->after('approval_status')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('published_at')->nullable()->after('approved_at');
            $table->json('scoring_weights')->nullable()->after('skills_required');
            $table->json('custom_questions')->nullable()->after('scoring_weights');
            $table->unsignedSmallInteger('revision_number')->default(1)->after('openings_count');
        });

        // 3. Upgrade hr_candidates to be reusable person profiles (decoupled from job_posting_id)
        Schema::table('hr_candidates', function (Blueprint $table) {
            $table->uuid('job_posting_id')->nullable()->change();
            $table->foreignUuid('consultancy_id')->nullable()->after('organization_id')->references('id')->on('hr_consultancies')->nullOnDelete();
            $table->string('normalized_email', 190)->nullable()->after('email')->index();
            $table->string('normalized_phone', 40)->nullable()->after('phone')->index();
            $table->string('location', 120)->nullable()->after('normalized_phone');
            $table->unsignedSmallInteger('notice_period_days')->nullable()->after('experience_years');
            $table->string('current_ctc', 60)->nullable()->after('notice_period_days');
            $table->string('source', 40)->default('manual')->after('current_ctc'); // career_page, manual, resume_upload, csv, api, consultancy
            $table->json('skills')->nullable()->after('resume_text');
            $table->json('parsed_profile')->nullable()->after('skills');
        });

        // 4. Candidate Documents & Consents (Private Object Storage References)
        Schema::create('hr_candidate_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('candidate_id')->references('id')->on('hr_candidates')->cascadeOnDelete();
            $table->string('document_type', 40)->default('resume'); // resume, cover_letter, portfolio, id_proof
            $table->string('original_filename');
            $table->string('storage_disk', 32)->default('local');
            $table->string('storage_path');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('parse_status', 24)->default('pending')->index(); // pending, processing, parsed, failed
            $table->json('extracted_json')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_candidate_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('candidate_id')->references('id')->on('hr_candidates')->cascadeOnDelete();
            $table->string('purpose', 60)->default('recruitment_processing');
            $table->string('policy_version', 32)->default('v1.0');
            $table->boolean('consented')->default(true);
            $table->timestamp('consented_at');
            $table->string('ip_address', 64)->nullable();
            $table->timestamps();
        });

        // 5. Job Applications, Immutable Stage History & Auditable AI Screenings
        Schema::create('hr_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('consultancy_id')->nullable()->references('id')->on('hr_consultancies')->nullOnDelete();
            $table->foreignUuid('job_posting_id')->references('id')->on('hr_job_postings')->cascadeOnDelete();
            $table->foreignUuid('candidate_id')->references('id')->on('hr_candidates')->cascadeOnDelete();
            $table->foreignUuid('assigned_recruiter_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('stage', 40)->default('applied')->index();
            $table->string('source', 40)->default('manual');
            $table->json('answers_json')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->boolean('submitted_to_client')->default(false)->index();
            $table->timestamp('submitted_to_client_at')->nullable();
            $table->string('tracking_token', 64)->nullable()->unique();
            $table->timestamps();

            $table->unique(['job_posting_id', 'candidate_id'], 'hr_app_job_cand_unique');
        });

        Schema::create('hr_application_stage_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->references('id')->on('hr_applications')->cascadeOnDelete();
            $table->string('from_stage', 40)->nullable();
            $table->string('to_stage', 40);
            $table->foreignUuid('changed_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();
        });

        Schema::create('hr_candidate_screenings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('application_id')->references('id')->on('hr_applications')->cascadeOnDelete();
            $table->unsignedTinyInteger('match_score');
            $table->json('weights_used');
            $table->json('criteria_breakdown');
            $table->json('matched_skills')->nullable();
            $table->json('missing_skills')->nullable();
            $table->json('screening_questions')->nullable();
            $table->text('explanation');
            $table->string('scoring_version', 32)->default('v2.0-weighted');
            $table->string('model_name', 80)->default('deterministic-weighted');
            $table->string('recruiter_override_decision', 40)->nullable();
            $table->text('recruiter_override_reason')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // 6. Non-breaking Backfill: Populate normalized_email & hr_applications for any existing hr_candidates
        $existingCandidates = DB::table('hr_candidates')->get();
        foreach ($existingCandidates as $cand) {
            DB::table('hr_candidates')
                ->where('id', $cand->id)
                ->update([
                    'normalized_email' => strtolower(trim((string) $cand->email)),
                    'normalized_phone' => $cand->phone ? preg_replace('/\D+/', '', (string) $cand->phone) : null,
                ]);

            if ($cand->job_posting_id) {
                $appId = (string) Str::uuid();
                DB::table('hr_applications')->insertOrIgnore([
                    'id' => $appId,
                    'organization_id' => $cand->organization_id,
                    'job_posting_id' => $cand->job_posting_id,
                    'candidate_id' => $cand->id,
                    'stage' => $cand->stage ?: 'applied',
                    'source' => 'manual',
                    'tracking_token' => Str::random(40),
                    'created_at' => $cand->created_at ?? now(),
                    'updated_at' => $cand->updated_at ?? now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_candidate_screenings');
        Schema::dropIfExists('hr_application_stage_history');
        Schema::dropIfExists('hr_applications');
        Schema::dropIfExists('hr_candidate_consents');
        Schema::dropIfExists('hr_candidate_documents');

        Schema::table('hr_candidates', function (Blueprint $table) {
            $table->dropForeign(['consultancy_id']);
            $table->dropColumn([
                'consultancy_id', 'normalized_email', 'normalized_phone',
                'location', 'notice_period_days', 'current_ctc', 'source',
                'skills', 'parsed_profile',
            ]);
        });

        Schema::table('hr_job_postings', function (Blueprint $table) {
            $table->dropForeign(['consultancy_id']);
            $table->dropForeign(['hiring_manager_id']);
            $table->dropForeign(['approved_by']);
            $table->dropColumn([
                'consultancy_id', 'currency', 'hiring_manager_id',
                'approval_status', 'approved_by', 'approved_at', 'published_at',
                'scoring_weights', 'custom_questions', 'revision_number',
            ]);
        });

        Schema::dropIfExists('hr_service_assignments');
        Schema::dropIfExists('hr_client_contacts');
        Schema::dropIfExists('hr_consultancy_clients');
        Schema::dropIfExists('hr_consultancies');
    }
};
