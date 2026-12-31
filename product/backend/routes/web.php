<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminConsoleController;
use App\Http\Controllers\Admin\EcommerceAdminController;
use App\Http\Controllers\Admin\EmployeeSelfServiceController;
use App\Http\Controllers\Admin\HrAdminController;
use App\Http\Controllers\Admin\HrSourceSettingsController;
use App\Http\Controllers\Admin\HrWorkspaceApiController;
use App\Http\Controllers\Admin\RoleManagementController;
use App\Http\Controllers\Admin\SalesAdminController;
use App\Http\Controllers\Admin\SuperAdminController;
use App\Http\Controllers\Admin\WhatsAppCampaignController;
use App\Http\Controllers\Admin\AgentSupportController;
use App\Http\Controllers\Admin\ProductManagementController;
use App\Http\Controllers\Admin\SupportAdminController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\PaymentLinkController;
use App\Http\Controllers\PublicPaymentLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('admin.login');
});

Route::get('/login', function () {
    return redirect()->route('admin.login');
})->name('login');

Route::get('/admin/sso', [\App\Http\Controllers\Admin\SsoController::class, 'authenticate'])->name('admin.sso');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.submit');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    Route::middleware('auth')->group(function (): void {
        // Base / Dynamic Dashboard
        Route::get('/', [AdminConsoleController::class, 'dashboard'])->name('dashboard');
        Route::get('/chat', function () { return redirect()->route('admin.dashboard', ['tab' => 'inbox']); })->name('chat');
        Route::get('/agents', [AgentSupportController::class, 'index'])->name('agents');
        Route::post('/agents', [AgentSupportController::class, 'store'])->name('agents.store');
        Route::patch('/agents/{agentSupport}', [AgentSupportController::class, 'update'])->name('agents.update');
        Route::delete('/agents/{agentSupport}', [AgentSupportController::class, 'destroy'])->name('agents.destroy');

        // Super Admin Platform Routes
        Route::prefix('super')->name('super.')->group(function (): void {
            Route::get('/dashboard', [SuperAdminController::class, 'dashboard'])->name('dashboard');
            Route::patch('/hr-demo-requests/{demoRequest}', [SuperAdminController::class, 'updateHrDemoRequestStatus'])->name('hr-demo-requests.update');
            Route::get('/organizations', [SuperAdminController::class, 'organizations'])->name('organizations');
            Route::post('/organizations', [SuperAdminController::class, 'storeOrganization'])->name('organizations.store');
            Route::get('/organizations/{organization}', [SuperAdminController::class, 'organizationDetails'])->name('organizations.show');
            Route::get('/organizations/{organization}/widget', [SuperAdminController::class, 'organizationWidget'])->name('organizations.widget');
            Route::patch('/organizations/{organization}/widget', [SuperAdminController::class, 'updateOrganizationWidget'])->name('organizations.widget.update');
            Route::post('/organizations/{organization}/widget/rotate-key', [SuperAdminController::class, 'rotateOrganizationWidgetKey'])->name('organizations.widget.rotate-key');
            Route::get('/organizations/{organization}/knowledge', [SuperAdminController::class, 'organizationKnowledge'])->name('organizations.knowledge');
            Route::post('/organizations/{organization}/knowledge', [SuperAdminController::class, 'storeOrganizationKnowledge'])->name('organizations.knowledge.store');
            Route::patch('/organizations/{organization}/owners/{user}/credentials', [SuperAdminController::class, 'updateOwnerCredentials'])->name('organizations.owners.credentials');
            Route::patch('/organizations/{organization}', [SuperAdminController::class, 'updateOrgStatus'])->name('organizations.update');
            Route::get('/organizations/{organization}/subscriptions', [SuperAdminController::class, 'subscriptionAccess'])->name('organizations.subscriptions');
            Route::post('/organizations/{organization}/subscriptions', [SuperAdminController::class, 'grantSubscription'])->name('organizations.subscriptions.store');
            Route::patch('/organizations/{organization}/subscriptions/{subscription}/payment-status', [SuperAdminController::class, 'updatePaymentStatus'])->name('organizations.subscriptions.payment-status');
            Route::get('/revenue', [SuperAdminController::class, 'revenue'])->name('revenue');
            Route::get('/analytics', [SuperAdminController::class, 'analytics'])->name('analytics');
            Route::post('/analytics/refresh', [SuperAdminController::class, 'refreshAnalytics'])->name('analytics.refresh');
            Route::get('/monitoring', [SuperAdminController::class, 'chatMonitoring'])->name('monitoring');
            Route::post('/monitoring/sync-firebase', [SuperAdminController::class, 'syncFirebaseMonitoring'])->name('monitoring.sync-firebase');
            Route::get('/organizations/{organization}/monitoring', [SuperAdminController::class, 'organizationChatMonitoring'])->name('organizations.monitoring');
            Route::post('/organizations/{organization}/toggle-widget', [SuperAdminController::class, 'toggleOrganizationWidget'])->name('organizations.toggle-widget');
            Route::get('/logs', [SuperAdminController::class, 'logs'])->name('logs');
            Route::get('/cache', [SuperAdminController::class, 'cache'])->name('cache');
            Route::post('/cache/clear', [SuperAdminController::class, 'clearCache'])->name('cache.clear');
            // WhatsApp & Product Marketing Campaigns Hub
            Route::get('/whatsapp-campaigns', [WhatsAppCampaignController::class, 'index'])->name('whatsapp-campaigns');
            Route::get('/whatsapp-campaigns/templates', [WhatsAppCampaignController::class, 'templates'])->name('whatsapp-campaigns.templates');
            Route::post('/whatsapp-campaigns', [WhatsAppCampaignController::class, 'store'])->name('whatsapp-campaigns.store');
            Route::post('/whatsapp-campaigns/{campaign}/resend', [WhatsAppCampaignController::class, 'resend'])->name('whatsapp-campaigns.resend');
            Route::post('/marketing/ai-generate', [WhatsAppCampaignController::class, 'generateAiCopy'])->name('marketing.ai-generate');
            Route::post('/marketing/leads', [WhatsAppCampaignController::class, 'storeLead'])->name('marketing.leads.store');
            Route::patch('/marketing/leads/{lead}/status', [WhatsAppCampaignController::class, 'updateLeadStatus'])->name('marketing.leads.status');
            Route::delete('/marketing/leads/{lead}', [WhatsAppCampaignController::class, 'destroyLead'])->name('marketing.leads.destroy');
            Route::post('/marketing/trigger-cron', [WhatsAppCampaignController::class, 'triggerWeeklyCron'])->name('marketing.trigger-cron');

            // Payment Link Generator & User Checkout Tracking
            Route::get('/payment-links', [PaymentLinkController::class, 'index'])->name('payment-links');
            Route::post('/payment-links', [PaymentLinkController::class, 'store'])->name('payment-links.store');
            Route::get('/payment-links/{paymentLink}', [PaymentLinkController::class, 'show'])->name('payment-links.show');
            Route::patch('/payment-links/{paymentLink}/status', [PaymentLinkController::class, 'updateStatus'])->name('payment-links.status');
            Route::delete('/payment-links/{paymentLink}', [PaymentLinkController::class, 'destroy'])->name('payment-links.destroy');

            // Products & Permissions Catalog Management
            Route::get('/products', [ProductManagementController::class, 'index'])->name('products');
            Route::get('/products/create', [ProductManagementController::class, 'create'])->name('products.create');
            Route::post('/products', [ProductManagementController::class, 'store'])->name('products.store');
            Route::get('/products/{product}/edit', [ProductManagementController::class, 'edit'])->name('products.edit');
            Route::patch('/products/{product}', [ProductManagementController::class, 'update'])->name('products.update');
            Route::post('/organizations/{organization}/products', [ProductManagementController::class, 'assignOrganizationProduct'])->name('organizations.products.store');
            Route::delete('/organizations/{organization}/products/{product}', [ProductManagementController::class, 'revokeOrganizationProduct'])->name('organizations.products.destroy');
        });
        Route::get('/super', function () { return redirect()->route('admin.super.dashboard'); })->name('super');

        // Aprilo Sales Console Routes
        Route::prefix('sales')->name('sales.')->group(function (): void {
            Route::get('/', [SalesAdminController::class, 'dashboard'])->name('dashboard');
        });

        // E-commerce Routes
        Route::prefix('ecommerce')->name('ecommerce.')->group(function (): void {
            Route::get('/', [EcommerceAdminController::class, 'dashboard'])->name('dashboard');
            Route::get('/platforms', [EcommerceAdminController::class, 'platforms'])->name('platforms');
            Route::post('/platforms', [EcommerceAdminController::class, 'storePlatform'])->name('platforms.store');
            Route::get('/products', [EcommerceAdminController::class, 'products'])->name('products');
            Route::post('/products/{connection}/sync', [EcommerceAdminController::class, 'syncProducts'])->name('products.sync');
            Route::get('/orders', [EcommerceAdminController::class, 'orders'])->name('orders');
            Route::post('/orders/{connection}/sync', [EcommerceAdminController::class, 'syncOrders'])->name('orders.sync');
            Route::post('/embeddings/{connection}/refresh', [EcommerceAdminController::class, 'refreshEmbeddings'])->name('embeddings.refresh');
            Route::get('/licenses', [EcommerceAdminController::class, 'licenses'])->name('licenses');
            Route::post('/licenses', [EcommerceAdminController::class, 'storeLicense'])->name('licenses.store');
        });

        // Role & Permission Management Routes
        Route::prefix('roles')->name('roles')->group(function (): void {
            Route::get('/', [RoleManagementController::class, 'index']);
            Route::get('/create', [RoleManagementController::class, 'create'])->name('.create');
            Route::post('/', [RoleManagementController::class, 'store'])->name('.store');
            Route::get('/{role}/edit', [RoleManagementController::class, 'edit'])->name('.edit');
            Route::patch('/{role}', [RoleManagementController::class, 'update'])->name('.update');
            Route::post('/users/{user}/assign', [RoleManagementController::class, 'assignUserRole'])->name('.assign');
        });

        // Knowledge Base Sources
        Route::get('/sources', [AdminConsoleController::class, 'sources'])->name('sources');
        Route::post('/sources', [AdminConsoleController::class, 'storeSource'])->name('sources.store');

        // Settings & Configurations
        Route::get('/settings', function () { return redirect()->route('admin.settings.agent'); })->name('settings');
        Route::get('/settings/agent', [AdminConsoleController::class, 'settingsAgent'])->name('settings.agent');
        Route::get('/settings/design', [AdminConsoleController::class, 'settingsDesign'])->name('settings.design');
        Route::get('/settings/connect', [AdminConsoleController::class, 'settingsConnect'])->name('settings.connect');
        Route::get('/settings/deploy', [AdminConsoleController::class, 'settingsDeploy'])->name('settings.deploy');
        Route::get('/settings/pricing', [AdminConsoleController::class, 'settingsPricing'])->name('settings.pricing');

        // Review & Audit Logs
        Route::get('/monitoring', [AdminConsoleController::class, 'chatMonitoring'])->name('monitoring');
        Route::post('/monitoring/sync-firebase', [AdminConsoleController::class, 'syncFirebaseMonitoring'])->name('monitoring.sync-firebase');
        Route::post('/settings/toggle-widget', [AdminConsoleController::class, 'toggleWidget'])->name('settings.toggle-widget');
        Route::get('/logs', [AdminConsoleController::class, 'logs'])->name('logs');
        Route::patch('/settings', [AdminConsoleController::class, 'updateSettings'])->name('settings.update');
        Route::post('/settings/preview', [AdminConsoleController::class, 'previewQuestion'])->name('settings.preview');
        Route::post('/settings/billing', [AdminConsoleController::class, 'updateBillingSettings'])->name('settings.billing.update');
        Route::post('/settings/billing/close-cycle', [AdminConsoleController::class, 'closeBillingCycle'])->name('settings.billing.close-cycle');
        
        // Payments & Invoices (Aprilo Infotech Centralized Billing Engine)
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::get('/settings/invoices/{invoice}', [InvoiceController::class, 'show'])->name('settings.invoices.show');
        Route::get('/settings/connect/{platform}', [AdminConsoleController::class, 'connectPlatform'])->name('settings.connect');
        Route::post('/settings/connect/{platform}', [AdminConsoleController::class, 'updateConnection'])->name('settings.connect.update');
        Route::post('/settings/upgrade', [AdminConsoleController::class, 'upgradePlan'])->name('settings.upgrade');
        Route::get('/escalations', [AdminConsoleController::class, 'escalations'])->name('escalations');
        Route::patch('/escalations/{escalation}', [AdminConsoleController::class, 'updateEscalation'])->name('escalations.update');
        
        // Aprilo Support Desk Settings & Forms Builder
        Route::prefix('support')->name('support.')->group(function (): void {
            Route::get('/reports', [SupportAdminController::class, 'ticketReports'])->name('reports');
            Route::get('/monitor', [SupportAdminController::class, 'ticketReports'])->name('monitor');
            Route::get('/settings', [SupportAdminController::class, 'settings'])->name('settings');
            Route::post('/settings/portal', [SupportAdminController::class, 'updatePortalSettings'])->name('portal.update');
            Route::post('/settings/category', [SupportAdminController::class, 'storeCategory'])->name('categories.store');
            Route::delete('/settings/category/{category}', [SupportAdminController::class, 'deleteCategory'])->name('categories.delete');
            Route::post('/settings', [AdminConsoleController::class, 'updateSupportSettings'])->name('settings.update');
            Route::post('/settings/sla', [AdminConsoleController::class, 'updateSupportSettings']);

            // Forms Management & Dynamic Form Builder
            Route::get('/forms', [SupportAdminController::class, 'formsIndex'])->name('forms');
            Route::get('/forms/create', [SupportAdminController::class, 'createForm'])->name('forms.create');
            Route::post('/forms', [SupportAdminController::class, 'storeForm'])->name('forms.store');
            Route::get('/forms/{form}/edit', [SupportAdminController::class, 'editForm'])->name('forms.edit');
            Route::put('/forms/{form}', [SupportAdminController::class, 'updateForm'])->name('forms.update');
            Route::post('/forms/{form}/duplicate', [SupportAdminController::class, 'duplicateForm'])->name('forms.duplicate');
            Route::post('/forms/{form}/publish', [SupportAdminController::class, 'publishForm'])->name('forms.publish');
            Route::post('/forms/{form}/archive', [SupportAdminController::class, 'archiveForm'])->name('forms.archive');
            Route::get('/forms/{form}/preview', [SupportAdminController::class, 'previewForm'])->name('forms.preview');
        });
        
        // HR Operations (Dedicated HR Console with Left Sidebar Navigation & Granular RBAC)
        Route::prefix('hr')->name('hr.')->group(function (): void {
            $hrViewMiddleware = 'permission:hr.dashboard.view,employee.leaves.manage,employee.wfh.manage,employee.validate,hr.requests.manage';

            Route::get('/', [HrAdminController::class, 'dashboard'])->middleware($hrViewMiddleware)->name('dashboard');
            Route::get('/requirements', [HrAdminController::class, 'dashboard'])->defaults('section', 'requirements')->middleware($hrViewMiddleware)->name('requirements');
            Route::get('/workflows', [HrAdminController::class, 'dashboard'])->defaults('section', 'workflows')->middleware($hrViewMiddleware)->name('workflows');
            Route::get('/pipeline', [HrAdminController::class, 'dashboard'])->defaults('section', 'hiring')->middleware($hrViewMiddleware)->name('pipeline');
            Route::get('/interviews', [HrAdminController::class, 'dashboard'])->defaults('section', 'interviews')->middleware($hrViewMiddleware)->name('interviews');
            Route::get('/employees-directory', [HrAdminController::class, 'dashboard'])->defaults('section', 'employees')->middleware($hrViewMiddleware)->name('employees');
            Route::get('/onboarding', [HrAdminController::class, 'dashboard'])->defaults('section', 'onboarding')->middleware($hrViewMiddleware)->name('onboarding');
            Route::get('/documents', [HrAdminController::class, 'dashboard'])->defaults('section', 'studio')->middleware($hrViewMiddleware)->name('documents');
            Route::get('/approvals', [HrAdminController::class, 'dashboard'])->defaults('section', 'approvals')->middleware($hrViewMiddleware)->name('approvals');
            Route::get('/assets', [HrAdminController::class, 'dashboard'])->defaults('section', 'assets')->middleware($hrViewMiddleware)->name('assets');
            Route::get('/payroll', [HrAdminController::class, 'dashboard'])->defaults('section', 'payroll')->middleware($hrViewMiddleware)->name('payroll');
            Route::get('/procurement', [HrAdminController::class, 'dashboard'])->defaults('section', 'procurement')->middleware($hrViewMiddleware)->name('procurement');
            Route::get('/intelligence', [HrAdminController::class, 'dashboard'])->defaults('section', 'intelligence')->middleware($hrViewMiddleware)->name('intelligence');
            Route::get('/mail', [HrAdminController::class, 'dashboard'])->defaults('section', 'mail')->middleware($hrViewMiddleware)->name('mail');
            Route::get('/settings', [HrAdminController::class, 'dashboard'])->defaults('section', 'settings')->middleware($hrViewMiddleware)->name('settings');

            // Pluggable HR Sourcing Connectors (LinkedIn, Naukri, Web Search & Future Custom Plugins)
            Route::get('/sources', [HrSourceSettingsController::class, 'index'])->middleware($hrViewMiddleware)->name('sources');
            Route::post('/sources/web-search', [HrSourceSettingsController::class, 'runWebSearch'])->middleware($hrViewMiddleware)->name('sources.web-search');
            Route::put('/sources/{sourceConnection}', [HrSourceSettingsController::class, 'update'])->middleware($hrViewMiddleware)->name('sources.update');
            Route::post('/sources/plugins', [HrSourceSettingsController::class, 'storePlugin'])->middleware($hrViewMiddleware)->name('sources.plugins.store');
            Route::post('/sources/{sourceConnection}/test', [HrSourceSettingsController::class, 'test'])->middleware($hrViewMiddleware)->name('sources.test');
            Route::delete('/sources/{sourceConnection}', [HrSourceSettingsController::class, 'destroy'])->middleware($hrViewMiddleware)->name('sources.destroy');

            Route::post('/departments', [HrAdminController::class, 'storeDepartment'])
                ->middleware('permission:hr.departments.manage,employee.validate')
                ->name('departments.store');
            Route::delete('/departments/{department}', [HrAdminController::class, 'deleteDepartment'])
                ->middleware('permission:hr.departments.manage,employee.validate')
                ->name('departments.destroy');

            Route::post('/leave-types', [HrAdminController::class, 'storeLeaveType'])
                ->middleware('permission:hr.leave_policies.manage,employee.leaves.manage')
                ->name('leave-types.store');

            Route::get('/requests', [HrAdminController::class, 'specialRequests'])
                ->middleware('permission:hr.requests.manage')
                ->name('requests');
            Route::patch('/requests/{specialRequest}', [HrAdminController::class, 'updateSpecialRequest'])
                ->middleware('permission:hr.requests.manage')
                ->name('requests.update');

            // Vue 3 HR Operations Workspace JSON APIs
            Route::prefix('api')->name('api.')->middleware('permission:hr.dashboard.view,employee.leaves.manage,employee.wfh.manage,employee.validate,hr.requests.manage')->group(function (): void {
                Route::get('/bootstrap', [HrWorkspaceApiController::class, 'bootstrap'])->name('bootstrap');
                Route::patch('/leaves/{leave}', [HrWorkspaceApiController::class, 'updateLeave'])->name('leaves.update');
                Route::patch('/wfh/{wfh}', [HrWorkspaceApiController::class, 'updateWfh'])->name('wfh.update');
                Route::patch('/requests/{specialRequest}', [HrWorkspaceApiController::class, 'updateSpecialRequest'])->name('requests.update');
                Route::post('/employees', [HrWorkspaceApiController::class, 'storeEmployee'])->name('employees.store');
                Route::post('/checklists', [HrWorkspaceApiController::class, 'storeChecklist'])->name('checklists.store');
                Route::patch('/checklist-items/{item}', [HrWorkspaceApiController::class, 'toggleChecklistItem'])->name('checklist-items.toggle');
                Route::post('/resignations', [HrWorkspaceApiController::class, 'storeResignation'])->name('resignations.store');
                Route::patch('/resignations/{resignation}', [HrWorkspaceApiController::class, 'updateResignation'])->name('resignations.update');
                Route::post('/documents/issue', [HrWorkspaceApiController::class, 'issueDocument'])->name('documents.issue');
                Route::get('/documents/{document}/print', [HrWorkspaceApiController::class, 'printDocument'])->name('documents.print');
                Route::post('/jobs', [HrWorkspaceApiController::class, 'storeJob'])->name('jobs.store');
                Route::post('/generate-jd', [HrWorkspaceApiController::class, 'generateJd'])->name('generate-jd');
                Route::post('/ai-assistant', [HrWorkspaceApiController::class, 'aiAssistant'])->name('ai-assistant');
                Route::post('/portals/sync', [HrWorkspaceApiController::class, 'syncPortalCandidates'])->name('portals.sync');
                Route::post('/candidates', [HrWorkspaceApiController::class, 'storeCandidate'])->name('candidates.store');
                Route::post('/candidates/evaluate-intake', [HrWorkspaceApiController::class, 'evaluateIntake'])->name('candidates.evaluate-intake');
                Route::patch('/candidates/{candidate}', [HrWorkspaceApiController::class, 'updateCandidate'])->name('candidates.update');
                Route::post('/candidates/{candidate}/hire', [HrWorkspaceApiController::class, 'hireCandidate'])->name('candidates.hire');
                Route::patch('/applications/{application}/stage', [HrWorkspaceApiController::class, 'updateApplicationStage'])->name('applications.stage');
                Route::post('/interviews', [HrWorkspaceApiController::class, 'scheduleInterview'])->name('interviews.store');
                Route::post('/interviews/{interview}/feedback', [HrWorkspaceApiController::class, 'submitInterviewFeedback'])->name('interviews.feedback');
                Route::post('/offers', [HrWorkspaceApiController::class, 'createOffer'])->name('offers.store');
                Route::post('/offers/{offer}/approve-send', [HrWorkspaceApiController::class, 'approveAndSendOffer'])->name('offers.approve-send');
                Route::get('/offers/{offer}/print', [HrWorkspaceApiController::class, 'printOffer'])->name('offers.print');
                Route::post('/onboarding/{checklist}/kyc', [HrWorkspaceApiController::class, 'submitOnboardingKyc'])->name('onboarding.kyc');
                Route::post('/verifications/{verification}/review', [HrWorkspaceApiController::class, 'reviewOnboardingKyc'])->name('verifications.review');
                Route::get('/onboarding-pipelines', [\App\Http\Controllers\Api\V1\Hr\OnboardingPipelineController::class, 'index'])->name('onboarding-pipelines.index');
                Route::get('/onboarding-pipelines/{checklist}', [\App\Http\Controllers\Api\V1\Hr\OnboardingPipelineController::class, 'pipeline'])->name('onboarding-pipelines.show');
                Route::post('/onboarding/{checklist}/agreement-link', [\App\Http\Controllers\Api\V1\Hr\OnboardingAgreementController::class, 'generateLink'])->name('onboarding.agreement-link');

                // HR v3.0 Vertical Slice 1 (Session-authenticated Console Routes)
                Route::post('/requirements/analyze', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'analyze'])->name('requirements.analyze');
                Route::get('/requirements', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'index'])->name('requirements.index');
                Route::post('/requirements', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'store'])->name('requirements.store');
                Route::get('/requirements/{requirement}', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'show'])->name('requirements.show');
                Route::put('/requirements/{requirement}/skills', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'updateSkills'])->name('requirements.skills');
                Route::post('/requirements/{requirement}/clarify', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'clarify'])->name('requirements.clarify');
                Route::post('/requirements/{requirement}/approve', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'approve'])->name('requirements.approve');
                Route::post('/requirements/{requirement}/source', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'source'])->name('requirements.source');
                Route::get('/requirements/{requirement}/workflow', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'workflow'])->name('requirements.workflow');
                Route::post('/requirements/{requirement}/selections', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'selectCandidate'])->name('requirements.selections');
                Route::get('/sources', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'index'])->name('sources.index');
                Route::post('/sources/{sourceConnection}/test', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'test'])->name('sources.test');

                // Workflow Studio (Multi-Level Visual Node Canvas & Plugins) & Big-Data Employee Directory APIs
                Route::get('/workflows-studio', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'index'])->name('workflows-studio.index');
                Route::post('/workflows-studio', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'store'])->name('workflows-studio.store');
                Route::get('/workflows-studio/plugins', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'listPlugins'])->name('workflows-studio.plugins.index');
                Route::post('/workflows-studio/plugins', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'storePlugin'])->name('workflows-studio.plugins.store');
                Route::put('/workflows-studio/{workflow}', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'update'])->name('workflows-studio.update');
                Route::get('/workflows-studio/{workflow}/graph', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'graph'])->name('workflows-studio.graph');
                Route::post('/workflows-studio/{workflow}/sync', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'sync'])->name('workflows-studio.sync');
                Route::put('/workflows-studio/{workflow}/plugins', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'updatePlugins'])->name('workflows-studio.plugins.update');
                Route::post('/workflows-studio/{workflow}/candidates/{candidateState}/transition', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'transitionCandidate'])->name('workflows-studio.candidates.transition');
                Route::get('/employees-directory', [\App\Http\Controllers\Api\V1\Hr\EmployeeDirectoryController::class, 'index'])->name('employees-directory.index');

                // HR Settings, Branding, Roles & Demo Expiry Overlay APIs
                Route::get('/settings', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'show'])->name('settings.show');
                Route::post('/settings/branding', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'updateBranding'])->name('settings.branding');
                Route::post('/settings/roles', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'storeRole'])->name('settings.roles.store');
                Route::post('/settings/activation-request', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'requestActivation'])->name('settings.activation-request');

                // Admin & Workplace Operations: Assets & Immutable Ledger
                Route::get('/assets', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'index'])->name('assets.index');
                Route::post('/assets', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'store'])->name('assets.store');
                Route::get('/assets/{asset}', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'show'])->name('assets.show');
                Route::post('/assets/{asset}/assign', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'assign'])->name('assets.assign');
                Route::post('/assets/{asset}/return', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'returnAsset'])->name('assets.return');

                // Admin & Workplace Operations: Procurement & Purchase Orders
                Route::get('/procurement', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'index'])->name('procurement.index');
                Route::post('/procurement/vendors', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'storeVendor'])->name('procurement.vendors.store');
                Route::post('/procurement/orders', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'storeOrder'])->name('procurement.orders.store');
                Route::post('/procurement/orders/{order}/advance', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'advanceOrder'])->name('procurement.orders.advance');

                // Analytics & Resource Intelligence + Employee Recoverables
                Route::get('/intelligence', [\App\Http\Controllers\Api\V1\Hr\ResourceIntelligenceController::class, 'index'])->name('intelligence.index');
                Route::post('/intelligence/liabilities', [\App\Http\Controllers\Api\V1\Hr\ResourceIntelligenceController::class, 'storeLiability'])->name('intelligence.liabilities.store');
                Route::post('/intelligence/liabilities/{liability}/recover', [\App\Http\Controllers\Api\V1\Hr\ResourceIntelligenceController::class, 'recordRecovery'])->name('intelligence.liabilities.recover');

                // Secured HR Mail Inbox & Live DB-Backed AI Co-Pilot
                Route::get('/mail', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'index'])->name('mail.index');
                Route::post('/mail/configure', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'configure'])->name('mail.configure');
                Route::post('/mail/approve-read', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'approveRead'])->name('mail.approve-read');
                Route::post('/mail/sync', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'sync'])->name('mail.sync');
                Route::patch('/mail/messages/{message}', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'updateMessage'])->name('mail.messages.update');
                Route::post('/mail/messages/{message}/promote-candidate', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'promoteToCandidate'])->name('mail.messages.promote-candidate');
                Route::post('/copilot', [\App\Http\Controllers\Api\V1\Hr\HrCopilotController::class, 'ask'])->name('copilot.ask');

                // Payroll, Payslips, Extra Expenses, Holiday Calendar & Insurance Onboarding
                Route::get('/payroll-benefits', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'index'])->name('payroll-benefits.index');
                Route::post('/payslips', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storePayslip'])->name('payslips.store');
                Route::post('/payslips/{payslip}/approve', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'approvePayslip'])->name('payslips.approve');
                Route::post('/payslips/{payslip}/release', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'releasePayslip'])->name('payslips.release');
                Route::post('/expenses', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storeExpense'])->name('expenses.store');
                Route::post('/expenses/{expense}/decide', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'decideExpense'])->name('expenses.decide');
                Route::post('/holidays', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storeHoliday'])->name('holidays.store');
                Route::delete('/holidays/{holiday}', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'deleteHoliday'])->name('holidays.destroy');
                Route::post('/insurances', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storeInsurance'])->name('insurances.store');
                Route::patch('/insurances/{insurance}', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'updateInsurance'])->name('insurances.update');
                Route::post('/candidates/{candidate}/generate-password', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'generateCandidatePassword'])->name('candidates.generate-password');
            });
        });

        Route::get('/leaves', [HrAdminController::class, 'leaves'])
            ->middleware('permission:employee.leaves.manage')
            ->name('leaves');
        Route::patch('/leaves/{leave}', [HrAdminController::class, 'updateLeave'])
            ->middleware('permission:employee.leaves.manage')
            ->name('leaves.update');

        Route::get('/wfh', [HrAdminController::class, 'wfh'])
            ->middleware('permission:employee.wfh.manage')
            ->name('wfh');
        Route::patch('/wfh/{wfh}', [HrAdminController::class, 'updateWfh'])
            ->middleware('permission:employee.wfh.manage')
            ->name('wfh.update');

        Route::get('/employees', [HrAdminController::class, 'employees'])
            ->middleware('permission:employee.validate,users.manage')
            ->name('employees');
        Route::post('/employees', [HrAdminController::class, 'storeEmployee'])
            ->middleware('permission:employee.validate,users.manage')
            ->name('employees.store');
        Route::post('/employees/validate', [HrAdminController::class, 'validateEmployee'])
            ->middleware('permission:employee.validate')
            ->name('employees.validate');
        Route::patch('/employees/{user}', [HrAdminController::class, 'updateEmployee'])
            ->middleware('permission:employee.validate,users.manage')
            ->name('employees.update');

        Route::get('/idcards', [HrAdminController::class, 'idcards'])
            ->middleware('permission:employee.idcards.manage')
            ->name('idcards');
        Route::post('/idcards', [HrAdminController::class, 'storeIdCard'])
            ->middleware('permission:employee.idcards.manage')
            ->name('idcards.store');
        Route::patch('/idcards/{idcard}', [HrAdminController::class, 'updateIdCard'])
            ->middleware('permission:employee.idcards.manage')
            ->name('idcards.update');

        // Employee Self-Service (ESS) Portal
        Route::prefix('ess')->name('ess.')->middleware('permission:hr.ess.access')->group(function (): void {
            Route::get('/', [EmployeeSelfServiceController::class, 'dashboard'])->name('dashboard');
            Route::get('/leaves', [EmployeeSelfServiceController::class, 'leaves'])->name('leaves');
            Route::post('/leaves', [EmployeeSelfServiceController::class, 'storeLeave'])->name('leaves.store');
            Route::post('/wfh', [EmployeeSelfServiceController::class, 'storeWfh'])->name('wfh.store');
            Route::get('/requests', [EmployeeSelfServiceController::class, 'requests'])->name('requests');
            Route::post('/requests', [EmployeeSelfServiceController::class, 'storeRequest'])->name('requests.store');
        });
    });
});

// Public Razorpay Payment Link Checkout (No Login Required)
Route::prefix('pay')->group(function (): void {
    Route::get('/invoice/{invoice}', [PublicPaymentLinkController::class, 'publicInvoice'])->name('public.pay.invoice');
    Route::get('/{slug}', [PublicPaymentLinkController::class, 'show'])->name('public.pay.show');
    Route::post('/{slug}/check-coupon', [PublicPaymentLinkController::class, 'checkCoupon'])->name('public.pay.coupon');
    Route::post('/{slug}/order', [PublicPaymentLinkController::class, 'createOrder'])->name('public.pay.order');
    Route::post('/{slug}/verify', [PublicPaymentLinkController::class, 'verifyPayment'])->name('public.pay.verify');
    Route::get('/{slug}/success/{transaction}', [PublicPaymentLinkController::class, 'success'])->name('public.pay.success');
});

// Public Tokenized Employee Onboarding Digital Agreement Signing (No Login Required)
Route::get('/onboarding/sign/{token}', [\App\Http\Controllers\Api\V1\Hr\OnboardingAgreementController::class, 'showPublicSignPage'])->name('hr.public.sign-agreement');
Route::post('/onboarding/sign/{token}', [\App\Http\Controllers\Api\V1\Hr\OnboardingAgreementController::class, 'submitPublicSignature'])->name('hr.public.sign-agreement.submit');

// Public Organization Career Portal & Direct Job Posting Pages (Shareable by HR)
Route::get('/careers/{orgSlug}', [\App\Http\Controllers\Api\V1\Hr\PublicCareerPortalController::class, 'showPublicCareersPage'])->name('hr.public.careers');
Route::get('/careers/{orgSlug}/{jobSlug}', [\App\Http\Controllers\Api\V1\Hr\PublicCareerPortalController::class, 'showPublicCareersPage'])->name('hr.public.careers.job');

// Organization-Scoped Employee & Candidate Portal (Path: /org/{orgSlug} & /portal/{orgSlug})
Route::prefix('org/{orgSlug}')->name('org.portal.')->group(function (): void {
    Route::get('/', [\App\Http\Controllers\Hr\OrgPortalController::class, 'entry'])->name('entry');
    Route::post('/login', [\App\Http\Controllers\Hr\OrgPortalController::class, 'login'])->name('login');
    Route::post('/logout', [\App\Http\Controllers\Hr\OrgPortalController::class, 'logout'])->name('logout');
    Route::get('/app', [\App\Http\Controllers\Hr\OrgPortalController::class, 'app'])->name('app');
    Route::post('/leaves', [\App\Http\Controllers\Hr\OrgPortalController::class, 'storeLeave'])->name('leaves.store');
    Route::post('/wfh', [\App\Http\Controllers\Hr\OrgPortalController::class, 'storeWfh'])->name('wfh.store');
    Route::post('/requests', [\App\Http\Controllers\Hr\OrgPortalController::class, 'storeRequest'])->name('requests.store');
    Route::post('/expenses', [\App\Http\Controllers\Hr\OrgPortalController::class, 'storeExpense'])->name('expenses.store');
    Route::post('/assets/{asset}/acknowledge', [\App\Http\Controllers\Hr\OrgPortalController::class, 'acknowledgeAsset'])->name('assets.acknowledge');
    Route::get('/payslips/{payslip}/print', [\App\Http\Controllers\Hr\OrgPortalController::class, 'printPayslip'])->name('payslips.print');

    // Candidate Portal Email+Password Login, Self-Service Workspace, Update & Reset Password
    Route::post('/candidate/login', [\App\Http\Controllers\Hr\OrgPortalController::class, 'candidateLogin'])->name('candidate.login');
    Route::post('/candidate/logout', [\App\Http\Controllers\Hr\OrgPortalController::class, 'candidateLogout'])->name('candidate.logout');
    Route::get('/candidate', [\App\Http\Controllers\Hr\OrgPortalController::class, 'candidateApp'])->name('candidate.app');
    Route::post('/candidate/update-password', [\App\Http\Controllers\Hr\OrgPortalController::class, 'candidateUpdatePassword'])->name('candidate.update-password');
    Route::post('/candidate/forgot-password', [\App\Http\Controllers\Hr\OrgPortalController::class, 'candidateForgotPassword'])->name('candidate.forgot-password');
    Route::get('/candidate/reset-password/{token}', [\App\Http\Controllers\Hr\OrgPortalController::class, 'candidateShowResetForm'])->name('candidate.reset.form');
    Route::post('/candidate/reset-password', [\App\Http\Controllers\Hr\OrgPortalController::class, 'candidateResetPassword'])->name('candidate.reset.submit');
});

Route::get('/portal/{orgSlug}', fn (string $orgSlug) => redirect()->route('org.portal.entry', ['orgSlug' => $orgSlug]))->name('portal.org.redirect');

// Subdomain Support: https://{orgSlug}.apriloinfotech.com (reuses single Organization master)
Route::domain('{orgSlug}.apriloinfotech.com')
    ->where(['orgSlug' => '^(?!www$|app$|api$|support$|mail$)[a-z0-9-]+$'])
    ->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Hr\OrgPortalController::class, 'entry'])->name('org.subdomain.entry');
        Route::post('/login', [\App\Http\Controllers\Hr\OrgPortalController::class, 'login'])->name('org.subdomain.login');
        Route::get('/app', [\App\Http\Controllers\Hr\OrgPortalController::class, 'app'])->name('org.subdomain.app');
    });

// Aprilo Platform Control Panel (additive)
require __DIR__.'/platform_web.php';
