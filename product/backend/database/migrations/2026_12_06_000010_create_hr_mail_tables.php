<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_mail_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 30)->default('imap'); // imap, gmail_imap, outlook_imap, inbound_webhook
            $table->string('email_address', 180);
            $table->string('imap_host', 180)->nullable();
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('encryption', 16)->default('ssl'); // ssl, tls, none
            $table->string('username', 180)->nullable();
            $table->text('password_encrypted')->nullable(); // Always Crypt::encryptString()
            $table->string('mailbox_folder', 80)->default('INBOX');
            $table->string('webhook_secret', 80)->unique();
            $table->boolean('sync_enabled')->default(true);
            $table->string('status', 30)->default('pending_approval'); // pending_approval, connected, error, disabled
            $table->foreignUuid('hr_read_approved_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamp('hr_read_approved_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_mail_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mail_connection_id')->references('id')->on('hr_mail_connections')->cascadeOnDelete();
            $table->string('message_uid', 190);
            $table->string('from_name', 160)->nullable();
            $table->string('from_email', 180);
            $table->string('subject', 255);
            $table->text('body_preview')->nullable();
            $table->longText('body_text')->nullable();
            $table->string('category', 40)->default('general_hr');
            // job_application, leave_request, onboarding_kyc, payroll_benefits, asset_it_request, employee_grievance, general_hr
            $table->string('priority', 20)->default('normal'); // urgent, high, normal, low
            $table->text('ai_summary')->nullable();
            $table->string('suggested_action', 200)->nullable();
            $table->decimal('classification_confidence', 4, 2)->default(0.85);
            $table->boolean('is_read')->default(false);
            $table->string('triage_status', 30)->default('new'); // new, reviewed, actioned, archived
            $table->timestamp('received_at')->index();
            $table->timestamps();

            $table->unique(['organization_id', 'message_uid']);
            $table->index(['organization_id', 'category', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_mail_messages');
        Schema::dropIfExists('hr_mail_connections');
    }
};
