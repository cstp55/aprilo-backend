<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_candidates', function (Blueprint $table): void {
            if (! Schema::hasColumn('hr_candidates', 'ai_fit_category')) {
                $table->string('ai_fit_category', 32)->nullable()->after('ai_match_score')->index();
                // best_fit (>=80), strong_fit (65-79), potential_fit (50-64), low_fit (<50)
            }
            if (! Schema::hasColumn('hr_candidates', 'resume_file_path')) {
                $table->string('resume_file_path', 255)->nullable()->after('resume_text');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_candidates', function (Blueprint $table): void {
            foreach (['ai_fit_category', 'resume_file_path'] as $col) {
                if (Schema::hasColumn('hr_candidates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
