<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_onboarding_agreements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('checklist_id')->references('id')->on('hr_checklists')->cascadeOnDelete();
            $table->foreignUuid('checklist_item_id')->nullable()->references('id')->on('hr_checklist_items')->nullOnDelete();
            $table->foreignUuid('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('agreement_title', 180)->default('Employment & Confidentiality Agreement');
            $table->longText('agreement_body');
            $table->string('sign_token', 80)->unique();
            $table->string('status', 24)->default('sent'); // sent, signed
            $table->string('signed_by_name', 160)->nullable();
            $table->string('signed_email', 180)->nullable();
            $table->string('signed_ip', 64)->nullable();
            $table->string('signed_user_agent', 255)->nullable();
            $table->string('document_hash', 64)->nullable(); // SHA-256 tamper-evident hash
            $table->timestamp('signed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'checklist_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_onboarding_agreements');
    }
};
