<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EscalationController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\KnowledgeSourceController;
use App\Http\Controllers\Api\MetricsController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\SettingsController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/agent-login', [AuthController::class, 'agentLogin']);
Route::match(['get', 'post'], '/auth/agent-organization', [AuthController::class, 'agentOrganization']);
Route::get('/widget/organization-by-key', function (\Illuminate\Http\Request $request) {
    $widgetKey = $request->query('widget_key') ?? $request->input('widget_key');
    if (! $widgetKey) {
        return response()->json(['message' => 'widget_key is required.'], 400);
    }
    $setting = \App\Models\OrganizationSetting::with('organization')->where('public_widget_key', $widgetKey)->first();
    if (! $setting || ! $setting->organization) {
        return response()->json(['message' => 'Invalid widget key.'], 404);
    }
    return response()->json([
        'organization_id' => $setting->organization_id,
        'organization_name' => $setting->organization->name,
        'widget_key' => $setting->public_widget_key,
    ]);
});
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::get('/me', [AuthController::class, 'me'])->middleware('auth:sanctum');
Route::post('/auth/validate-employee', [AuthController::class, 'validateEmployee'])->middleware('auth:sanctum');

Route::get('/widget/settings', [\App\Http\Controllers\Api\WidgetChatController::class, 'settings']);
Route::get('/widget/config', [\App\Http\Controllers\Api\WidgetChatController::class, 'widgetConfig']);
Route::post('/widget/conversations', [\App\Http\Controllers\Api\WidgetChatController::class, 'createConversation']);
Route::post('/widget/conversations/{conversation_id}/messages', [\App\Http\Controllers\Api\WidgetChatController::class, 'createConversationMessage']);
Route::post('/widget/chat', [\App\Http\Controllers\Api\WidgetChatController::class, 'chat']);
Route::post('/widget/escalate', [\App\Http\Controllers\Api\WidgetChatController::class, 'escalate']);
Route::post('/widget/escalate-live', [\App\Http\Controllers\Api\WidgetChatController::class, 'escalateLiveAgent']);
Route::post('/widget/inbound-email', [\App\Http\Controllers\Api\WidgetChatController::class, 'inboundEmail']);

Route::post('/teams/messages', [\App\Http\Controllers\Api\TeamsBotController::class, 'handleMessage']);

Route::get('/question/escalation-check', [\App\Http\Controllers\Api\QuestionController::class, 'escalationCheck']);
Route::get('/employee/validate', [\App\Http\Controllers\Api\QuestionController::class, 'validateEmployeeById']);

// E-commerce Plugin License Validation
Route::post('/ecommerce/license/validate', function (\Illuminate\Http\Request $request) {
    $validated = $request->validate([
        'license_key' => ['required', 'string'],
        'domain' => ['nullable', 'string'],
        'platform' => ['nullable', 'string'],
    ]);

    $license = \App\Models\EcommerceLicense::where('license_key', $validated['license_key'])->first();

    if (! $license) {
        return response()->json(['valid' => false, 'message' => 'Invalid license key.'], 404);
    }

    $domain = $validated['domain'] ?? '';
    if (! $license->isValidForDomain($domain)) {
        return response()->json(['valid' => false, 'message' => 'License is inactive, expired, or domain mismatch.'], 403);
    }

    return response()->json([
        'valid' => true,
        'license_key' => $license->license_key,
        'platform' => $license->platform,
        'status' => $license->status,
        'organization' => $license->organization->name ?? 'Aprilo Client',
        'expires_at' => $license->expires_at?->toIso8601String(),
    ]);
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/questions', [QuestionController::class, 'store']);
    Route::get('/questions/{question}', [QuestionController::class, 'show']);
    Route::post('/answers/{answer}/feedback', [FeedbackController::class, 'store']);
    Route::get('/agents', [\App\Http\Controllers\Api\AgentSupportController::class, 'index']);
    Route::post('/agents', [\App\Http\Controllers\Api\AgentSupportController::class, 'store']);
    Route::patch('/agents/{agentSupport}', [\App\Http\Controllers\Api\AgentSupportController::class, 'update']);
    Route::delete('/agents/{agentSupport}', [\App\Http\Controllers\Api\AgentSupportController::class, 'destroy']);

    Route::prefix('admin')->group(function (): void {
        Route::get('/sources', [KnowledgeSourceController::class, 'index']);
        Route::post('/sources', [KnowledgeSourceController::class, 'store']);
        Route::patch('/sources/{source}', [KnowledgeSourceController::class, 'update']);

        Route::get('/escalations', [EscalationController::class, 'index']);
        Route::get('/escalations/{escalation}', [EscalationController::class, 'show']);
        Route::patch('/escalations/{escalation}', [EscalationController::class, 'update']);

        Route::get('/metrics/summary', [MetricsController::class, 'summary']);
        Route::get('/metrics/topics', [MetricsController::class, 'topics']);

        Route::get('/settings', [SettingsController::class, 'show']);
        Route::patch('/settings', [SettingsController::class, 'update']);
    });

    // Aprilo Support Core API
    Route::prefix('support')->group(function (): void {
        Route::get('/config', [\App\Http\Controllers\Api\Support\SupportConfigController::class, 'show']);
        Route::post('/config', [\App\Http\Controllers\Api\Support\SupportConfigController::class, 'update']);
        Route::get('/inbox/summary', [\App\Http\Controllers\Api\Support\SupportInboxController::class, 'summary']);
        Route::get('/tickets/categories', [\App\Http\Controllers\Api\Support\SupportTicketController::class, 'categories']);
        Route::get('/tickets', [\App\Http\Controllers\Api\Support\SupportTicketController::class, 'index']);
        Route::post('/tickets', [\App\Http\Controllers\Api\Support\SupportTicketController::class, 'store']);
        Route::get('/tickets/{ticket}', [\App\Http\Controllers\Api\Support\SupportTicketController::class, 'show']);
        Route::post('/tickets/{ticket}/transition', [\App\Http\Controllers\Api\Support\SupportTicketController::class, 'transition']);
        Route::post('/tickets/{ticket}/priority', [\App\Http\Controllers\Api\Support\SupportTicketController::class, 'updatePriority']);
        Route::post('/tickets/{ticket}/assign', [\App\Http\Controllers\Api\Support\SupportTicketController::class, 'assign']);
        Route::get('/tickets/{ticket}/comments', [\App\Http\Controllers\Api\Support\SupportTicketCommentController::class, 'index']);
        Route::post('/tickets/{ticket}/comments', [\App\Http\Controllers\Api\Support\SupportTicketCommentController::class, 'store']);

        // AI Draft Workflow (Mandatory Human Approval)
        Route::post('/tickets/{ticket}/drafts/generate', [\App\Http\Controllers\Api\Support\SupportAiDraftController::class, 'generate']);
        Route::get('/tickets/{ticket}/drafts', [\App\Http\Controllers\Api\Support\SupportAiDraftController::class, 'index']);
        Route::get('/drafts/{draft}', [\App\Http\Controllers\Api\Support\SupportAiDraftController::class, 'show']);
        Route::patch('/drafts/{draft}/edit', [\App\Http\Controllers\Api\Support\SupportAiDraftController::class, 'edit']);
        Route::post('/drafts/{draft}/reject', [\App\Http\Controllers\Api\Support\SupportAiDraftController::class, 'reject']);
        Route::post('/drafts/{draft}/approve', [\App\Http\Controllers\Api\Support\SupportAiDraftController::class, 'approve']);
        Route::post('/drafts/{draft}/feedback', [\App\Http\Controllers\Api\Support\SupportAiDraftController::class, 'feedback']);

        // Dynamic Ticket Forms API
        Route::get('/forms', [\App\Http\Controllers\Api\Support\SupportFormController::class, 'index']);
        Route::get('/forms/{form}', [\App\Http\Controllers\Api\Support\SupportFormController::class, 'show']);
        Route::post('/forms/{form}/submit', [\App\Http\Controllers\Api\Support\SupportFormController::class, 'submit']);
    });
});

// Public Support Portal Form Intake & Fetch
// Public Support Portal API (Customer Intake & Ticket Tracking)
Route::prefix('public/support')->group(function (): void {
    Route::get('/portals/{slug}', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'portal'])->middleware('throttle:120,1');
    Route::get('/portals/{slug}/forms/{ref}', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'form'])->middleware('throttle:120,1');
    Route::post('/portals/{slug}/forms/{ref}/submit', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'submit'])->middleware('throttle:60,1');
    Route::post('/portals/{slug}/uploads', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'upload'])->middleware('throttle:30,1');
    Route::post('/portals/{slug}/tracking/request-code', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'requestCode'])->middleware('throttle:10,1');
    Route::post('/portals/{slug}/tracking/verify', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'verify'])->middleware('throttle:20,1');
    Route::get('/portals/{slug}/tracking/tickets/{ticketNumber}', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'trackedTicket'])->middleware('throttle:120,1');
    Route::post('/portals/{slug}/tracking/tickets/{ticketNumber}/replies', [\App\Http\Controllers\Api\Support\PublicSupportPortalController::class, 'reply'])->middleware('throttle:30,1');
});

Route::prefix('support/public')->group(function (): void {
    Route::get('/forms/{form}', [\App\Http\Controllers\Api\Support\SupportFormController::class, 'show'])->middleware('throttle:120,1');
    Route::post('/forms/{form}/submit', [\App\Http\Controllers\Api\Support\SupportFormController::class, 'submit'])->middleware('throttle:60,1');
});

// Customer & Organization Onboarding API
Route::prefix('onboarding')->group(function (): void {
    Route::get('/catalog', [\App\Http\Controllers\Api\OnboardingController::class, 'catalog'])->middleware('throttle:120,1');
    Route::post('/check-username', [\App\Http\Controllers\Api\OnboardingController::class, 'checkUsername'])->middleware('throttle:30,1');
    Route::post('/initiate', [\App\Http\Controllers\Api\OnboardingController::class, 'initiate'])->middleware('throttle:10,1');
    Route::post('/verify', [\App\Http\Controllers\Api\OnboardingController::class, 'verify'])->middleware('throttle:10,1');
});

// Razorpay Webhooks
Route::post('/webhooks/razorpay', [\App\Http\Controllers\Api\RazorpayWebhookController::class, 'handle'])->middleware('throttle:120,1');

// Support Channel Webhooks (WhatsApp, Email, Website)
Route::prefix('webhooks/support')->group(function (): void {
    Route::get('/whatsapp', [\App\Http\Controllers\Api\Support\SupportWebhookController::class, 'verifyWhatsApp']);
    Route::post('/whatsapp', [\App\Http\Controllers\Api\Support\SupportWebhookController::class, 'handleWhatsApp']);
    Route::post('/email', [\App\Http\Controllers\Api\Support\SupportWebhookController::class, 'handleEmail']);
    Route::post('/website', [\App\Http\Controllers\Api\Support\SupportWebhookController::class, 'handleWebsite']);
});

// Aprilo HR v2.0 Versioned REST API (/api/v1/hr/*)
Route::prefix('v1/hr')->middleware('auth:sanctum')->group(function (): void {
    // Multi-Client Consultancy Management
    Route::post('/consultancies', [\App\Http\Controllers\Api\V1\Hr\ConsultancyController::class, 'store'])
        ->middleware('permission:hr.clients.manage');
    Route::get('/consultancies/{consultancy}/clients', [\App\Http\Controllers\Api\V1\Hr\ConsultancyController::class, 'clients'])
        ->middleware('permission:hr.clients.manage');
    Route::post('/consultancies/{consultancy}/clients', [\App\Http\Controllers\Api\V1\Hr\ConsultancyController::class, 'storeClient'])
        ->middleware('permission:hr.clients.manage');
    Route::post('/consultancies/{consultancy}/assignments', [\App\Http\Controllers\Api\V1\Hr\ConsultancyController::class, 'assignRecruiter'])
        ->middleware('permission:hr.clients.manage');

    // Job Requisitions & Approvals
    Route::get('/jobs', [\App\Http\Controllers\Api\V1\Hr\JobController::class, 'index'])
        ->middleware('permission:hr.jobs.view');
    Route::post('/jobs', [\App\Http\Controllers\Api\V1\Hr\JobController::class, 'store'])
        ->middleware('permission:hr.jobs.create');
    Route::get('/jobs/{job}', [\App\Http\Controllers\Api\V1\Hr\JobController::class, 'show'])
        ->middleware('permission:hr.jobs.view');
    Route::put('/jobs/{job}', [\App\Http\Controllers\Api\V1\Hr\JobController::class, 'update'])
        ->middleware('permission:hr.jobs.create');
    Route::post('/jobs/{job}/submit-approval', [\App\Http\Controllers\Api\V1\Hr\JobController::class, 'submitApproval'])
        ->middleware('permission:hr.jobs.create');
    Route::post('/jobs/{job}/publish', [\App\Http\Controllers\Api\V1\Hr\JobController::class, 'publish'])
        ->middleware('permission:hr.jobs.approve');

    // Candidates (Reusable Person Profiles + Duplicate Detection)
    Route::get('/candidates', [\App\Http\Controllers\Api\V1\Hr\CandidateController::class, 'index'])
        ->middleware('permission:hr.candidates.view');
    Route::post('/candidates', [\App\Http\Controllers\Api\V1\Hr\CandidateController::class, 'store'])
        ->middleware('permission:hr.candidates.manage');
    Route::get('/candidates/{candidate}', [\App\Http\Controllers\Api\V1\Hr\CandidateController::class, 'show'])
        ->middleware('permission:hr.candidates.view');

    // Applications, 14-Stage Pipeline, Audit History & Configurable 5-Criteria AI Screening
    Route::get('/applications', [\App\Http\Controllers\Api\V1\Hr\ApplicationController::class, 'index'])
        ->middleware('permission:hr.candidates.view,hr.applications.manage');
    Route::post('/applications', [\App\Http\Controllers\Api\V1\Hr\ApplicationController::class, 'store'])
        ->middleware('permission:hr.applications.manage,hr.candidates.manage');
    Route::get('/applications/{application}', [\App\Http\Controllers\Api\V1\Hr\ApplicationController::class, 'show'])
        ->middleware('permission:hr.candidates.view,hr.applications.manage');
    Route::post('/applications/{application}/screen', [\App\Http\Controllers\Api\V1\Hr\ApplicationController::class, 'screen'])
        ->middleware('permission:hr.screening.review');
    Route::post('/applications/{application}/stage', [\App\Http\Controllers\Api\V1\Hr\ApplicationController::class, 'updateStage'])
        ->middleware('permission:hr.applications.manage');
    Route::get('/applications/{application}/history', [\App\Http\Controllers\Api\V1\Hr\ApplicationController::class, 'history'])
        ->middleware('permission:hr.candidates.view,hr.applications.manage');

    // AI Recruitment Intelligence (JD Generator, Private Resume Upload & Parsing, Per-Tenant Usage)
    Route::post('/jobs/generate-jd', [\App\Http\Controllers\Api\V1\Hr\AiIntelligenceController::class, 'generateJd'])
        ->middleware('permission:hr.jobs.create');
    Route::post('/candidates/{candidate}/resume', [\App\Http\Controllers\Api\V1\Hr\AiIntelligenceController::class, 'uploadResume'])
        ->middleware('permission:hr.candidates.manage');
    Route::patch('/candidates/{candidate}/parsed-profile', [\App\Http\Controllers\Api\V1\Hr\AiIntelligenceController::class, 'correctParsedProfile'])
        ->middleware('permission:hr.candidates.manage');
    Route::get('/ai/usage', [\App\Http\Controllers\Api\V1\Hr\AiIntelligenceController::class, 'usage'])
        ->middleware('permission:hr.reports.view,hr.dashboard.view');

    // Verifiable Onboarding Pipeline, eKYC (PAN/Aadhaar) & Blocker Audit Logs
    Route::get('/onboarding-pipelines', [\App\Http\Controllers\Api\V1\Hr\OnboardingPipelineController::class, 'index'])
        ->middleware('permission:employee.onboarding.manage,hr.dashboard.view');
    Route::get('/onboarding/{checklist}/pipeline', [\App\Http\Controllers\Api\V1\Hr\OnboardingPipelineController::class, 'pipeline'])
        ->middleware('permission:employee.onboarding.manage,hr.dashboard.view');
    Route::post('/onboarding/{checklist}/kyc', [\App\Http\Controllers\Api\V1\Hr\OnboardingPipelineController::class, 'submitKyc'])
        ->middleware('permission:employee.onboarding.manage,hr.documents.manage');
    Route::post('/verifications/{verification}/review', [\App\Http\Controllers\Api\V1\Hr\OnboardingPipelineController::class, 'reviewVerification'])
        ->middleware('permission:employee.onboarding.manage,hr.documents.manage');
    Route::post('/onboarding/items/{item}/verify', [\App\Http\Controllers\Api\V1\Hr\OnboardingPipelineController::class, 'verifyStep'])
        ->middleware('permission:employee.onboarding.manage');
    Route::post('/onboarding/{checklist}/agreement-link', [\App\Http\Controllers\Api\V1\Hr\OnboardingAgreementController::class, 'generateLink'])
        ->middleware('permission:employee.onboarding.manage,hr.documents.manage');

    // Interview Management & Scorecards (Sprint 4 & 5)
    Route::get('/interviews', [\App\Http\Controllers\Api\V1\Hr\InterviewController::class, 'index'])
        ->middleware('permission:hr.interviews.manage');
    Route::post('/interviews', [\App\Http\Controllers\Api\V1\Hr\InterviewController::class, 'store'])
        ->middleware('permission:hr.interviews.manage');
    Route::put('/interviews/{interview}', [\App\Http\Controllers\Api\V1\Hr\InterviewController::class, 'update'])
        ->middleware('permission:hr.interviews.manage');
    Route::post('/interviews/{interview}/feedback', [\App\Http\Controllers\Api\V1\Hr\InterviewController::class, 'feedback'])
        ->middleware('permission:hr.interviews.manage');

    // Offer Management & Mandatory Approval Workflow (Sprint 4 & 5)
    Route::post('/offers', [\App\Http\Controllers\Api\V1\Hr\OfferController::class, 'store'])
        ->middleware('permission:hr.applications.manage,hr.offers.approve');
    Route::get('/offers/{offer}', [\App\Http\Controllers\Api\V1\Hr\OfferController::class, 'show'])
        ->middleware('permission:hr.applications.manage,hr.offers.approve');
    Route::post('/offers/{offer}/submit-approval', [\App\Http\Controllers\Api\V1\Hr\OfferController::class, 'submitApproval'])
        ->middleware('permission:hr.applications.manage,hr.offers.approve');
    Route::post('/offers/{offer}/approve', [\App\Http\Controllers\Api\V1\Hr\OfferController::class, 'decideApproval'])
        ->middleware('permission:hr.offers.approve');
    Route::post('/offers/{offer}/send', [\App\Http\Controllers\Api\V1\Hr\OfferController::class, 'send'])
        ->middleware('permission:hr.applications.manage,hr.offers.approve');

    // Workflow Automation Engine & Consultancy Analytics (Sprint 6)
    Route::get('/workflows', [\App\Http\Controllers\Api\V1\Hr\WorkflowController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,hr.jobs.view');
    Route::post('/workflows', [\App\Http\Controllers\Api\V1\Hr\WorkflowController::class, 'store'])
        ->middleware('permission:hr.jobs.create,hr.clients.manage');
    Route::post('/workflows/{workflow}/activate', [\App\Http\Controllers\Api\V1\Hr\WorkflowController::class, 'activate'])
        ->middleware('permission:hr.jobs.create,hr.clients.manage');
    Route::post('/workflows/trigger', [\App\Http\Controllers\Api\V1\Hr\WorkflowController::class, 'trigger'])
        ->middleware('permission:hr.applications.manage,hr.jobs.create');
    Route::get('/workflow-executions', [\App\Http\Controllers\Api\V1\Hr\WorkflowController::class, 'executions'])
        ->middleware('permission:hr.dashboard.view,hr.reports.view');
    Route::get('/workflow-executions/{execution}', [\App\Http\Controllers\Api\V1\Hr\WorkflowController::class, 'showExecution'])
        ->middleware('permission:hr.dashboard.view,hr.reports.view');
    Route::get('/analytics/recruitment', [\App\Http\Controllers\Api\V1\Hr\ConsultancyAnalyticsController::class, 'recruitment'])
        ->middleware('permission:hr.reports.view,hr.dashboard.view');

    // Aprilo HR v3.0 Vertical Slice 1: Conversational Requirements, Connectors & Autonomous Sourcing
    Route::post('/requirements/analyze', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'analyze'])
        ->middleware('permission:hr.jobs.create,hr.jobs.view');
    Route::get('/requirements', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'index'])
        ->middleware('permission:hr.jobs.view,hr.dashboard.view');
    Route::post('/requirements', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'store'])
        ->middleware('permission:hr.jobs.create');
    Route::get('/requirements/{requirement}', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'show'])
        ->middleware('permission:hr.jobs.view,hr.dashboard.view');
    Route::put('/requirements/{requirement}/skills', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'updateSkills'])
        ->middleware('permission:hr.jobs.create');
    Route::post('/requirements/{requirement}/clarify', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'clarify'])
        ->middleware('permission:hr.jobs.create');
    Route::post('/requirements/{requirement}/approve', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'approve'])
        ->middleware('permission:hr.jobs.approve,hr.jobs.create');
    Route::post('/requirements/{requirement}/source', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'source'])
        ->middleware('permission:hr.candidates.manage,hr.jobs.create');
    Route::get('/requirements/{requirement}/workflow', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'workflow'])
        ->middleware('permission:hr.jobs.view,hr.dashboard.view');
    Route::post('/requirements/{requirement}/selections', [\App\Http\Controllers\Api\V1\Hr\RequirementController::class, 'selectCandidate'])
        ->middleware('permission:hr.candidates.manage,hr.applications.manage');

    Route::get('/sources', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'index'])
        ->middleware('permission:hr.jobs.view,hr.dashboard.view');
    Route::post('/sources/plugins', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'storePlugin'])
        ->middleware('permission:hr.jobs.create,hr.candidates.manage,hr.dashboard.view');
    Route::post('/sources/web-search', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'runWebSearch'])
        ->middleware('permission:hr.candidates.manage,hr.jobs.create,hr.dashboard.view');
    Route::put('/sources/{sourceConnection}', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'update'])
        ->middleware('permission:hr.jobs.create,hr.candidates.manage,hr.dashboard.view');
    Route::post('/sources/{sourceConnection}/test', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'test'])
        ->middleware('permission:hr.jobs.create,hr.candidates.manage,hr.dashboard.view');
    Route::post('/sources/{sourceConnection}/ingest', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'ingest'])
        ->middleware('permission:hr.candidates.manage,hr.jobs.create,hr.dashboard.view');
    Route::delete('/sources/{sourceConnection}', [\App\Http\Controllers\Api\V1\Hr\SourceConnectionController::class, 'destroy'])
        ->middleware('permission:hr.jobs.create,hr.dashboard.view');

    // Workflow Studio (Multi-Pipeline Visual Node Builder & SuperAdmin Plugins) & Big-Data Employee Directory
    Route::get('/workflows-studio', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,hr.jobs.view');
    Route::post('/workflows-studio', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'store'])
        ->middleware('permission:hr.jobs.create,hr.clients.manage');
    Route::get('/workflows-studio/plugins', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'listPlugins'])
        ->middleware('permission:hr.dashboard.view,hr.jobs.view');
    Route::post('/workflows-studio/plugins', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'storePlugin'])
        ->middleware('permission:hr.jobs.create,hr.dashboard.view');
    Route::put('/workflows-studio/{workflow}', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'update'])
        ->middleware('permission:hr.jobs.create,hr.clients.manage');
    Route::get('/workflows-studio/{workflow}/graph', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'graph'])
        ->middleware('permission:hr.dashboard.view,hr.jobs.view');
    Route::post('/workflows-studio/{workflow}/sync', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'sync'])
        ->middleware('permission:hr.jobs.create,hr.candidates.manage,hr.dashboard.view');
    Route::put('/workflows-studio/{workflow}/plugins', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'updatePlugins'])
        ->middleware('permission:hr.jobs.create,hr.dashboard.view');
    Route::post('/workflows-studio/{workflow}/candidates/{candidateState}/transition', [\App\Http\Controllers\Api\V1\Hr\WorkflowStudioController::class, 'transitionCandidate'])
        ->middleware('permission:hr.candidates.manage,hr.applications.manage,hr.dashboard.view');
    Route::get('/employees-directory', [\App\Http\Controllers\Api\V1\Hr\EmployeeDirectoryController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,employee.validate');

    // HR Settings, Branding, Roles & Demo Expiry Gate
    Route::get('/settings', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'show'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/settings/branding', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'updateBranding'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/settings/roles', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'storeRole'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/settings/activation-request', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'requestActivation']);
    Route::post('/admin/activation-requests/{organizationId}/respond', [\App\Http\Controllers\Api\V1\Hr\HrSettingsController::class, 'superAdminRespond']);

    // Admin & Workplace Operations: Assets, Procurement & Resource Intelligence
    Route::get('/assets', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/assets', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'store'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::get('/assets/{asset}', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'show'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/assets/{asset}/assign', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'assign'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/assets/{asset}/return', [\App\Http\Controllers\Api\V1\Hr\AssetManagementController::class, 'returnAsset'])
        ->middleware('permission:hr.dashboard.view,employee.validate');

    Route::get('/procurement', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/procurement/vendors', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'storeVendor'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/procurement/orders', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'storeOrder'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/procurement/orders/{order}/advance', [\App\Http\Controllers\Api\V1\Hr\ProcurementController::class, 'advanceOrder'])
        ->middleware('permission:hr.dashboard.view,employee.validate');

    Route::get('/intelligence', [\App\Http\Controllers\Api\V1\Hr\ResourceIntelligenceController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,hr.reports.view');
    Route::post('/intelligence/liabilities', [\App\Http\Controllers\Api\V1\Hr\ResourceIntelligenceController::class, 'storeLiability'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/intelligence/liabilities/{liability}/recover', [\App\Http\Controllers\Api\V1\Hr\ResourceIntelligenceController::class, 'recordRecovery'])
        ->middleware('permission:hr.dashboard.view,employee.validate');

    // Secured HR Mail Inbox & Live DB-Backed AI Co-Pilot
    Route::get('/mail', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/mail/configure', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'configure'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/mail/approve-read', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'approveRead'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/mail/sync', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'sync'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::patch('/mail/messages/{message}', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'updateMessage'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/mail/messages/{message}/promote-candidate', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'promoteToCandidate'])
        ->middleware('permission:hr.candidates.manage,hr.dashboard.view');
    Route::post('/copilot', [\App\Http\Controllers\Api\V1\Hr\HrCopilotController::class, 'ask'])
        ->middleware('permission:hr.dashboard.view,employee.validate');

    // Payroll, Payslips, Extra Expenses, Holiday Calendar & Insurance Onboarding
    Route::get('/payroll-benefits', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'index'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/payslips', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storePayslip'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/payslips/{payslip}/approve', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'approvePayslip'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/payslips/{payslip}/release', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'releasePayslip'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/expenses', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storeExpense'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/expenses/{expense}/decide', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'decideExpense'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/holidays', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storeHoliday'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::delete('/holidays/{holiday}', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'deleteHoliday'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/insurances', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'storeInsurance'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::patch('/insurances/{insurance}', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'updateInsurance'])
        ->middleware('permission:hr.dashboard.view,employee.validate');
    Route::post('/candidates/{candidate}/generate-password', [\App\Http\Controllers\Api\V1\Hr\HrPayrollBenefitsController::class, 'generateCandidatePassword'])
        ->middleware('permission:hr.candidates.manage,hr.dashboard.view');
});

// Signed Inbound HR Email Webhook (Authenticated by per-tenant cryptographic webhook_secret)
Route::post('/v1/hr/mail/inbound/{webhookSecret}', [\App\Http\Controllers\Api\V1\Hr\HrMailController::class, 'inboundWebhook'])
    ->middleware('throttle:60,1');

// Public Tokenized Digital Agreement Signature Endpoint
Route::post('/v1/hr/public/onboarding/sign/{token}', [\App\Http\Controllers\Api\V1\Hr\OnboardingAgreementController::class, 'submitPublicSignature'])
    ->middleware('throttle:30,1');

// Public Aprilo HR Demo Request Submission (Surfaced in Super Admin Dashboard)
Route::post('/v1/hr/public/demo-requests', [\App\Http\Controllers\Api\V1\Hr\PublicHrDemoRequestController::class, 'store'])
    ->middleware('throttle:20,1');

// Public Career Portal & Tokenized Candidate Offer Endpoints (Rate-Limited, Zero Internal Leakage)
Route::prefix('v1/hr/public')->group(function (): void {
    Route::get('/careers/{orgSlug}', [\App\Http\Controllers\Api\V1\Hr\PublicCareerPortalController::class, 'careers'])
        ->middleware('throttle:120,1');
    Route::post('/careers/{orgSlug}/jobs/{job}/apply', [\App\Http\Controllers\Api\V1\Hr\PublicCareerPortalController::class, 'apply'])
        ->middleware('throttle:30,1');
    Route::get('/applications/track/{trackingToken}', [\App\Http\Controllers\Api\V1\Hr\PublicCareerPortalController::class, 'trackApplication'])
        ->middleware('throttle:60,1');
    Route::get('/offers/{acceptanceToken}', [\App\Http\Controllers\Api\V1\Hr\PublicCareerPortalController::class, 'showOffer'])
        ->middleware('throttle:60,1');
    Route::post('/offers/{acceptanceToken}/respond', [\App\Http\Controllers\Api\V1\Hr\PublicCareerPortalController::class, 'respondOffer'])
        ->middleware('throttle:20,1');
});

// Aprilo Sales v1.0 Versioned REST API (/api/v1/sales/*)
Route::prefix('v1/sales')->middleware('auth:sanctum')->group(function (): void {
    // Phase 1: Sales Inbox & Human Takeover
    Route::get('/conversations', [\App\Http\Controllers\Api\V1\Sales\SalesInboxController::class, 'index']);
    Route::get('/conversations/{id}', [\App\Http\Controllers\Api\V1\Sales\SalesInboxController::class, 'show']);
    Route::patch('/conversations/{id}', [\App\Http\Controllers\Api\V1\Sales\SalesInboxController::class, 'update']);
    Route::post('/conversations/{id}/reply', [\App\Http\Controllers\Api\V1\Sales\SalesInboxController::class, 'reply']);

    // Phase 1: Kanban Pipeline
    Route::get('/deals', [\App\Http\Controllers\Api\V1\Sales\SalesPipelineController::class, 'index']);
    Route::patch('/deals/{id}', [\App\Http\Controllers\Api\V1\Sales\SalesPipelineController::class, 'update']);

    // Phase 1: Hybrid AI Qualification Flows
    Route::get('/flows', [\App\Http\Controllers\Api\V1\Sales\SalesFlowController::class, 'index']);
    Route::patch('/flows/{id}', [\App\Http\Controllers\Api\V1\Sales\SalesFlowController::class, 'update']);

    // Phase 1: Channels & Outbound Webhooks
    Route::get('/channels', [\App\Http\Controllers\Api\V1\Sales\SalesChannelController::class, 'index']);
    Route::post('/channels/whatsapp', [\App\Http\Controllers\Api\V1\Sales\SalesChannelController::class, 'saveWhatsApp']);
    Route::post('/channels/webhooks', [\App\Http\Controllers\Api\V1\Sales\SalesChannelController::class, 'storeWebhook']);

    // Phase 2: WhatsApp Broadcast Campaigns
    Route::get('/campaigns', [\App\Http\Controllers\Api\V1\Sales\SalesCampaignController::class, 'index']);
    Route::post('/campaigns', [\App\Http\Controllers\Api\V1\Sales\SalesCampaignController::class, 'store']);
    Route::post('/campaigns/{id}/dispatch', [\App\Http\Controllers\Api\V1\Sales\SalesCampaignController::class, 'dispatch']);

    // Phase 2: Automated Follow-Up Drip Sequences
    Route::get('/drips', [\App\Http\Controllers\Api\V1\Sales\SalesDripController::class, 'index']);
    Route::post('/drips', [\App\Http\Controllers\Api\V1\Sales\SalesDripController::class, 'store']);
    Route::patch('/drips/{id}', [\App\Http\Controllers\Api\V1\Sales\SalesDripController::class, 'update']);
    Route::post('/drips/run-due', [\App\Http\Controllers\Api\V1\Sales\SalesDripController::class, 'runDue']);

    // Phase 2: Conversion & ROI Analytics
    Route::get('/analytics/summary', [\App\Http\Controllers\Api\V1\Sales\SalesAnalyticsController::class, 'summary']);

    // Phase 3: Visual Automation Rules & Shopify/Magento 2 Connectors
    Route::get('/automations', [\App\Http\Controllers\Api\V1\Sales\SalesWorkflowController::class, 'index']);
    Route::post('/automations', [\App\Http\Controllers\Api\V1\Sales\SalesWorkflowController::class, 'store']);
    Route::patch('/automations/{id}', [\App\Http\Controllers\Api\V1\Sales\SalesWorkflowController::class, 'update']);
    Route::delete('/automations/{id}', [\App\Http\Controllers\Api\V1\Sales\SalesWorkflowController::class, 'destroy']);

    Route::get('/commerce/connections', [\App\Http\Controllers\Api\V1\Sales\SalesCommerceController::class, 'index']);
    Route::post('/commerce/connections', [\App\Http\Controllers\Api\V1\Sales\SalesCommerceController::class, 'store']);
});

// Public & Signed Aprilo Sales Webhooks + Embeddable Web Widget + Product Catalog
Route::prefix('v1/sales')->group(function (): void {
    Route::get('/catalog', [\App\Http\Controllers\Api\V1\Sales\SalesCommerceController::class, 'catalog']);
    Route::get('/webhooks/whatsapp/{organizationId}', [\App\Http\Controllers\Api\V1\Sales\SalesWebhookController::class, 'verifyWhatsApp']);
    Route::post('/webhooks/whatsapp/{organizationId}', [\App\Http\Controllers\Api\V1\Sales\SalesWebhookController::class, 'handleWhatsApp']);
    Route::post('/webhooks/inbound/{organizationId}', [\App\Http\Controllers\Api\V1\Sales\SalesWebhookController::class, 'handleInboundLead'])
        ->middleware('throttle:120,1');
    Route::post('/webhooks/meta-leads/{organizationId}', [\App\Http\Controllers\Api\V1\Sales\SalesWebhookController::class, 'handleMetaLeadAd'])
        ->middleware('throttle:120,1');
    Route::post('/webhooks/shopify/{organizationId}', [\App\Http\Controllers\Api\V1\Sales\SalesCommerceController::class, 'handleShopifyWebhook'])
        ->middleware('throttle:120,1');
    Route::post('/webhooks/magento/{organizationId}', [\App\Http\Controllers\Api\V1\Sales\SalesCommerceController::class, 'handleMagentoWebhook'])
        ->middleware('throttle:120,1');
    Route::post('/widget/messages', [\App\Http\Controllers\Api\V1\Sales\SalesWebhookController::class, 'handleWidgetMessage'])
        ->middleware('throttle:60,1');
});

// =========================================================================
// APRILO E-COMMERCE OS (/api/v1/commerce/*) — Strictly isolated to aprilo-ecommerce
// =========================================================================
Route::prefix('v1/commerce')->group(function (): void {
    // Public Machine-Readable Agentic Catalog Feed (Schema.org JSON-LD + MCP) & White-Label App Config
    Route::get('/{orgSlug}/agent-catalog.json', [\App\Http\Controllers\Api\V1\Commerce\AgenticCatalogController::class, 'publicAgentCatalog'])
        ->middleware('throttle:120,1');
    Route::get('/{orgSlug}/app-config', [\App\Http\Controllers\Api\V1\Commerce\AgenticCatalogController::class, 'publicAppConfig'])
        ->middleware('throttle:120,1');

    // Authenticated Tenant PIM & White-Label Store App Management
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/pim/products', [\App\Http\Controllers\Api\V1\Commerce\AgenticCatalogController::class, 'index']);
        Route::post('/pim/products', [\App\Http\Controllers\Api\V1\Commerce\AgenticCatalogController::class, 'store']);
        Route::post('/pim/products/{product}/enrich', [\App\Http\Controllers\Api\V1\Commerce\AgenticCatalogController::class, 'enrich']);
        Route::put('/app-config', [\App\Http\Controllers\Api\V1\Commerce\AgenticCatalogController::class, 'upsertAppConfig']);
    });
});

// Public Website & Campaign Demo Lead Ingestion (Mirrors Firestore `leads` into MySQL `marketing_leads` for Super Admin Dashboard)
Route::post('/public/website-leads', [\App\Http\Controllers\Api\PublicWebsiteLeadController::class, 'store'])
    ->middleware('throttle:60,1');

// Aprilo Platform Control Plane (additive)
require __DIR__.'/platform.php';
