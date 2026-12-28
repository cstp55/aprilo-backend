<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_automation_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('name', 160);
            $table->string('trigger_event', 64); // lead.created, lead.qualified, cart.abandoned, order.placed, deal.stage_changed
            $table->json('conditions')->nullable(); // [{ field, operator, value }]
            $table->json('actions'); // [{ type, config }]
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('executions_count')->default(0);
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
            $table->index(['organization_id', 'trigger_event', 'is_active'], 'sales_auto_org_trigger_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_automation_rules');
    }
};
