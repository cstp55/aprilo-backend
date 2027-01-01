<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessKnowledgeSource;
use App\Models\HrDemoRequest;
use App\Models\Invoice;
use App\Models\MarketingLead;
use App\Models\AuditEvent;
use App\Models\KnowledgeSource;
use App\Models\Organization;
use App\Models\OrganizationChatUsage;
use App\Models\OrganizationEntitlement;
use App\Models\OrganizationSetting;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Question;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Firebase\FirebaseSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function dashboard(Request $request, FirebaseSyncService $syncService): View
    {
        $this->authorizeSuperAdmin($request);

        try {
            $syncService->syncLeadsToDatabase($request->boolean('sync_leads'));
        } catch (\Throwable $e) {
            // Keep dashboard resilient if Firestore network is offline locally
        }

        $orgCount = Organization::count();
        $totalUsers = User::count();
        $agentCount = \App\Models\AgentSupport::count();
        $activeAgentCount = \App\Models\AgentSupport::where('is_active', true)->count();
        $hrAdminCount = User::whereHas('roleModel', fn ($q) => $q->where('slug', 'hr_admin'))
            ->orWhere('role', 'hr_admin')
            ->count();

        $ecomAdminCount = User::whereHas('roleModel', fn ($q) => $q->where('slug', 'ecommerce_admin'))
            ->orWhere('role', 'ecommerce_admin')
            ->count();

        $employeeCount = User::where('role', 'employee')->count();
        $totalQuestions = Question::count();
        $resolvedByAi = Question::where('status', 'answered')->count();
        $resolvedByAgent = \App\Models\Escalation::whereIn('status', ['resolved', 'closed'])->count();
        $openEscalations = \App\Models\Escalation::whereIn('status', ['open', 'assigned', 'in_progress'])->count();
        $whatsappOrganizations = OrganizationSetting::where('whatsapp_connected', true)->count();
        $totalRevenue = Invoice::where('status', 'paid')->sum('amount');
        if ($totalRevenue == 0) {
            $totalRevenue = $orgCount * 299.00; // Demo fallback revenue calculation
        }

        $organizationQuestionCounts = Question::query()
            ->select('organization_id', DB::raw('count(*) as total'))
            ->groupBy('organization_id')
            ->pluck('total', 'organization_id');
        $organizationResolvedCounts = Question::query()
            ->select('organization_id', DB::raw('count(*) as total'))
            ->where('status', 'answered')
            ->groupBy('organization_id')
            ->pluck('total', 'organization_id');
        $organizationRevenue = Invoice::query()
            ->select('organization_id', DB::raw('sum(amount) as total'))
            ->where('status', 'paid')
            ->groupBy('organization_id')
            ->pluck('total', 'organization_id');

        $organizations = Organization::withCount(['users', 'knowledgeSources', 'questions', 'agentSupports'])
            ->with(['settings'])
            ->latest()
            ->get();

        $organizationAnalytics = $organizations->map(fn (Organization $organization): array => [
            'name' => $organization->name,
            'users' => $organization->users_count,
            'agents' => $organization->agent_supports_count,
            'questions' => (int) ($organizationQuestionCounts[$organization->id] ?? 0),
            'resolved' => (int) ($organizationResolvedCounts[$organization->id] ?? 0),
            'revenue' => (float) ($organizationRevenue[$organization->id] ?? 0),
            'whatsapp' => (bool) ($organization->settings?->whatsapp_connected ?? false),
        ])->values()->all();

        $hrDemoRequests = Schema::hasTable('hr_demo_requests')
            ? HrDemoRequest::query()->latest()->limit(25)->get()
            : collect();
        $newHrDemoCount = $hrDemoRequests->where('status', 'new')->count();

        $campaignLeads = Schema::hasTable('marketing_leads')
            ? MarketingLead::query()->latest()->limit(30)->get()
            : collect();
        $openCampaignLeadsCount = Schema::hasTable('marketing_leads')
            ? MarketingLead::query()->where('status', 'lead')->count()
            : 0;

        $platformAnalytics = [
            'hr_applications' => (int) \App\Models\HrApplication::count(),
            'career_applications' => (int) \App\Models\HrApplication::where('source', 'career_page')->count(),
            'hr_interviews' => (int) \App\Models\HrInterview::count(),
            'hr_offers' => (int) \App\Models\HrOffer::count(),
            'hr_hired' => (int) \App\Models\HrApplication::whereIn('stage', ['offer_accepted', 'hired'])->count(),
            'active_workflows' => (int) \App\Models\HrWorkflowDefinition::where('is_active', true)->count(),
            'paid_invoices' => (int) Invoice::where('status', 'paid')->count(),
            'pending_leaves' => (int) \App\Models\LeaveRequest::where('status', 'pending')->count(),
            'funnel' => [
                ['label' => 'Applied', 'count' => (int) \App\Models\HrApplication::count(), 'color' => '#059669'],
                ['label' => 'Shortlisted', 'count' => (int) \App\Models\HrApplication::whereIn('stage', ['shortlisted', 'interview_scheduled', 'technical_interview', 'hr_interview', 'final_evaluation', 'offer_drafted', 'offer_sent', 'offer_accepted', 'hired'])->count(), 'color' => '#0d9488'],
                ['label' => 'Interviewed', 'count' => (int) \App\Models\HrInterview::count(), 'color' => '#0284c7'],
                ['label' => 'Offered', 'count' => (int) \App\Models\HrOffer::count(), 'color' => '#2563eb'],
                ['label' => 'Hired', 'count' => (int) \App\Models\HrApplication::whereIn('stage', ['offer_accepted', 'hired'])->count(), 'color' => '#0f172a'],
            ],
        ];

        return view('admin.super.dashboard', compact(
            'orgCount',
            'totalUsers',
            'agentCount',
            'activeAgentCount',
            'hrAdminCount',
            'ecomAdminCount',
            'employeeCount',
            'totalQuestions',
            'resolvedByAi',
            'resolvedByAgent',
            'openEscalations',
            'whatsappOrganizations',
            'totalRevenue',
            'organizations',
            'organizationAnalytics',
            'hrDemoRequests',
            'newHrDemoCount',
            'campaignLeads',
            'openCampaignLeadsCount',
            'platformAnalytics'
        ));
    }

    public function updateHrDemoRequestStatus(Request $request, HrDemoRequest $demoRequest): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['new', 'scheduled', 'completed', 'cancelled'])],
        ]);

        $demoRequest->update(['status' => $validated['status']]);

        return back()->with('status', "HR Demo Request for {$demoRequest->organization_name} marked as {$validated['status']}.");
    }

    public function organizations(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        $organizations = Organization::withCount(['users', 'knowledgeSources', 'questions'])
            ->with(['settings', 'users'])
            ->latest()
            ->paginate(15);

        return view('admin.super.organizations', compact('organizations'));
    }

    public function organizationDetails(Request $request, Organization $organization): View
    {
        $this->authorizeSuperAdmin($request);

        $organization->load(['products.permissions', 'subscriptions.product']);

        $owners = $organization->users()
            ->with('roleModel')
            ->get()
            ->filter(fn (User $user): bool => $user->role_slug === 'owner')
            ->values();

        $allProducts = Product::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.super.organization-details', compact('organization', 'owners', 'allProducts'));
    }

    public function organizationWidget(Request $request, Organization $organization): View
    {
        $this->authorizeSuperAdmin($request);
        $settings = OrganizationSetting::firstOrCreate(
            ['organization_id' => $organization->id],
            [
                'assistant_name' => $organization->name . ' Assistant',
                'assistant_status' => 'active',
                'chatbot_color_palette' => '#d22630',
                'chatbot_icon' => 'robot',
                'restriction_template' => 'general_faq',
                'strict_context_enforcement' => true,
            ]
        );
        $widgetKey = $settings->ensureWidgetPublicKey();

        // Ensure apiUrl resolves to live application domain instead of localhost on production
        $apiUrl = $request->getSchemeAndHttpHost();
        if (empty($apiUrl) || str_contains($apiUrl, 'localhost')) {
            $configured = rtrim((string) config('app.url'), '/');
            if (!empty($configured) && !str_contains($configured, 'localhost')) {
                $apiUrl = $configured;
            }
        }

        // Intelligent default sample data if not already configured
        $defaultWelcomeMessage = "Hello! Welcome to " . $organization->name . ". How can we assist you today?";
        $defaultOrgDetails = $organization->name . " provides specialized services and customer care. Our mission is to deliver fast, reliable, and professional support to all visitors and clients.";
        $defaultSystemPrompt = "You are " . ($settings->assistant_name ?: ($organization->name . ' Assistant')) . ", the official virtual assistant for " . $organization->name . ". Greet visitors courteously, provide clear and accurate information about our services and guidelines, and direct complex inquiries to our support team.";
        $defaultEligibility = "Answer questions strictly relevant to " . $organization->name . " services, policies, and customer inquiries. Do not share confidential internal credentials, employee private records, or proprietary system secrets. If uncertain, suggest speaking with our human support team.";

        $whatsappConversions = (int) ($settings->whatsapp_redirect_count ?? 0);
        $isOnlyWhatsAppWidget = (bool) ($settings->only_whatsapp_widget ?? false);

        return view('admin.super.organization-widget', compact(
            'organization',
            'settings',
            'widgetKey',
            'apiUrl',
            'defaultWelcomeMessage',
            'defaultOrgDetails',
            'defaultSystemPrompt',
            'defaultEligibility',
            'whatsappConversions',
            'isOnlyWhatsAppWidget'
        ));
    }

    public function updateOrganizationWidget(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $settings = OrganizationSetting::firstOrCreate(['organization_id' => $organization->id]);
        $validated = $request->validate([
            'assistant_name' => ['required', 'string', 'max:255'],
            'assistant_status' => ['required', Rule::in(['active', 'paused'])],
            'chatbot_color_palette' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'chatbot_icon' => ['required', Rule::in(['robot', 'support', 'star', 'chat'])],
            'live_chat_enabled' => ['nullable', 'boolean'],
            'is_widget_enabled' => ['nullable', 'boolean'],
            'only_whatsapp_widget' => ['nullable', 'boolean'],
            'welcome_message' => ['nullable', 'string', 'max:1000'],
            'whatsapp_number' => ['nullable', 'string', 'max:100'],
            'whatsapp_sender_phone' => ['nullable', 'string', 'max:100'],
            'organization_details' => ['nullable', 'string', 'max:5000'],
            'custom_system_prompt' => ['nullable', 'string', 'max:5000'],
            'restriction_template' => ['nullable', Rule::in(['general_faq', 'strict_retrieval', 'hr_policy', 'custom'])],
            'eligibility_criteria' => ['nullable', 'string', 'max:5000'],
            'strict_context_enforcement' => ['nullable', 'boolean'],
            'enable_lead_capture' => ['nullable', 'boolean'],
            'lead_capture_prompt' => ['nullable', 'string', 'max:2000'],
            'lead_capture_fields' => ['nullable', 'string', 'max:255'],
            'lead_notification_email' => ['nullable', 'email', 'max:255'],
        ]);

        $onlyWhatsApp = $request->boolean('only_whatsapp_widget');
        if ($onlyWhatsApp) {
            $rawWa = trim($request->input('whatsapp_number') ?? $settings->whatsapp_number ?? '');
            if (empty($rawWa)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'whatsapp_number' => 'A valid WhatsApp mobile number is mandatory to enable "Only WhatsApp Widget" mode.',
                ]);
            }
            $validated['live_chat_enabled'] = false;
        } else {
            $validated['live_chat_enabled'] = $request->boolean('live_chat_enabled');
        }
        $validated['only_whatsapp_widget'] = $onlyWhatsApp;
        $validated['is_widget_enabled'] = $request->boolean('is_widget_enabled');
        $validated['strict_context_enforcement'] = $request->boolean('strict_context_enforcement');
        $validated['enable_lead_capture'] = $request->boolean('enable_lead_capture');

        // Dynamically filter only columns that physically exist in the database table
        $columnsToSave = array_filter(
            $validated,
            fn ($value, $key) => Schema::hasColumn('organization_settings', $key),
            ARRAY_FILTER_USE_BOTH
        );

        $settings->update($columnsToSave);

        // Sync settings fields into Knowledge Base / Vector DB chunks
        try {
            app(\App\Services\Knowledge\KnowledgeSyncService::class)->syncSettingsToKnowledgeBase($settings);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('KnowledgeSyncService error: ' . $e->getMessage());
        }

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'ORGANIZATION_WIDGET_SETTINGS_UPDATED',
            'entity_type' => 'organization_setting',
            'entity_id' => $settings->id,
            'metadata' => [
                'assistant_name' => $settings->assistant_name,
                'assistant_status' => $settings->assistant_status,
                'is_widget_enabled' => $settings->is_widget_enabled,
                'chatbot_color_palette' => $settings->chatbot_color_palette,
                'chatbot_icon' => $settings->chatbot_icon,
                'live_chat_enabled' => $settings->live_chat_enabled,
                'restriction_template' => $settings->restriction_template,
                'strict_context_enforcement' => $settings->strict_context_enforcement,
            ],
        ]);

        return redirect()->route('admin.super.organizations.widget', $organization)
            ->with('status', 'Widget settings, metadata, and role guardrails updated for ' . $organization->name . '.');
    }

    public function toggleOrganizationWidget(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $settings = OrganizationSetting::firstOrCreate(['organization_id' => $organization->id]);

        $newState = $request->has('is_widget_enabled')
            ? $request->boolean('is_widget_enabled')
            : !($settings->is_widget_enabled ?? true);

        $settings->update(['is_widget_enabled' => $newState]);

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'WIDGET_STATUS_TOGGLED',
            'entity_type' => 'organization_setting',
            'entity_id' => $settings->id,
            'metadata' => ['is_widget_enabled' => $newState],
        ]);

        $statusText = $newState ? 'ENABLED (Online & Interactive)' : 'DISABLED (Offline & Inactive)';
        return back()->with('status', "Widget for {$organization->name} is now {$statusText}.");
    }

    public function rotateOrganizationWidgetKey(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $settings = OrganizationSetting::where('organization_id', $organization->id)->firstOrFail();
        $environment = app()->environment('production') ? 'live' : 'test';
        $settings->update(['public_widget_key' => 'pk_' . $environment . '_' . Str::random(32)]);

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'ORGANIZATION_WIDGET_KEY_ROTATED',
            'entity_type' => 'organization_setting',
            'entity_id' => $settings->id,
            'metadata' => ['environment' => $environment],
        ]);

        return redirect()->route('admin.super.organizations.widget', $organization)
            ->with('status', 'The widget public key was rotated. Update the embed on the customer website.');
    }

    public function organizationKnowledge(Request $request, Organization $organization): View
    {
        $this->authorizeSuperAdmin($request);
        $sources = $organization->knowledgeSources()->withCount('chunks')->latest()->get();

        return view('admin.super.organization-knowledge', compact('organization', 'sources'));
    }

    public function storeOrganizationKnowledge(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'access_scope' => ['required', Rule::in(['all_employees', 'hr_only'])],
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $sourceType = $extension === 'md' ? 'markdown' : $extension;
        if (! in_array($sourceType, ['pdf', 'docx', 'txt', 'markdown'], true)) {
            return back()->withErrors(['file' => 'Only PDF, DOCX, TXT, and Markdown files are supported.'])->withInput();
        }

        $source = KnowledgeSource::create([
            'organization_id' => $organization->id,
            'title' => $validated['title'],
            'source_type' => $sourceType,
            'file_path' => $file->store('knowledge-sources'),
            'status' => 'uploaded',
            'access_scope' => $validated['access_scope'],
            'uploaded_by' => $request->user()->id,
            'metadata' => [
                'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'uploaded_by_super_admin' => true,
            ],
        ]);

        try {
            @set_time_limit(120);
            ProcessKnowledgeSource::dispatchSync($source->id);
        } catch (\Throwable $e) {
            ProcessKnowledgeSource::dispatch($source->id);
        }

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'ORGANIZATION_KNOWLEDGE_SOURCE_UPLOADED',
            'entity_type' => 'knowledge_source',
            'entity_id' => $source->id,
            'metadata' => ['title' => $source->title, 'source_type' => $sourceType],
        ]);

        return redirect()->route('admin.super.organizations.knowledge', $organization)
            ->with('status', 'Knowledge source uploaded for ' . $organization->name . '.');
    }

    public function updateOwnerCredentials(Request $request, Organization $organization, User $user): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_unless($user->organization_id === $organization->id && $user->role_slug === 'owner', 404);

        $validated = $request->validate([
            'username' => [
                'nullable', 'required_without_all:email,password', 'string', 'min:3', 'max:30',
                'regex:/^[a-zA-Z0-9_.-]+$/', Rule::unique('users', 'username')->ignore($user->id),
            ],
            'email' => [
                'nullable', 'required_without_all:username,password', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password' => ['nullable', 'required_without_all:username,email', 'string', 'min:8', 'confirmed'],
        ]);

        $updates = [];
        $changedFields = [];

        if (filled($validated['username'] ?? null) && strtolower($validated['username']) !== strtolower((string) $user->username)) {
            $updates['username'] = strtolower($validated['username']);
            $changedFields[] = 'username';
        }

        if (filled($validated['email'] ?? null) && strtolower($validated['email']) !== strtolower($user->email)) {
            $updates['email'] = strtolower($validated['email']);
            $updates['email_verified_at'] = null;
            $changedFields[] = 'email';
        }

        if (filled($validated['password'] ?? null)) {
            $updates['password'] = Hash::make($validated['password']);
            $changedFields[] = 'password';
        }

        if (empty($updates)) {
            return back()->withErrors(['credentials' => 'Enter a new username, email, or password.'])->withInput();
        }

        $user->forceFill($updates)->save();

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'ORGANIZATION_OWNER_CREDENTIALS_UPDATED',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'metadata' => ['updated_fields' => $changedFields],
        ]);

        return redirect()->route('admin.super.organizations.show', $organization)
            ->with('status', 'Organization owner credentials updated.');
    }

    public function storeOrganization(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:190'],
            'country' => ['nullable', 'string', 'max:100'],
            'industry' => ['nullable', 'string', 'max:100'],
            'team_size' => ['nullable', 'string', 'max:50'],
            'timezone' => ['nullable', 'string', 'max:80'],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-zA-Z0-9_.-]+$/', 'unique:users,username'],
            'owner_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'owner_password' => ['required', 'string', 'min:8', 'confirmed'],
            'status' => ['required', Rule::in(['active', 'trial', 'suspended'])],
        ]);

        $organization = DB::transaction(function () use ($validated): Organization {
            $organization = Organization::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'website' => $validated['website'] ?? null,
                'country' => $validated['country'] ?? null,
                'industry' => $validated['industry'] ?? null,
                'team_size' => $validated['team_size'] ?? null,
                'timezone' => $validated['timezone'] ?? null,
                'status' => $validated['status'],
            ]);

            OrganizationSetting::updateOrCreate(
                ['organization_id' => $organization->id],
                [
                    'assistant_name' => $organization->name . ' Assistant',
                    'assistant_status' => 'active',
                    'live_chat_enabled' => true,
                ]
            );

            User::create([
                'organization_id' => $organization->id,
                'name' => $validated['owner_name'],
                'username' => strtolower($validated['owner_username']),
                'email' => strtolower($validated['owner_email']),
                'password' => Hash::make($validated['owner_password']),
                'role' => 'owner',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            return $organization;
        });

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'ORGANIZATION_CREATED_MANUALLY',
            'entity_type' => 'organization',
            'entity_id' => $organization->id,
            'metadata' => ['status' => $organization->status],
        ]);

        return redirect()->route('admin.super.organizations.subscriptions', $organization)
            ->with('status', "Organization '{$organization->name}' created. Grant a subscription to enable features.");
    }

    public function updateOrgStatus(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended,trial'],
            'plan' => ['required', 'in:starter,growth,enterprise'],
        ]);

        $organization->update($validated);

        return back()->with('status', "Organization '{$organization->name}' updated successfully.");
    }

    public function subscriptionAccess(Request $request, Organization $organization): View
    {
        $this->authorizeSuperAdmin($request);

        return view('admin.super.subscription-access', [
            'organization' => $organization,
            'products' => Product::where('is_active', true)->orderBy('sort_order')->get(),
            'plans' => Plan::with('product')->where('is_active', true)->orderBy('sort_order')->get(),
            'subscriptions' => $organization->subscriptions()->with(['product', 'plan'])->latest()->get(),
            'entitlements' => $organization->entitlements()->where('status', 'active')->latest()->get(),
            'featureOptions' => [
                'support' => 'Support platform',
                'support.ai' => 'AI support assistant',
                'support.agents' => 'Live chat support agents',
                'support.website_chat' => 'Website chat',
                'support.whatsapp' => 'WhatsApp support',
                'support.analytics' => 'Support analytics',
                'ecommerce' => 'E-commerce tools',
            ],
        ]);
    }

    public function grantSubscription(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'product_id' => ['required', 'uuid', 'exists:products,id'],
            'plan_id' => ['required', 'uuid', Rule::exists('plans', 'id')->where(fn ($query) => $query->where('is_active', true))],
            'status' => ['required', Rule::in(['active', 'trialing', 'past_due', 'cancelled'])],
            'ends_at' => ['nullable', 'date'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', Rule::in(['support', 'support.ai', 'support.agents', 'support.website_chat', 'support.whatsapp', 'support.analytics', 'ecommerce'])],
            'max_agents' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $plan = Plan::where('product_id', $product->id)->findOrFail($validated['plan_id']);
        $features = $validated['features'] ?? [];
        $features = array_values(array_unique(array_merge($features, $product->category === 'ai_support' ? ['support'] : [])));

        $subscription = DB::transaction(function () use ($organization, $product, $plan, $validated, $features, $request): Subscription {
            $subscription = Subscription::create([
                'organization_id' => $organization->id,
                'product_id' => $product->id,
                'plan_id' => $plan->id,
                'razorpay_subscription_id' => 'manual_' . Str::lower(Str::random(32)),
                'razorpay_plan_id' => $plan->razorpay_plan_id,
                'status' => $validated['status'],
                'trial_start' => $validated['status'] === 'trialing' ? now() : null,
                'trial_end' => $validated['status'] === 'trialing' ? ($validated['ends_at'] ?? now()->addDays($plan->trial_period_days ?: 30)) : null,
                'current_cycle_start' => now(),
                'current_cycle_end' => $validated['ends_at'] ?? now()->addMonth(),
                'price' => $plan->price,
                'currency' => $plan->currency,
                'request_limit' => $plan->request_limit,
                'auto_renew' => false,
                'metadata' => ['manual_grant' => true, 'granted_by' => $request->user()->id],
            ]);

            foreach ($features as $feature) {
                OrganizationEntitlement::create([
                    'organization_id' => $organization->id,
                    'subscription_id' => $subscription->id,
                    'product_id' => $product->id,
                    'feature_key' => $feature,
                    'status' => $validated['status'] === 'cancelled' ? 'suspended' : 'active',
                    'limits' => $feature === 'support.agents' && isset($validated['max_agents']) ? ['max_agents' => $validated['max_agents']] : null,
                    'starts_at' => now(),
                    'ends_at' => $validated['ends_at'] ?? null,
                ]);
            }

            return $subscription;
        });

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'MANUAL_SUBSCRIPTION_GRANTED',
            'entity_type' => 'subscription',
            'entity_id' => $subscription->id,
            'metadata' => [
                'product_id' => $product->id,
                'plan_id' => $plan->id,
                'features' => $features,
            ],
        ]);

        return redirect()->route('admin.super.organizations.subscriptions', $organization)
            ->with('status', "Subscription access granted to '{$organization->name}'.");
    }

    public function updatePaymentStatus(Request $request, Organization $organization, Subscription $subscription): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_unless($subscription->organization_id === $organization->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'trialing', 'past_due', 'cancelled', 'halted'])],
        ]);

        DB::transaction(function () use ($subscription, $validated): void {
            $subscription->update(['status' => $validated['status']]);
            $subscription->organization->entitlements()
                ->where('subscription_id', $subscription->id)
                ->update(['status' => in_array($validated['status'], ['active', 'trialing'], true) ? 'active' : 'suspended']);
        });

        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_user_id' => $request->user()->id,
            'event_type' => 'PAYMENT_STATUS_CHANGED_MANUALLY',
            'entity_type' => 'subscription',
            'entity_id' => $subscription->id,
            'metadata' => ['status' => $validated['status']],
        ]);

        return back()->with('status', 'Subscription payment status updated.');
    }

    public function revenue(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        $invoices = Invoice::with('organization')->latest()->paginate(20);
        $totalPaid = Invoice::where('status', 'paid')->sum('amount');
        $totalPending = Invoice::whereIn('status', ['open', 'unpaid'])->sum('amount');

        return view('admin.super.revenue', compact('invoices', 'totalPaid', 'totalPending'));
    }

    public function chatMonitoring(Request $request, FirebaseSyncService $syncService): View
    {
        $this->authorizeSuperAdmin($request);

        // Ensure database is in sync with Firestore conversations (cached for 60 seconds)
        $force = $request->boolean('sync');
        $firebaseSync = $syncService->syncAll($force);
        $firestoreSummary = $syncService->getFirestoreSummary();

        $today = Carbon::today()->toDateString();

        $totalQueries = (int) OrganizationChatUsage::sum('queries_count');
        $totalPromptTokens = (int) OrganizationChatUsage::sum('prompt_tokens');
        $totalCompletionTokens = (int) OrganizationChatUsage::sum('completion_tokens');
        $totalTokens = (int) OrganizationChatUsage::sum('total_tokens');
        $totalCost = (float) OrganizationChatUsage::sum('cost_estimate');

        $todayQueries = (int) OrganizationChatUsage::where('usage_date', $today)->sum('queries_count');
        $todayTokens = (int) OrganizationChatUsage::where('usage_date', $today)->sum('total_tokens');
        $todayCost = (float) OrganizationChatUsage::where('usage_date', $today)->sum('cost_estimate');

        $totalWhatsAppConversions = (int) OrganizationSetting::sum('whatsapp_redirect_count');
        $todayWhatsAppConversions = (int) OrganizationChatUsage::where('usage_date', $today)->sum('whatsapp_redirects_count');

        $activeOrgsCount = OrganizationChatUsage::distinct('organization_id')->count('organization_id');
        $totalOrgsCount = Organization::count();

        $dailyUsages = OrganizationChatUsage::query()
            ->select(
                'usage_date',
                DB::raw('SUM(queries_count) as total_queries'),
                DB::raw('SUM(prompt_tokens) as total_prompt_tokens'),
                DB::raw('SUM(completion_tokens) as total_completion_tokens'),
                DB::raw('SUM(total_tokens) as total_tokens'),
                DB::raw('SUM(cost_estimate) as total_cost'),
                DB::raw('SUM(whatsapp_redirects_count) as total_whatsapp_redirects'),
                DB::raw('COUNT(DISTINCT organization_id) as active_orgs')
            )
            ->groupBy('usage_date')
            ->orderByDesc('usage_date')
            ->limit(30)
            ->get();

        $search = $request->query('search');
        $organizations = Organization::query()
            ->with(['settings'])
            ->when($search, function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%");
            })
            ->withCount(['chatUsages as total_queries' => function ($q) {
                $q->select(DB::raw('COALESCE(SUM(queries_count), 0)'));
            }])
            ->withCount(['chatUsages as total_tokens' => function ($q) {
                $q->select(DB::raw('COALESCE(SUM(total_tokens), 0)'));
            }])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $todayUsages = OrganizationChatUsage::where('usage_date', $today)
            ->whereIn('organization_id', $organizations->pluck('id'))
            ->get()
            ->keyBy('organization_id');

        return view('admin.super.chat-monitoring', compact(
            'totalQueries',
            'totalPromptTokens',
            'totalCompletionTokens',
            'totalTokens',
            'totalCost',
            'todayQueries',
            'todayTokens',
            'todayCost',
            'totalWhatsAppConversions',
            'todayWhatsAppConversions',
            'activeOrgsCount',
            'totalOrgsCount',
            'dailyUsages',
            'organizations',
            'todayUsages',
            'search',
            'firebaseSync',
            'firestoreSummary'
        ));
    }

    public function syncFirebaseMonitoring(Request $request, FirebaseSyncService $syncService): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $result = $syncService->syncAll(true);

        return back()->with('status', "Firestore synchronized successfully: {$result['total_conversations']} conversations, {$result['total_customers']} customers, and {$result['total_ai_queries']} AI queries updated.");
    }

    public function organizationChatMonitoring(Request $request, Organization $organization, FirebaseSyncService $syncService): View
    {
        $this->authorizeSuperAdmin($request);

        $force = $request->boolean('sync');
        $firebaseSync = $syncService->syncAll($force);
        $firestoreSummary = $syncService->getFirestoreSummary($organization->id);

        $today = Carbon::today()->toDateString();
        $settings = $organization->settings()->firstOrCreate(['organization_id' => $organization->id]);

        $totalQueries = (int) OrganizationChatUsage::where('organization_id', $organization->id)->sum('queries_count');
        $totalPromptTokens = (int) OrganizationChatUsage::where('organization_id', $organization->id)->sum('prompt_tokens');
        $totalCompletionTokens = (int) OrganizationChatUsage::where('organization_id', $organization->id)->sum('completion_tokens');
        $totalTokens = (int) OrganizationChatUsage::where('organization_id', $organization->id)->sum('total_tokens');
        $totalCost = (float) OrganizationChatUsage::where('organization_id', $organization->id)->sum('cost_estimate');

        $todayQueries = (int) OrganizationChatUsage::where('organization_id', $organization->id)->where('usage_date', $today)->sum('queries_count');
        $todayTokens = (int) OrganizationChatUsage::where('organization_id', $organization->id)->where('usage_date', $today)->sum('total_tokens');
        $todayCost = (float) OrganizationChatUsage::where('organization_id', $organization->id)->where('usage_date', $today)->sum('cost_estimate');

        $totalWhatsAppConversions = (int) ($settings->whatsapp_redirect_count ?? 0);
        $todayWhatsAppConversions = (int) OrganizationChatUsage::where('organization_id', $organization->id)->where('usage_date', $today)->sum('whatsapp_redirects_count');

        $dailyUsages = OrganizationChatUsage::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('usage_date')
            ->paginate(30);

        return view('admin.super.organization-monitoring', compact(
            'organization',
            'settings',
            'totalQueries',
            'totalPromptTokens',
            'totalCompletionTokens',
            'totalTokens',
            'totalCost',
            'todayQueries',
            'todayTokens',
            'todayCost',
            'totalWhatsAppConversions',
            'todayWhatsAppConversions',
            'dailyUsages',
            'firestoreSummary',
            'firebaseSync'
        ));
    }

    public function analytics(Request $request, FirebaseSyncService $syncService): View
    {
        $this->authorizeSuperAdmin($request);

        $force = $request->boolean('refresh');
        $analytics = $syncService->getProductAnalytics($force);

        return view('admin.super.analytics', compact('analytics'));
    }

    public function refreshAnalytics(Request $request, FirebaseSyncService $syncService): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $analytics = $syncService->getProductAnalytics(true);
        $msg = $analytics['permission_denied']
            ? 'Firestore denied read access to product_analytics (configure Firebase Service Account JSON).'
            : sprintf(
                'Refreshed Firestore Analytics: %d visits across %d products.',
                $analytics['totals']['total_visits'],
                $analytics['totals']['tracked_products']
            );

        return redirect()->route('admin.super.analytics')->with('status', $msg);
    }

    public function logs(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        $logs = Question::with(['organization', 'user', 'answers'])
            ->latest()
            ->paginate(20);

        return view('admin.super.logs', compact('logs'));
    }

    public function cache(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        return view('admin.super.cache');
    }

    public function clearCache(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'cache' => ['required', Rule::in(['application', 'config', 'route', 'view', 'event', 'all'])],
        ]);

        $commands = match ($validated['cache']) {
            'application' => ['cache:clear'],
            'config' => ['config:clear'],
            'route' => ['route:clear'],
            'view' => ['view:clear'],
            'event' => ['event:clear'],
            'all' => ['optimize:clear'],
        };

        foreach ($commands as $command) {
            Artisan::call($command);
        }

        $labels = [
            'application' => 'application cache',
            'config' => 'configuration cache',
            'route' => 'route cache',
            'view' => 'compiled view cache',
            'event' => 'event cache',
            'all' => 'all Laravel caches',
        ];

        return redirect()->route('admin.super.cache')
            ->with('status', ucfirst($labels[$validated['cache']]) . ' cleared successfully.');
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless(
            $request->user() && $request->user()->isSuperAdmin(),
            403,
            'Super Administrator access is required.'
        );
    }
}
