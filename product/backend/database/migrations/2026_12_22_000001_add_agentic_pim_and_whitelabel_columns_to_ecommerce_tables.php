<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_products', function (Blueprint $table): void {
            if (! Schema::hasColumn('ecommerce_products', 'vertical_type')) {
                $table->string('vertical_type', 32)->default('d2c')->after('sku')->index();
            }
            if (! Schema::hasColumn('ecommerce_products', 'category')) {
                $table->string('category', 120)->nullable()->after('vertical_type')->index();
            }
            if (! Schema::hasColumn('ecommerce_products', 'brand')) {
                $table->string('brand', 120)->nullable()->after('category');
            }
            if (! Schema::hasColumn('ecommerce_products', 'barcode')) {
                $table->string('barcode', 64)->nullable()->after('brand')->index();
            }
            if (! Schema::hasColumn('ecommerce_products', 'hsn_code')) {
                $table->string('hsn_code', 32)->nullable()->after('barcode');
            }
            if (! Schema::hasColumn('ecommerce_products', 'currency')) {
                $table->string('currency', 8)->default('INR')->after('price');
            }
            if (! Schema::hasColumn('ecommerce_products', 'compare_at_price')) {
                $table->decimal('compare_at_price', 10, 2)->nullable()->after('currency');
            }
            if (! Schema::hasColumn('ecommerce_products', 'unit_label')) {
                $table->string('unit_label', 40)->nullable()->after('inventory_quantity');
            }
            if (! Schema::hasColumn('ecommerce_products', 'min_order_qty')) {
                $table->unsignedInteger('min_order_qty')->default(1)->after('unit_label');
            }
            if (! Schema::hasColumn('ecommerce_products', 'image_url')) {
                $table->string('image_url', 500)->nullable()->after('min_order_qty');
            }
            if (! Schema::hasColumn('ecommerce_products', 'attributes_json')) {
                $table->json('attributes_json')->nullable()->after('raw_data');
            }
            if (! Schema::hasColumn('ecommerce_products', 'seo_tags_json')) {
                $table->json('seo_tags_json')->nullable()->after('attributes_json');
            }
            if (! Schema::hasColumn('ecommerce_products', 'ai_enrichment_status')) {
                $table->string('ai_enrichment_status', 24)->default('pending')->after('seo_tags_json')->index();
            }
            if (! Schema::hasColumn('ecommerce_products', 'agent_ready')) {
                $table->boolean('agent_ready')->default(true)->after('ai_enrichment_status')->index();
            }
        });

        if (! Schema::hasTable('ecommerce_store_apps')) {
            Schema::create('ecommerce_store_apps', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('organization_id')->unique()->constrained('organizations')->cascadeOnDelete();
                $table->string('slug', 120)->unique();
                $table->string('display_name', 160);
                $table->string('vertical', 32)->default('d2c')->index(); // grocery, restaurant, shopkeeper, distributor, d2c
                $table->string('tagline', 240)->nullable();
                $table->string('logo_url', 500)->nullable();
                $table->string('primary_color', 16)->default('#16A765');
                $table->string('accent_color', 16)->default('#172A35');
                $table->string('currency', 8)->default('INR');
                $table->boolean('cod_enabled')->default(true);
                $table->boolean('razorpay_enabled')->default(true);
                $table->boolean('whatsapp_order_enabled')->default(true);
                $table->boolean('delivery_enabled')->default(true);
                $table->decimal('min_order_amount', 10, 2)->default(0.00);
                $table->decimal('delivery_fee', 10, 2)->default(0.00);
                $table->json('serviceable_pincodes_json')->nullable();
                $table->json('config_json')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_store_apps');

        Schema::table('ecommerce_products', function (Blueprint $table): void {
            $cols = [
                'agent_ready', 'ai_enrichment_status', 'seo_tags_json', 'attributes_json',
                'image_url', 'min_order_qty', 'unit_label', 'compare_at_price', 'currency',
                'hsn_code', 'barcode', 'brand', 'category', 'vertical_type',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('ecommerce_products', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
