<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Organization Holiday Calendar (shared with Employee Portal)
        Schema::create('hr_holidays', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 140);
            $table->date('holiday_date');
            $table->unsignedSmallInteger('year')->index();
            $table->string('type', 32)->default('national'); // national, regional, company, optional
            $table->string('location', 120)->nullable();
            $table->boolean('is_optional')->default(false);
            $table->string('description', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'holiday_date', 'name']);
            $table->index(['organization_id', 'year']);
        });

        // 2. Employee Payslips & Tax Breakdown (HR approval -> release -> Employee Portal)
        Schema::create('hr_payslips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('payslip_number', 48);
            $table->unsignedSmallInteger('pay_year');
            $table->unsignedTinyInteger('pay_month'); // 1..12
            $table->string('currency', 10)->default('INR');
            $table->string('tax_regime', 16)->default('new'); // new, old
            $table->unsignedBigInteger('basic_salary')->default(0);
            $table->unsignedBigInteger('hra')->default(0);
            $table->unsignedBigInteger('special_allowance')->default(0);
            $table->unsignedBigInteger('bonus_or_reimbursements')->default(0);
            $table->unsignedBigInteger('gross_pay')->default(0);
            $table->unsignedBigInteger('pf_deduction')->default(0);
            $table->unsignedBigInteger('professional_tax')->default(0);
            $table->unsignedBigInteger('tds_tax')->default(0);
            $table->unsignedBigInteger('other_deductions')->default(0);
            $table->unsignedBigInteger('total_deductions')->default(0);
            $table->unsignedBigInteger('net_pay')->default(0);
            $table->unsignedTinyInteger('working_days')->default(22);
            $table->unsignedTinyInteger('paid_days')->default(22);
            $table->string('status', 28)->default('pending_approval')->index(); // draft, pending_approval, approved, released
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'pay_year', 'pay_month'], 'hr_payslip_org_user_period_uniq');
            $table->index(['organization_id', 'status']);
        });

        // 3. Employee Extra Expenses & Reimbursement Claims
        Schema::create('hr_expense_claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('claim_number', 40);
            $table->string('title', 160);
            $table->string('category', 40)->default('travel'); // travel, meals, equipment, medical, software, client_entertainment, other
            $table->date('expense_date');
            $table->unsignedBigInteger('amount');
            $table->string('currency', 10)->default('INR');
            $table->string('receipt_reference', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 28)->default('pending')->index(); // pending, approved, rejected, reimbursed
            $table->foreignUuid('reviewed_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamp('reimbursed_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'claim_number']);
            $table->index(['organization_id', 'user_id', 'status']);
        });

        // 4. Employee Insurance Onboarding & Coverage Policies
        Schema::create('hr_employee_insurances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('provider_name', 140);
            $table->string('policy_number', 80)->nullable();
            $table->string('plan_name', 140)->default('Group Health Insurance');
            $table->string('coverage_type', 40)->default('health'); // health, life, accidental, family_floater
            $table->unsignedBigInteger('sum_insured')->default(500000);
            $table->unsignedBigInteger('employer_premium')->default(0);
            $table->unsignedBigInteger('employee_premium')->default(0);
            $table->string('currency', 10)->default('INR');
            $table->json('dependents_json')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->string('status', 32)->default('pending_enrollment')->index(); // pending_enrollment, active, expired, cancelled
            $table->string('ecard_url', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('managed_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_insurances');
        Schema::dropIfExists('hr_expense_claims');
        Schema::dropIfExists('hr_payslips');
        Schema::dropIfExists('hr_holidays');
    }
};
