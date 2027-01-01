<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_tenant_profiles', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $t->string('tenant_code', 32)->unique();
            $t->string('business_name');
            $t->string('primary_contact_email')->nullable();
            $t->string('primary_contact_phone', 32)->nullable();
            $t->string('primary_domain')->nullable();
            $t->string('deployment_tier', 32)->default('shared');
            $t->string('status', 32)->default('active');
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->unique('organization_id');
        });

        Schema::create('platform_features', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $t->string('feature_code', 120)->unique();
            $t->string('module_code', 80)->nullable();
            $t->string('name');
            $t->string('feature_type', 16)->default('boolean');
            $t->json('default_value_json')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('platform_plan_features', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('plan_id')->constrained('plans')->cascadeOnDelete();
            $t->foreignUuid('feature_id')->constrained('platform_features')->cascadeOnDelete();
            $t->json('value_json')->nullable();
            $t->timestamps();
            $t->unique(['plan_id', 'feature_id']);
        });

        Schema::create('platform_feature_overrides', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $t->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $t->string('feature_code', 120);
            $t->json('override_value_json')->nullable();
            $t->string('outlet_code', 64)->nullable();
            $t->string('reason')->nullable();
            $t->foreignUuid('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'product_id', 'feature_code'], 'pfo_org_prod_feat_idx');
        });

        Schema::create('platform_deployments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('deployment_code', 32)->unique();
            $t->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $t->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $t->string('deployment_type', 32)->default('shared');
            $t->string('environment', 32)->default('production');
            $t->string('region', 64)->nullable();
            $t->string('primary_domain')->nullable();
            $t->string('core_version', 32)->nullable();
            $t->string('database_mode', 32)->default('shared');
            $t->string('status', 32)->default('active');
            $t->timestamp('last_heartbeat_at')->nullable();
            $t->json('metadata_json')->nullable();
            $t->timestamps();
        });

        Schema::create('platform_licences', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $t->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $t->foreignUuid('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $t->foreignUuid('deployment_id')->nullable()->constrained('platform_deployments')->nullOnDelete();
            $t->string('licence_key', 64)->unique();
            $t->unsignedInteger('licence_version')->default(1);
            $t->string('status', 32)->default('active');
            $t->string('signing_kid', 64);
            $t->json('snapshot_payload_json');
            $t->longText('payload_b64');
            $t->string('signature_b64', 255);
            $t->timestamp('issued_at');
            $t->timestamp('valid_until')->nullable();
            $t->timestamp('grace_until')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revocation_reason')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'product_id', 'licence_version'], 'pl_org_prod_ver_uq');
        });

        Schema::create('platform_licence_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('licence_id')->constrained('platform_licences')->cascadeOnDelete();
            $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $t->string('event_type', 48);
            $t->foreignUuid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reason')->nullable();
            $t->json('metadata_json')->nullable();
            $t->timestamps();
            $t->index(['licence_id', 'event_type']);
        });

        Schema::create('platform_extensions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('extension_code', 120)->unique();
            $t->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $t->string('name');
            $t->string('vendor')->default('aprilo');
            $t->string('extension_type', 32)->default('first_party');
            $t->string('runtime_mode', 32)->default('in_process');
            $t->string('required_entitlement', 120)->nullable();
            $t->unsignedBigInteger('monthly_price')->default(0);
            $t->string('currency', 3)->default('INR');
            $t->string('status', 32)->default('draft');
            $t->boolean('is_public_marketplace')->default(false);
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('platform_extension_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('extension_id')->constrained('platform_extensions')->cascadeOnDelete();
            $t->string('version', 32);
            $t->string('core_min_version', 32)->nullable();
            $t->string('core_max_version', 32)->nullable();
            $t->string('package_uri')->nullable();
            $t->string('checksum_sha256', 64)->nullable();
            $t->json('manifest_json')->nullable();
            $t->json('permissions_json')->nullable();
            $t->json('dependencies_json')->nullable();
            $t->string('status', 32)->default('draft');
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['extension_id', 'version']);
        });

        Schema::create('platform_extension_installations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $t->foreignUuid('deployment_id')->nullable()->constrained('platform_deployments')->nullOnDelete();
            $t->foreignUuid('extension_id')->constrained('platform_extensions')->cascadeOnDelete();
            $t->foreignUuid('extension_version_id')->constrained('platform_extension_versions')->cascadeOnDelete();
            $t->string('status', 32)->default('inactive');
            $t->json('configuration_json')->nullable();
            $t->foreignUuid('activated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('activated_at')->nullable();
            $t->timestamp('deactivated_at')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'extension_id'], 'pei_org_ext_uq');
        });
    }

    public function down(): void
    {
        foreach ([
            'platform_extension_installations', 'platform_extension_versions', 'platform_extensions',
            'platform_licence_events', 'platform_licences', 'platform_deployments',
            'platform_feature_overrides', 'platform_plan_features', 'platform_features',
            'platform_tenant_profiles',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
