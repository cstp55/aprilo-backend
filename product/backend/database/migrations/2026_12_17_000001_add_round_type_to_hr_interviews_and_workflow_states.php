<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_interviews', function (Blueprint $table): void {
            if (! Schema::hasColumn('hr_interviews', 'round_type')) {
                $table->string('round_type', 40)->default('technical_round')->after('round_name')->index();
            }
        });

        Schema::table('hr_workflow_candidate_states', function (Blueprint $table): void {
            if (! Schema::hasColumn('hr_workflow_candidate_states', 'interview_meta_json')) {
                $table->json('interview_meta_json')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_workflow_candidate_states', function (Blueprint $table): void {
            if (Schema::hasColumn('hr_workflow_candidate_states', 'interview_meta_json')) {
                $table->dropColumn('interview_meta_json');
            }
        });

        Schema::table('hr_interviews', function (Blueprint $table): void {
            if (Schema::hasColumn('hr_interviews', 'round_type')) {
                $table->dropIndex(['round_type']);
                $table->dropColumn('round_type');
            }
        });
    }
};
