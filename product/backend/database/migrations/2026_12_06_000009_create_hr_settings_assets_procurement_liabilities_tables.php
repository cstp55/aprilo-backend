<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. HR Organization Settings, Branding & Demo/Subscription Gate
        Schema::create('hr_organization_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('company_display_name', 160)->nullable();
            $table->string('company_tagline', 200)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('primary_color', 20)->default('#059669');
            $table->string('secondary_color', 20)->default('#0f172a');
            $table->string('signatory_name', 120)->nullable();
            $table->string('signatory_title', 120)->nullable();
            $table->string('company_address', 255)->nullable();
            $table->string('registration_number', 80)->nullable(); // Udyam / CIN / GST
            $table->string('subscription_status', 30)->default('active'); // active, demo_active, demo_expired, suspended
            $table->timestamp('demo_expires_at')->nullable();
            $table->string('activation_request_status', 30)->default('none'); // none, pending, approved, rejected
            $table->text('activation_request_note')->nullable();
            $table->timestamp('activation_requested_at')->nullable();
            $table->text('super_admin_response_message')->nullable();
            $table->timestamp('super_admin_responded_at')->nullable();
            $table->json('connector_settings')->nullable();
            $table->timestamps();
        });

        // 2. Vendor Master (shared across procurement & asset maintenance)
        Schema::create('hr_vendors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('category', 60)->default('it_hardware');
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_email', 160)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('gst_or_tax_id', 60)->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        // 3. Procurement & Purchase Orders
        Schema::create('hr_purchase_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vendor_id')->nullable()->references('id')->on('hr_vendors')->nullOnDelete();
            $table->foreignUuid('requested_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('po_number', 40);
            $table->string('title', 180);
            $table->string('asset_category', 50)->default('it_equipment');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_cost')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('currency', 10)->default('INR');
            $table->boolean('inventory_checked')->default(true);
            $table->unsignedInteger('available_stock_at_request')->default(0);
            $table->string('status', 32)->default('requested');
            // requested -> dept_approved -> budget_approved -> po_issued -> goods_received -> completed / rejected
            $table->json('line_items')->nullable();
            $table->text('justification')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'po_number']);
            $table->index(['organization_id', 'status']);
        });

        // 4. Company Asset Master
        Schema::create('hr_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vendor_id')->nullable()->references('id')->on('hr_vendors')->nullOnDelete();
            $table->foreignUuid('purchase_order_id')->nullable()->references('id')->on('hr_purchase_orders')->nullOnDelete();
            $table->foreignUuid('assigned_to_user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->foreignUuid('department_id')->nullable()->references('id')->on('hr_departments')->nullOnDelete();
            $table->string('asset_code', 40);
            $table->string('name', 160);
            $table->string('category', 50)->default('it_equipment');
            // it_equipment, mobile_devices, office_equipment, furniture, network_equipment, facilities, software_assets, other
            $table->string('manufacturer', 100)->nullable();
            $table->string('model_name', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->date('purchase_date')->nullable();
            $table->unsignedBigInteger('purchase_cost')->default(0);
            $table->unsignedBigInteger('current_book_value')->default(0);
            $table->string('currency', 10)->default('INR');
            $table->date('warranty_expiry_date')->nullable();
            $table->string('location', 120)->nullable();
            $table->string('condition', 30)->default('good'); // new, good, fair, damaged
            $table->string('status', 32)->default('in_stock');
            // requested, in_stock, assigned, under_maintenance, returned, retired, disposed
            $table->timestamp('assigned_at')->nullable();
            $table->boolean('employee_acknowledged')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'asset_code']);
            $table->index(['organization_id', 'category', 'status']);
            $table->index(['organization_id', 'assigned_to_user_id']);
        });

        // 5. Immutable Asset Lifecycle Audit Ledger
        Schema::create('hr_asset_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->references('id')->on('hr_assets')->cascadeOnDelete();
            $table->foreignUuid('actor_user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->foreignUuid('employee_user_id')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->string('event_type', 40); // registered, assigned, acknowledged, transferred, maintenance, returned, retired, disposed
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'asset_id']);
        });

        // 6. Employee Recoverables & Liabilities
        Schema::create('hr_employee_liabilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->nullable()->references('id')->on('hr_assets')->nullOnDelete();
            $table->string('liability_type', 40); // salary_advance, employee_loan, unreturned_asset, expense_advance, notice_recovery
            $table->string('reference_code', 40);
            $table->unsignedBigInteger('original_amount')->default(0);
            $table->unsignedBigInteger('recovered_amount')->default(0);
            $table->unsignedBigInteger('outstanding_amount')->default(0);
            $table->string('currency', 10)->default('INR');
            $table->date('due_date')->nullable();
            $table->string('status', 30)->default('active'); // active, partially_recovered, settled, waived
            $table->text('notes')->nullable();
            $table->foreignUuid('approved_by')->nullable()->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'reference_code']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_liabilities');
        Schema::dropIfExists('hr_asset_events');
        Schema::dropIfExists('hr_assets');
        Schema::dropIfExists('hr_purchase_orders');
        Schema::dropIfExists('hr_vendors');
        Schema::dropIfExists('hr_organization_settings');
    }
};
