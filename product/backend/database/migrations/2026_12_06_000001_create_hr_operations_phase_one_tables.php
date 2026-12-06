<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32)->nullable();
            $table->foreignUuid('head_user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('hr_employee_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('department_id')->nullable()->references('id')->on('hr_departments')->nullOnDelete();
            $table->foreignUuid('manager_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('designation')->nullable();
            $table->string('employment_type', 32)->default('full_time'); // full_time, part_time, contract, intern
            $table->string('work_mode', 32)->default('onsite'); // onsite, hybrid, remote
            $table->string('work_location')->nullable();
            $table->date('joining_date')->nullable();
            $table->date('probation_end_date')->nullable();
            $table->date('exit_date')->nullable();
            $table->string('employment_status', 32)->default('active')->index(); // active, probation, notice_period, exited, suspended
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 40)->nullable();
            $table->string('pan_number', 32)->nullable();
            $table->string('uan_number', 32)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_leave_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 20);
            $table->decimal('annual_quota', 5, 1)->default(12.0);
            $table->boolean('is_paid')->default(true);
            $table->boolean('requires_document')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        Schema::create('hr_leave_balances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('leave_type_id')->references('id')->on('hr_leave_types')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('allocated_days', 5, 1)->default(0.0);
            $table->decimal('used_days', 5, 1)->default(0.0);
            $table->timestamps();

            $table->unique(['user_id', 'leave_type_id', 'year']);
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreignUuid('leave_type_id')->nullable()->after('user_id')->references('id')->on('hr_leave_types')->nullOnDelete();
            $table->decimal('days_count', 5, 1)->default(1.0)->after('end_date');
            $table->boolean('is_half_day')->default(false)->after('days_count');
            $table->text('rejection_reason')->nullable()->after('status');
            $table->string('source_channel', 32)->default('web')->after('rejection_reason');
            $table->timestamp('reviewed_at')->nullable()->after('approved_by');
        });

        Schema::table('wfh_requests', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable()->after('status');
            $table->string('source_channel', 32)->default('web')->after('rejection_reason');
            $table->timestamp('reviewed_at')->nullable()->after('approved_by');
        });

        Schema::create('hr_special_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('request_number', 40)->unique();
            $table->string('category', 50)->index();
            $table->string('subject');
            $table->text('description');
            $table->string('priority', 20)->default('normal'); // low, normal, high, urgent
            $table->boolean('is_confidential')->default(false);
            $table->string('status', 32)->default('open')->index(); // open, in_review, approved, rejected, completed
            $table->foreignUuid('assigned_to')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->text('resolution_notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_special_requests');

        Schema::table('wfh_requests', function (Blueprint $table) {
            $table->dropColumn(['rejection_reason', 'source_channel', 'reviewed_at']);
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign(['leave_type_id']);
            $table->dropColumn(['leave_type_id', 'days_count', 'is_half_day', 'rejection_reason', 'source_channel', 'reviewed_at']);
        });

        Schema::dropIfExists('hr_leave_balances');
        Schema::dropIfExists('hr_leave_types');
        Schema::dropIfExists('hr_employee_profiles');
        Schema::dropIfExists('hr_departments');
    }
};
