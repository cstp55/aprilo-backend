<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_channels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('type', 32); // whatsapp, web, webhook
            $table->string('label', 120);
            $table->boolean('is_active')->default(true);
            $table->string('phone_number_id', 120)->nullable()->index();
            $table->string('waba_id', 120)->nullable();
            $table->text('access_token_encrypted')->nullable();
            $table->text('app_secret_encrypted')->nullable();
            $table->string('verify_token', 120)->nullable();
            $table->string('widget_public_key', 120)->nullable()->unique();
            $table->string('inbound_webhook_key', 120)->nullable()->unique();
            $table->json('allowed_origins')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->index(['organization_id', 'type']);
        });

        Schema::create('sales_qualification_flows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('name', 160);
            $table->string('vertical', 32)->default('b2b'); // ecommerce, b2b
            $table->boolean('is_active')->default(true);
            $table->text('system_prompt');
            $table->text('greeting_text');
            $table->text('handoff_message');
            $table->json('required_fields');
            $table->unsignedTinyInteger('hot_threshold')->default(70);
            $table->unsignedTinyInteger('warm_threshold')->default(40);
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->index(['organization_id', 'is_active']);
        });

        Schema::create('sales_pipeline_stages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('name', 80);
            $table->string('slug', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('color', 32)->default('#0F52BA');
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'position']);
        });

        Schema::create('sales_conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('lead_id')->index();
            $table->string('channel', 32)->default('whatsapp'); // whatsapp, web, meta_lead_ad, webhook
            $table->string('status', 32)->default('open'); // open, qualified, handoff, closed
            $table->boolean('ai_paused')->default(false);
            $table->string('current_step', 80)->default('greeting');
            $table->json('extracted_data')->nullable();
            $table->uuid('assigned_user_id')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->foreign('lead_id')
                ->references('id')
                ->on('marketing_leads')
                ->cascadeOnDelete();
            $table->index(['organization_id', 'last_message_at']);
        });

        Schema::create('sales_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('conversation_id')->index();
            $table->string('direction', 16); // inbound, outbound
            $table->string('sender', 16); // lead, ai, rep, system
            $table->uuid('sender_user_id')->nullable();
            $table->text('body');
            $table->string('external_message_id', 160)->nullable();
            $table->string('status', 24)->default('sent'); // queued, sent, delivered, read, failed
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->foreign('conversation_id')
                ->references('id')
                ->on('sales_conversations')
                ->cascadeOnDelete();
            $table->unique(['organization_id', 'external_message_id']);
        });

        Schema::create('sales_deals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('lead_id')->index();
            $table->uuid('conversation_id')->nullable()->unique();
            $table->uuid('stage_id')->index();
            $table->uuid('owner_user_id')->nullable();
            $table->string('title', 180);
            $table->unsignedBigInteger('estimated_value')->default(0);
            $table->string('currency', 8)->default('INR');
            $table->unsignedTinyInteger('lead_score')->default(0);
            $table->string('score_tier', 16)->default('cold'); // hot, warm, cold
            $table->text('ai_summary')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->foreign('lead_id')
                ->references('id')
                ->on('marketing_leads')
                ->cascadeOnDelete();
            $table->foreign('conversation_id')
                ->references('id')
                ->on('sales_conversations')
                ->nullOnDelete();
            $table->foreign('stage_id')
                ->references('id')
                ->on('sales_pipeline_stages');
            $table->index(['organization_id', 'score_tier']);
        });

        Schema::create('sales_drip_sequences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('name', 160);
            $table->string('vertical', 32)->default('b2b');
            $table->string('trigger_event', 48)->default('lead_created'); // lead_created, lead_idle, deal_qualified
            $table->boolean('is_active')->default(true);
            $table->json('steps'); // [{ delay_minutes, channel, message_template, template_name }]
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->index(['organization_id', 'trigger_event', 'is_active'], 'sales_drips_org_trigger_active_idx');
        });

        Schema::create('sales_drip_enrollments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('sequence_id')->index();
            $table->uuid('lead_id')->index();
            $table->uuid('conversation_id')->nullable();
            $table->unsignedSmallInteger('current_step_index')->default(0);
            $table->string('status', 24)->default('active'); // active, completed, paused, cancelled
            $table->timestamp('next_run_at')->nullable()->index();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->foreign('sequence_id')
                ->references('id')
                ->on('sales_drip_sequences')
                ->cascadeOnDelete();
            $table->foreign('lead_id')
                ->references('id')
                ->on('marketing_leads')
                ->cascadeOnDelete();
            $table->unique(['sequence_id', 'lead_id']);
        });

        Schema::create('sales_webhook_endpoints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('url', 500);
            $table->string('secret', 120);
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
        });

        Schema::create('sales_webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('endpoint_id')->index();
            $table->string('event', 64);
            $table->json('payload');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->text('response_body')->nullable();
            $table->boolean('success')->default(false);
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->foreign('endpoint_id')
                ->references('id')
                ->on('sales_webhook_endpoints')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_webhook_deliveries');
        Schema::dropIfExists('sales_webhook_endpoints');
        Schema::dropIfExists('sales_drip_enrollments');
        Schema::dropIfExists('sales_drip_sequences');
        Schema::dropIfExists('sales_deals');
        Schema::dropIfExists('sales_messages');
        Schema::dropIfExists('sales_conversations');
        Schema::dropIfExists('sales_pipeline_stages');
        Schema::dropIfExists('sales_qualification_flows');
        Schema::dropIfExists('sales_channels');
    }
};
