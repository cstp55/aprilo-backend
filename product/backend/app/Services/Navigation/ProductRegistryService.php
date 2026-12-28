<?php

namespace App\Services\Navigation;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Centralized Multi-Product Registry for the Aprilo Enterprise Platform.
 * Dynamically resolves authorized products, active product context,
 * breadcrumbs, quick-create actions, and global command-palette search items
 * strictly from the authenticated user's roles, permissions, and org entitlements.
 */
class ProductRegistryService
{
    public function buildShellContext(?User $user, array $sidebarMenu): array
    {
        if (! $user) {
            return [
                'authorized_products' => [],
                'active_product' => null,
                'breadcrumbs' => [],
                'quick_creates' => [],
                'search_items' => [],
                'can_use_copilot' => false,
                'copilot_endpoint' => null,
                'role_label' => 'Guest',
                'org_name' => 'Aprilo',
            ];
        }

        $products = $this->getAuthorizedProducts($user);
        $activeProduct = $this->detectActiveProduct($products);
        $breadcrumbs = $this->buildBreadcrumbs($activeProduct, $sidebarMenu);
        $quickCreates = $this->buildQuickCreates($user);
        $searchItems = $this->flattenSearchItems($sidebarMenu);
        $dockItems = $this->buildDockItems($activeProduct, $sidebarMenu);
        $tourSteps = $this->buildTourSteps($user, $activeProduct);

        $canUseHrCopilot = ($user->hasPermission('hr.dashboard.view') || $user->isHrAdmin() || $user->role_slug === 'owner')
            && Route::has('admin.hr.api.copilot.ask');

        return [
            'authorized_products' => $products,
            'active_product' => $activeProduct,
            'breadcrumbs' => $breadcrumbs,
            'quick_creates' => $quickCreates,
            'search_items' => $searchItems,
            'dock_items' => $dockItems,
            'tour_steps' => $tourSteps,
            'tour_storage_key' => 'aprilo_tour_v1_' . $user->id . '_' . ($user->role_slug ?? 'user'),
            'can_use_copilot' => $canUseHrCopilot,
            'copilot_endpoint' => $canUseHrCopilot ? route('admin.hr.api.copilot.ask') : null,
            'role_label' => $user->roleModel->name ?? ucfirst(str_replace('_', ' ', (string) ($user->role_slug ?? 'admin'))),
            'org_name' => $user->organization?->name ?? 'Platform Global',
        ];
    }

    public function getAuthorizedProducts(User $user): array
    {
        $owner = $user->role_slug === 'owner';
        $org = $user->organization;
        $isDedicatedHr = in_array($user->role_slug, ['hr_admin', 'dept_manager', 'hr_recruiter', 'recruitment_manager'], true);

        $products = [];

        // 1. Platform Administration (Super Admin Only)
        if ($user->isSuperAdmin()) {
            $products[] = [
                'key' => 'platform',
                'name' => 'Platform Admin',
                'short' => 'Platform',
                'tagline' => 'Global tenants, billing & system ops',
                'accent' => '#172A35',
                'icon' => 'globe',
                'home_route' => 'admin.super.dashboard',
                'url' => Route::has('admin.super.dashboard') ? route('admin.super.dashboard') : '#',
                'patterns' => ['admin.super.*', 'admin.roles*', 'admin.invoices*'],
            ];
        }

        // 2. Aprilo HR
        $hasHrProduct = ! $owner || ($org?->hasActiveProductCategory('hr') ?? false) || ($org?->hasActiveProductCategory('aprilo-hr') ?? false);
        $canAccessHr = ! $user->isEmployee() && $hasHrProduct && (
            $user->isSuperAdmin()
            || $owner
            || $user->isHrAdmin()
            || $user->isDeptManager()
            || $user->hasPermission('hr.dashboard.view')
            || $user->hasPermission('hr.jobs.view')
            || $user->hasPermission('employee.validate')
        );
        if ($canAccessHr && Route::has('admin.hr.dashboard')) {
            $products[] = [
                'key' => 'aprilo_hr',
                'name' => 'Aprilo HR',
                'short' => 'HR Ops',
                'tagline' => 'AI recruitment, people, payroll & assets',
                'accent' => '#16A765',
                'icon' => 'users',
                'home_route' => 'admin.hr.dashboard',
                'url' => route('admin.hr.dashboard'),
                'patterns' => ['admin.hr.*', 'admin.employees*', 'admin.leaves*', 'admin.wfh*', 'admin.idcards*'],
            ];
        }

        // 3. Aprilo AI & Chatbot
        $hasAiProduct = ! $owner || ($org?->hasActiveProductCategory('ai_support') ?? false) || ($org?->hasActiveProductCategory('chatbot') ?? false);
        $canAccessAi = ! $isDedicatedHr && ! $user->isEmployee() && $hasAiProduct && (
            $user->isSuperAdmin()
            || $owner
            || $user->hasPermission('knowledge.sources.view')
            || $user->hasPermission('live_chat.view')
            || $user->hasPermission('dashboard.view')
        );
        if ($canAccessAi && Route::has('admin.dashboard')) {
            $products[] = [
                'key' => 'aprilo_ai',
                'name' => 'Aprilo AI & Chat',
                'short' => 'AI & Chat',
                'tagline' => 'Knowledge base, chatbot & live agents',
                'accent' => '#F39A36',
                'icon' => 'bot',
                'home_route' => 'admin.dashboard',
                'url' => route('admin.dashboard'),
                'patterns' => ['admin.dashboard', 'admin.sources*', 'admin.settings.agent', 'admin.settings.deploy', 'admin.chat*', 'admin.agents*', 'admin.escalations*', 'admin.logs*', 'admin.monitoring*'],
            ];
        }

        // 4. Aprilo Support
        $hasSupport = $user->isSuperAdmin()
            || $user->hasPermission('support.dashboard.view')
            || $user->hasPermission('support.tickets.view')
            || $user->hasPermission('support.settings.manage')
            || ($owner && (($org?->hasActiveProductCategory('support_saas') ?? false) || ($org?->hasActiveProductCategory('aprilo-support') ?? false) || ($org?->hasActiveProductCategory('support') ?? false)));
        if ($hasSupport && ! $isDedicatedHr && ! $user->isEmployee() && Route::has('admin.support.reports')) {
            $products[] = [
                'key' => 'aprilo_support',
                'name' => 'Aprilo Support',
                'short' => 'Support',
                'tagline' => 'Ticketing, SLAs & public forms',
                'accent' => '#087D4A',
                'icon' => 'life-buoy',
                'home_route' => 'admin.support.reports',
                'url' => route('admin.support.reports'),
                'patterns' => ['admin.support.*'],
            ];
        }

        // 5. Aprilo Sales (Revenue & Lead Automation)
        $hasSales = $user->isSuperAdmin()
            || $owner
            || ($org?->hasActiveProductCategory('aprilo-sales') ?? false)
            || ($org?->hasActiveProductCategory('Revenue & CRM Automation') ?? false);
        if ($hasSales && ! $isDedicatedHr && ! $user->isEmployee() && Route::has('admin.sales.dashboard')) {
            $products[] = [
                'key' => 'aprilo_sales',
                'name' => 'Aprilo Sales',
                'short' => 'Sales',
                'tagline' => 'AI lead qualification, WhatsApp & pipelines',
                'accent' => '#0F52BA',
                'icon' => 'trending-up',
                'home_route' => 'admin.sales.dashboard',
                'url' => route('admin.sales.dashboard'),
                'patterns' => ['admin.sales.*'],
            ];
        }

        // 6. Aprilo Commerce / ERP
        $hasEcom = ! $owner || ($org?->hasActiveProductCategory('ecommerce') ?? false);
        $canAccessEcom = ! $isDedicatedHr && ! $user->isEmployee() && $hasEcom && (
            $user->isEcommerceAdmin()
            || $user->hasPermission('ecommerce.dashboard.view')
            || $user->hasPermission('ecommerce.orders.sync')
        );
        if ($canAccessEcom && Route::has('admin.ecommerce.dashboard')) {
            $products[] = [
                'key' => 'aprilo_commerce',
                'name' => 'Aprilo Commerce',
                'short' => 'Commerce',
                'tagline' => 'Catalog sync, orders & store connectors',
                'accent' => '#0E7490',
                'icon' => 'shopping-cart',
                'home_route' => 'admin.ecommerce.dashboard',
                'url' => route('admin.ecommerce.dashboard'),
                'patterns' => ['admin.ecommerce.*'],
            ];
        }

        // 6. Employee Self-Service
        if (! $user->isSuperAdmin() && $user->hasPermission('hr.ess.access') && ($user->isEmployee() || $user->isDeptManager()) && Route::has('admin.ess.dashboard')) {
            $products[] = [
                'key' => 'employee_portal',
                'name' => 'Employee Portal',
                'short' => 'My HR',
                'tagline' => 'Leaves, WFH, requests & self-service',
                'accent' => '#16A765',
                'icon' => 'user',
                'home_route' => 'admin.ess.dashboard',
                'url' => route('admin.ess.dashboard'),
                'patterns' => ['admin.ess.*'],
            ];
        }

        return $products;
    }

    private function detectActiveProduct(array $products): ?array
    {
        foreach ($products as $product) {
            foreach ($product['patterns'] as $pattern) {
                if (request()->routeIs($pattern)) {
                    return $product;
                }
            }
        }

        return $products[0] ?? null;
    }

    private function buildBreadcrumbs(?array $activeProduct, array $sidebarMenu): array
    {
        $crumbs = [];
        if ($activeProduct) {
            $crumbs[] = ['label' => $activeProduct['name'], 'url' => $activeProduct['url']];
        }

        foreach ($sidebarMenu as $group) {
            foreach ($group['items'] ?? [] as $item) {
                if (! empty($item['active'])) {
                    if (! empty($group['header']) && ($activeProduct['name'] ?? '') !== $group['header']) {
                        $crumbs[] = ['label' => $group['header'], 'url' => null];
                    }
                    $crumbs[] = ['label' => $item['title'], 'url' => null];
                    return $crumbs;
                }
            }
        }

        return $crumbs;
    }

    private function buildQuickCreates(User $user): array
    {
        $items = [];
        $owner = $user->role_slug === 'owner';

        if (($user->isHrAdmin() || $owner || $user->hasPermission('hr.jobs.create')) && Route::has('admin.hr.requirements')) {
            $items[] = ['label' => 'New Hiring Requirement', 'sub' => 'Aprilo HR · AI Sourcing', 'url' => route('admin.hr.requirements')];
        }
        if (($user->isHrAdmin() || $owner || $user->hasPermission('hr.dashboard.view')) && Route::has('admin.hr.workflows')) {
            $items[] = ['label' => 'Open Workflow Canvas', 'sub' => 'Aprilo HR · Visual Pipelines', 'url' => route('admin.hr.workflows')];
        }
        if (($user->isHrAdmin() || $owner || $user->hasPermission('hr.dashboard.view')) && Route::has('admin.hr.assets')) {
            $items[] = ['label' => 'Register / Assign Asset', 'sub' => 'Workplace Ops', 'url' => route('admin.hr.assets')];
        }
        if (($user->isHrAdmin() || $owner || $user->hasPermission('hr.dashboard.view')) && Route::has('admin.hr.payroll')) {
            $items[] = ['label' => 'Generate Payslip / Holiday', 'sub' => 'Payroll & Benefits', 'url' => route('admin.hr.payroll')];
        }
        if ($user->isSuperAdmin() && Route::has('admin.super.organizations')) {
            $items[] = ['label' => 'Manage Organizations', 'sub' => 'Platform Admin', 'url' => route('admin.super.organizations')];
        }
        if ($user->hasPermission('knowledge.sources.view') && ! $user->isHrAdmin() && Route::has('admin.sources')) {
            $items[] = ['label' => 'Add Knowledge Source', 'sub' => 'Aprilo AI', 'url' => route('admin.sources')];
        }

        return $items;
    }

    private function flattenSearchItems(array $sidebarMenu): array
    {
        $list = [];
        foreach ($sidebarMenu as $group) {
            $header = $group['header'] ?? 'Navigation';
            foreach ($group['items'] ?? [] as $item) {
                $url = isset($item['route']) && Route::has($item['route'])
                    ? route($item['route'], $item['params'] ?? [])
                    : null;
                if ($url) {
                    $list[] = [
                        'title' => $item['title'],
                        'group' => $header,
                        'url' => $url,
                    ];
                }
            }
        }

        return $list;
    }

    /**
     * Contextual sub-task shortcuts for the floating bottom macOS-style dock.
     */
    private function buildDockItems(?array $activeProduct, array $sidebarMenu): array
    {
        $key = $activeProduct['key'] ?? '';
        $preferredRoutes = match ($key) {
            'platform' => [
                'admin.super.dashboard',
                'admin.super.organizations',
                'admin.super.products',
                'admin.super.analytics',
                'admin.super.revenue',
                'admin.invoices.index',
                'admin.super.monitoring',
            ],
            'aprilo_hr' => [
                'admin.hr.dashboard',
                'admin.hr.requirements',
                'admin.hr.workflows',
                'admin.hr.pipeline',
                'admin.hr.assets',
                'admin.hr.payroll',
                'admin.hr.employees',
            ],
            'aprilo_ai' => [
                'admin.dashboard',
                'admin.sources',
                'admin.chat',
                'admin.escalations',
                'admin.logs',
                'admin.monitoring',
            ],
            'aprilo_support' => [
                'admin.support.reports',
                'admin.support.forms',
                'admin.support.settings',
            ],
            'aprilo_commerce' => [
                'admin.ecommerce.dashboard',
                'admin.ecommerce.platforms',
                'admin.ecommerce.products',
                'admin.ecommerce.orders',
                'admin.ecommerce.licenses',
            ],
            default => [],
        };

        $flatByRoute = [];
        $allFlat = [];
        foreach ($sidebarMenu as $group) {
            foreach ($group['items'] ?? [] as $item) {
                $route = $item['route'] ?? null;
                if (! $route || ! Route::has($route)) {
                    continue;
                }
                $entry = [
                    'title' => $item['title'],
                    'icon' => $item['icon'] ?? 'layout-dashboard',
                    'url' => route($route, $item['params'] ?? []),
                    'active' => ! empty($item['active']),
                ];
                $flatByRoute[$route] = $entry;
                $allFlat[] = $entry;
            }
        }

        $dock = [];
        foreach ($preferredRoutes as $r) {
            if (isset($flatByRoute[$r])) {
                $dock[] = $flatByRoute[$r];
            }
        }

        if (empty($dock)) {
            $dock = array_slice($allFlat, 0, 7);
        }

        return array_slice($dock, 0, 7);
    }

    /**
     * Role-based interactive onboarding tour steps (user can step through or skip).
     */
    private function buildTourSteps(User $user, ?array $activeProduct): array
    {
        $role = $user->role_slug ?? 'admin';

        if ($user->isSuperAdmin()) {
            return [
                [
                    'target' => '#apProductDropdown',
                    'title' => 'Switch Across Aprilo Products',
                    'body' => 'Move between Platform Admin, Aprilo HR, Aprilo AI & Chat, and Aprilo Support without logging in again. Only authorized products appear here.',
                ],
                [
                    'target' => '.ap-sidebar',
                    'title' => 'Collapsible Parent Navigation',
                    'body' => 'Manage organizations, products, RBAC roles, billing, and global audit logs from the left sidebar. Collapse it anytime for an icon-first workspace.',
                ],
                [
                    'target' => '.ap-dock',
                    'title' => 'Floating Sub-Task Shortcut Dock',
                    'body' => 'The bottom dock automatically adapts to your active product and role, giving you one-click access to frequent sub-tasks.',
                ],
                [
                    'target' => '#apSearchTrigger',
                    'title' => 'Instant Command Search (Ctrl+K)',
                    'body' => 'Press Ctrl+K from any screen to jump directly to organizations, workflows, settings, or reports permitted for your role.',
                ],
                [
                    'target' => '#apAiToggleBtn',
                    'title' => 'Contextual Aprilo AI Copilot',
                    'body' => 'Ask live questions about your workspace right from the topbar. The assistant strictly enforces your role permissions and tenant isolation.',
                ],
            ];
        }

        if ($user->isHrAdmin() || $user->isDeptManager()) {
            return [
                [
                    'target' => '.ap-sidebar',
                    'title' => 'Your Aprilo HR Command Center',
                    'body' => 'Navigate hiring requirements, visual AI workflows, candidate pipeline, onboarding eKYC, assets, payroll, holidays, and insurance.',
                ],
                [
                    'target' => '.ap-dock',
                    'title' => 'Quick HR Shortcut Dock',
                    'body' => 'Jump directly between Overview, Requirements, Visual Workflows, Pipeline, Assets, and Payroll with one click.',
                ],
                [
                    'target' => '#apQuickCreateDropdown',
                    'title' => 'Quick Create Actions',
                    'body' => 'Create a new hiring requirement, open the visual workflow canvas, register an asset, or generate a payslip from anywhere.',
                ],
                [
                    'target' => '#apAiToggleBtn',
                    'title' => 'AI HR Co-Pilot',
                    'body' => 'Ask live database questions like "Show pending leave approvals" or "How many laptops are in stock?" with instant answers.',
                ],
            ];
        }

        return [
            [
                'target' => '#apProductDropdown',
                'title' => 'Your Licensed Aprilo Products',
                'body' => 'Switch seamlessly between the products enabled for ' . ($user->organization?->name ?? 'your organization') . '.',
            ],
            [
                'target' => '.ap-sidebar',
                'title' => 'Workspace Navigation',
                'body' => 'Use the left navigation to manage your modules and collapse it anytime for more workspace room.',
            ],
            [
                'target' => '#apSearchTrigger',
                'title' => 'Fast Navigation (Ctrl+K)',
                'body' => 'Press Ctrl+K anytime to search and jump straight to any module you have permission to open.',
            ],
        ];
    }
}
