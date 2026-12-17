<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_demo_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('full_name', 160);
            $table->string('work_email', 180)->index();
            $table->string('phone', 40);
            $table->string('organization_name', 180);
            $table->timestamp('demo_scheduled_at')->nullable()->index();
            $table->string('status', 30)->default('new')->index(); // new, scheduled, completed, cancelled
            $table->string('source', 60)->default('aprilo-hr-demo-page');
            $table->text('super_admin_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_demo_requests');
    }
};
