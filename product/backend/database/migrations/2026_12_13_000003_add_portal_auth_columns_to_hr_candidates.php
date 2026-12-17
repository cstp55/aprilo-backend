<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_candidates', function (Blueprint $table): void {
            if (! Schema::hasColumn('hr_candidates', 'portal_password')) {
                $table->string('portal_password', 255)->nullable()->after('normalized_email');
            }
            if (! Schema::hasColumn('hr_candidates', 'portal_must_change_password')) {
                $table->boolean('portal_must_change_password')->default(false)->after('portal_password');
            }
            if (! Schema::hasColumn('hr_candidates', 'portal_password_generated_at')) {
                $table->timestamp('portal_password_generated_at')->nullable()->after('portal_must_change_password');
            }
            if (! Schema::hasColumn('hr_candidates', 'portal_reset_token')) {
                $table->string('portal_reset_token', 120)->nullable()->after('portal_password_generated_at');
            }
            if (! Schema::hasColumn('hr_candidates', 'portal_reset_expires_at')) {
                $table->timestamp('portal_reset_expires_at')->nullable()->after('portal_reset_token');
            }
            if (! Schema::hasColumn('hr_candidates', 'portal_last_login_at')) {
                $table->timestamp('portal_last_login_at')->nullable()->after('portal_reset_expires_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_candidates', function (Blueprint $table): void {
            foreach ([
                'portal_last_login_at',
                'portal_reset_expires_at',
                'portal_reset_token',
                'portal_password_generated_at',
                'portal_must_change_password',
                'portal_password',
            ] as $col) {
                if (Schema::hasColumn('hr_candidates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
