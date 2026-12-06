<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_workflow_definitions', function (Blueprint $table): void {
            if (! Schema::hasColumn('hr_workflow_definitions', 'category')) {
                $table->string('category', 40)->default('recruitment')->after('name')->index();
            }
            if (! Schema::hasColumn('hr_workflow_definitions', 'description')) {
                $table->text('description')->nullable()->after('category');
            }
            if (! Schema::hasColumn('hr_workflow_definitions', 'steps_json')) {
                $table->json('steps_json')->nullable()->after('actions_json');
            }
        });

        Schema::table('hr_hiring_requirements', function (Blueprint $table): void {
            if (! Schema::hasColumn('hr_hiring_requirements', 'workflow_definition_id')) {
                $table->foreignUuid('workflow_definition_id')
                    ->nullable()
                    ->after('consultancy_client_id')
                    ->references('id')
                    ->on('hr_workflow_definitions')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('hr_hiring_requirements', 'workflow_steps_snapshot')) {
                $table->json('workflow_steps_snapshot')->nullable()->after('ai_extraction_meta');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_hiring_requirements', function (Blueprint $table): void {
            if (Schema::hasColumn('hr_hiring_requirements', 'workflow_definition_id')) {
                $table->dropForeign(['workflow_definition_id']);
                $table->dropColumn('workflow_definition_id');
            }
            if (Schema::hasColumn('hr_hiring_requirements', 'workflow_steps_snapshot')) {
                $table->dropColumn('workflow_steps_snapshot');
            }
        });

        Schema::table('hr_workflow_definitions', function (Blueprint $table): void {
            foreach (['steps_json', 'description', 'category'] as $col) {
                if (Schema::hasColumn('hr_workflow_definitions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
