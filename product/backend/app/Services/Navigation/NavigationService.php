<?php

namespace App\Services\Navigation;

use App\Models\User;

class NavigationService
{
    public function getSidebarMenu(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $menu = [];
        $owner = $user->role_slug === 'owner';
        $organization = $user->organization;

        // 1. Super Admin Platform Administration Group
        if ($user->isSuperAdmin()) {
            $menu[] = [
                'header' => 'Platform Administration',
                'items' => [
                    [
                        'title' => 'Super Dashboard',
                        'route' => 'admin.super.dashboard',
                        'icon' => 'globe',
                        'active' => request()->routeIs('admin.super.dashboard'),
                    ],
                    [
                        'title' => 'Organizations',
                        'route' => 'admin.super.organizations',
                        'icon' => 'buildings',
                        'active' => request()->routeIs('admin.super.organizations*'),
                    ],
                    [
                        'title' => 'Products & Permissions',
                        'route' => 'admin.super.products',
                        'icon' => 'layers',
                        'active' => request()->routeIs('admin.super.products*'),
                    ],
                    [
                        'title' => 'Platform Control Panel',
                        'route' => 'admin.super.platform.index',
                        'icon' => 'layers',
                        'active' => request()->routeIs('admin.super.platform*'),
                    ],
                    [
                        'title' => 'Roles & RBAC',
                        'route' => 'admin.roles',
                        'icon' => 'shield',
                        'active' => request()->routeIs('admin.roles*'),
                    ],
                    [
                        'title' => 'Firestore Analytics',
                        'route' => 'admin.super.analytics',
                        'icon' => 'bar-chart-2',
                        'active' => request()->routeIs('admin.super.analytics*'),
                    ],
                    [
                        'title' => 'Chat & Token Monitoring',
                        'route' => 'admin.super.monitoring',
                        'icon' => 'activity',
                        'active' => request()->routeIs('admin.super.monitoring*'),
                    ],
                    [
                        'title' => 'Global Revenue',
                        'route' => 'admin.super.revenue',
                        'icon' => 'chart',
                        'active' => request()->routeIs('admin.super.revenue*'),
                    ],
                    [
                        'title' => 'Payments & Invoices',
                        'route' => 'admin.invoices.index',
                        'icon' => 'receipt',
                        'active' => request()->routeIs('admin.invoices*'),
                    ],
                    [
                        'title' => 'Payment Links Generator',
                        'route' => 'admin.super.payment-links',
                        'icon' => 'link',
                        'active' => request()->routeIs('admin.super.payment-links*'),
                    ],
                    [
                        'title' => 'Global Audit Logs',
                        'route' => 'admin.super.logs',
                        'icon' => 'history',
                        'active' => request()->routeIs('admin.super.logs*'),
                    ],
                    [
                        'title' => 'System Cache',
                        'route' => 'admin.super.cache',
                        'icon' => 'settings',
                        'active' => request()->routeIs('admin.super.cache*'),
                    ],
                    [
                        'title' => 'Marketing & Campaigns',
                        'route' => 'admin.super.whatsapp-campaigns',
                        'icon' => 'message-circle',
                        'active' => request()->routeIs('admin.super.whatsapp-campaigns*') || request()->routeIs('admin.super.marketing*'),
                    ],
                    [
                        'title' => 'Aprilo Sales Console',
                        'route' => 'admin.sales.dashboard',
                        'icon' => 'trending-up',
                        'active' => request()->routeIs('admin.sales*'),
                    ],
                    [
                        'title' => 'Aprilo Support Settings',
                        'route' => 'admin.support.settings',
                        'icon' => 'life-buoy',
                        'active' => request()->routeIs('admin.support*'),
                    ],
                ],
            ];
        }

        // 2. Overview / Dashboards Group
        $dashboardItems = [];

        if (! $user->isSuperAdmin()) {
            $hasAi = ! $owner || ($organization?->hasActiveProductCategory('ai_support') ?? false) || ($organization?->hasActiveProductCategory('chatbot') ?? false);
            $hasEcom = ! $owner || ($organization?->hasActiveProductCategory('ecommerce') ?? false);
            $hasHr = ! $owner || ($organization?->hasActiveProductCategory('hr') ?? false) || ($organization?->hasActiveProductCategory('aprilo-hr') ?? false);

            if (! $owner && ($user->hasPermission('hr.dashboard.view') || $user->isHrAdmin() || $user->isDeptManager())) {
                $dashboardItems[] = [
                    'title' => 'HR Dashboard',
                    'route' => 'admin.hr.dashboard',
                    'icon' => 'users',
                    'active' => request()->routeIs('admin.hr.dashboard'),
                ];
            }

            if (($hasEcom && $user->hasPermission('ecommerce.dashboard.view')) || $user->isEcommerceAdmin()) {
                $dashboardItems[] = [
                    'title' => 'E-commerce Dashboard',
                    'route' => 'admin.ecommerce.dashboard',
                    'icon' => 'shopping-cart',
                    'active' => request()->routeIs('admin.ecommerce.dashboard'),
                ];
            }

            if ($owner && $hasAi) {
                $dashboardItems[] = [
                    'title' => 'Aprilo AI Dashboard',
                    'route' => 'admin.dashboard',
                    'icon' => 'bot',
                    'active' => request()->routeIs('admin.dashboard'),
                ];
                if ($hasHr) {
                    $dashboardItems[] = [
                        'title' => 'HR Dashboard',
                        'route' => 'admin.hr.dashboard',
                        'icon' => 'users',
                        'active' => request()->routeIs('admin.hr.dashboard'),
                    ];
                }
            } elseif ($owner && $hasHr && ! $hasAi) {
                $dashboardItems[] = [
                    'title' => 'HR Dashboard',
                    'route' => 'admin.hr.dashboard',
                    'icon' => 'users',
                    'active' => request()->routeIs('admin.hr.dashboard'),
                ];
            } elseif (! $owner && ! $user->isHrAdmin() && ! $user->isDeptManager() && ! $user->isEmployee() && $user->hasPermission('dashboard.view')) {
                $dashboardItems[] = [
                    'title' => 'Main Dashboard',
                    'route' => 'admin.dashboard',
                    'icon' => 'layout-dashboard',
                    'active' => request()->routeIs('admin.dashboard') && ! request()->has('tab'),
                ];
            }
        } else {
            $dashboardItems[] = [
                'title' => 'Operations Console',
                'route' => 'admin.dashboard',
                'icon' => 'layout-dashboard',
                'active' => request()->routeIs('admin.dashboard'),
            ];
        }

        if (! empty($dashboardItems)) {
            $menu[] = [
                'header' => 'Overview',
                'items' => $dashboardItems,
            ];
        }

        // 3. AI & Knowledge (Aprilo AI & Chatbot — only shown inside Aprilo AI & Chat product context)
        $aiItems = [];

        // Dedicated HR & Employee roles never see Chatbot / Knowledge / Live Chat items.
        // Also hide outside the Aprilo AI & Chat product context so Aprilo HR / Platform / Commerce sidebars stay clean.
        $isDedicatedHrRole = in_array($user->role_slug, ['hr_admin', 'dept_manager', 'hr_recruiter', 'recruitment_manager', 'employee'], true);
        $isAiChatContext = request()->routeIs(
            'admin.dashboard',
            'admin.sources*',
            'admin.settings.agent',
            'admin.settings.deploy',
            'admin.chat*',
            'admin.agents*',
            'admin.escalations*',
            'admin.logs*',
            'admin.monitoring*'
        );
        $canAccessAiKnowledge = ! $isDedicatedHrRole && $isAiChatContext && (
            ! $owner
            || ($organization?->hasActiveProductCategory('ai_support') || $organization?->hasActiveProductCategory('chatbot') || $organization?->hasActiveProductCategory('support_saas'))
        );

        if ($canAccessAiKnowledge && $user->hasPermission('knowledge.sources.view')) {
            $aiItems[] = [
                'title' => 'Knowledge Sources',
                'route' => 'admin.sources',
                'icon' => 'book',
                'active' => request()->routeIs('admin.sources*'),
            ];
        }

        if ($canAccessAiKnowledge && $user->hasPermission('widget.settings')) {
            $aiItems[] = [
                'title' => 'Widget AI & Prompts',
                'route' => 'admin.settings.agent',
                'icon' => 'bot',
                'active' => request()->routeIs('admin.settings.agent'),
            ];
        }

        if ($canAccessAiKnowledge && $user->hasPermission('live_chat.view')) {
            $aiItems[] = [
                'title' => 'Live Agent Chat',
                'route' => 'admin.chat',
                'icon' => 'chat',
                'active' => request()->routeIs('admin.chat*'),
            ];
        }

        if ($canAccessAiKnowledge && $user->hasPermission('widget.script')) {
            $aiItems[] = [
                'title' => 'Embed Script (WG)',
                'route' => 'admin.settings.deploy',
                'icon' => 'code',
                'active' => request()->routeIs('admin.settings.deploy'),
            ];
        }

        if (! empty($aiItems)) {
            $menu[] = [
                'header' => 'AI & Knowledge',
                'items' => $aiItems,
            ];
        }

        // 4. Support & Human Review
        $supportItems = [];

        if ($canAccessAiKnowledge && $user->hasPermission('escalations.view')) {
            $supportItems[] = [
                'title' => 'Escalations Queue',
                'route' => 'admin.escalations',
                'icon' => 'alert-triangle',
                'active' => request()->routeIs('admin.escalations*'),
            ];
        }

        if ($canAccessAiKnowledge && $user->hasPermission('logs.view')) {
            $supportItems[] = [
                'title' => 'Interaction Logs',
                'route' => 'admin.logs',
                'icon' => 'file-text',
                'active' => request()->routeIs('admin.logs*'),
            ];
        }

        if ($canAccessAiKnowledge && ($owner || $user->hasPermission('analytics.view'))) {
            $supportItems[] = [
                'title' => 'Chat & Token Usage',
                'route' => 'admin.monitoring',
                'icon' => 'activity',
                'active' => request()->routeIs('admin.monitoring*'),
            ];
        }

        if (! empty($supportItems)) {
            $menu[] = [
                'header' => 'Review & Auditing',
                'items' => $supportItems,
            ];
        }

        // 5. Recruitment & AI Workflows (Dedicated Left-Nav Pages — No Tab Clutter)
        $canAccessHr = ! $owner || ($organization?->hasActiveProductCategory('hr') || $organization?->hasActiveProductCategory('aprilo-hr'));
        $hasHrConsoleAccess = $canAccessHr && (
            $user->hasPermission('hr.dashboard.view')
            || $user->isHrAdmin()
            || $user->isDeptManager()
            || $user->hasPermission('hr.jobs.view')
        );

        if ($hasHrConsoleAccess) {
            $menu[] = [
                'header' => 'Recruitment & Workflows',
                'items' => [
                    [
                        'title' => 'Hiring Requirements',
                        'route' => 'admin.hr.requirements',
                        'icon' => 'briefcase',
                        'active' => request()->routeIs('admin.hr.requirements'),
                    ],
                    [
                        'title' => 'Workflows & Pipelines',
                        'route' => 'admin.hr.workflows',
                        'icon' => 'git-branch',
                        'active' => request()->routeIs('admin.hr.workflows'),
                    ],
                    [
                        'title' => 'Sourcing Plugins & Web Search',
                        'route' => 'admin.hr.sources',
                        'icon' => 'plug',
                        'active' => request()->routeIs('admin.hr.sources*'),
                    ],
                    [
                        'title' => 'Candidate Pipeline',
                        'route' => 'admin.hr.pipeline',
                        'icon' => 'layers',
                        'active' => request()->routeIs('admin.hr.pipeline'),
                    ],
                    [
                        'title' => 'Interviews & Offers',
                        'route' => 'admin.hr.interviews',
                        'icon' => 'calendar',
                        'active' => request()->routeIs('admin.hr.interviews'),
                    ],
                ],
            ];
        }

        // 5a. People & HR Operations
        $hrItems = [];

        if ($hasHrConsoleAccess || ($canAccessHr && $user->hasPermission('employee.validate'))) {
            $hrItems[] = [
                'title' => 'Employees & Org',
                'route' => 'admin.hr.employees',
                'icon' => 'users',
                'active' => request()->routeIs('admin.hr.employees') || request()->routeIs('admin.employees*'),
            ];
            $hrItems[] = [
                'title' => 'Onboarding & eKYC',
                'route' => 'admin.hr.onboarding',
                'icon' => 'shield',
                'active' => request()->routeIs('admin.hr.onboarding'),
            ];
            $hrItems[] = [
                'title' => 'ID Cards',
                'route' => 'admin.hr.documents',
                'icon' => 'credit-card',
                'active' => request()->routeIs('admin.hr.documents') || request()->routeIs('admin.idcards*'),
            ];
            $hrItems[] = [
                'title' => 'Payroll, Holidays & Insurance',
                'route' => 'admin.hr.payroll',
                'icon' => 'receipt',
                'active' => request()->routeIs('admin.hr.payroll'),
            ];
        }

        if ($canAccessHr && $user->hasPermission('employee.leaves.manage')) {
            $hrItems[] = [
                'title' => 'Leave Requests',
                'route' => 'admin.hr.approvals',
                'icon' => 'calendar',
                'active' => request()->routeIs('admin.hr.approvals') || request()->routeIs('admin.leaves*'),
            ];
        }

        if ($canAccessHr && $user->hasPermission('employee.wfh.manage')) {
            $hrItems[] = [
                'title' => 'WFH Requests',
                'route' => 'admin.wfh',
                'icon' => 'home',
                'active' => request()->routeIs('admin.wfh*'),
            ];
        }

        if ($canAccessHr && $user->hasPermission('hr.requests.manage')) {
            $hrItems[] = [
                'title' => 'Special Requests',
                'route' => 'admin.hr.requests',
                'icon' => 'file-text',
                'active' => request()->routeIs('admin.hr.requests*'),
            ];
        }

        if (! empty($hrItems)) {
            $menu[] = [
                'header' => 'HR Operations',
                'items' => $hrItems,
            ];
        }

        // 5b. Admin & Workplace Operations + Analytics & HR Settings
        if ($hasHrConsoleAccess) {
            $menu[] = [
                'header' => 'Admin & Workplace',
                'items' => [
                    [
                        'title' => 'Asset Management',
                        'route' => 'admin.hr.assets',
                        'icon' => 'package',
                        'active' => request()->routeIs('admin.hr.assets'),
                    ],
                    [
                        'title' => 'Procurement & POs',
                        'route' => 'admin.hr.procurement',
                        'icon' => 'shopping-bag',
                        'active' => request()->routeIs('admin.hr.procurement'),
                    ],
                    [
                        'title' => 'Resource Intelligence',
                        'route' => 'admin.hr.intelligence',
                        'icon' => 'chart',
                        'active' => request()->routeIs('admin.hr.intelligence'),
                    ],
                    [
                        'title' => 'HR Mail Inbox',
                        'route' => 'admin.hr.mail',
                        'icon' => 'mail',
                        'active' => request()->routeIs('admin.hr.mail'),
                    ],
                    [
                        'title' => 'HR Settings & Roles',
                        'route' => 'admin.hr.settings',
                        'icon' => 'settings',
                        'active' => request()->routeIs('admin.hr.settings'),
                    ],
                ],
            ];
        }

        // 5b. Employee Self-Service (ESS)
        if (! $user->isSuperAdmin() && $user->hasPermission('hr.ess.access') && ($user->isEmployee() || $user->isDeptManager())) {
            $menu[] = [
                'header' => 'Employee Self-Service',
                'items' => [
                    [
                        'title' => 'My HR Portal',
                        'route' => 'admin.ess.dashboard',
                        'icon' => 'layout-dashboard',
                        'active' => request()->routeIs('admin.ess.dashboard'),
                    ],
                    [
                        'title' => 'My Leaves & WFH',
                        'route' => 'admin.ess.leaves',
                        'icon' => 'calendar',
                        'active' => request()->routeIs('admin.ess.leaves*'),
                    ],
                    [
                        'title' => 'My Special Requests',
                        'route' => 'admin.ess.requests',
                        'icon' => 'file-text',
                        'active' => request()->routeIs('admin.ess.requests*'),
                    ],
                ],
            ];
        }

        // 6. E-commerce Ops
        $ecomItems = [];
        $canAccessEcom = ! $owner || ($organization?->hasActiveProductCategory('ecommerce'));

        if ($canAccessEcom && $user->hasPermission('ecommerce.platforms.connect')) {
            $ecomItems[] = [
                'title' => 'Store Connectors',
                'route' => 'admin.ecommerce.platforms',
                'icon' => 'link',
                'active' => request()->routeIs('admin.ecommerce.platforms*'),
            ];
        }

        if ($canAccessEcom && $user->hasPermission('ecommerce.products.sync')) {
            $ecomItems[] = [
                'title' => 'Product Catalog & Sync',
                'route' => 'admin.ecommerce.products',
                'icon' => 'package',
                'active' => request()->routeIs('admin.ecommerce.products*'),
            ];
        }

        if ($canAccessEcom && $user->hasPermission('ecommerce.orders.sync')) {
            $ecomItems[] = [
                'title' => 'Orders Sync',
                'route' => 'admin.ecommerce.orders',
                'icon' => 'shopping-bag',
                'active' => request()->routeIs('admin.ecommerce.orders*'),
            ];
        }

        if ($canAccessEcom && $user->hasPermission('ecommerce.licenses.manage')) {
            $ecomItems[] = [
                'title' => 'Plugin License Keys',
                'route' => 'admin.ecommerce.licenses',
                'icon' => 'key',
                'active' => request()->routeIs('admin.ecommerce.licenses*'),
            ];
        }

        if (! empty($ecomItems)) {
            $menu[] = [
                'header' => 'E-commerce Ops',
                'items' => $ecomItems,
            ];
        }

        // 7. Aprilo Support Desk & Forms
        $canAccessSupport = $user->isSuperAdmin()
            || $user->hasPermission('support.settings.manage')
            || $user->hasPermission('support.forms.manage')
            || $user->hasPermission('support.tickets.view')
            || $user->hasPermission('support.dashboard.view')
            || ($owner && ($organization?->hasActiveProductCategory('support_saas') || $organization?->hasActiveProductCategory('aprilo-support') || $organization?->hasActiveProductCategory('support')));

        if ($canAccessSupport) {
            $supportNavItems = [];

            if ($user->isSuperAdmin() || $owner || $user->hasPermission('support.dashboard.view') || $user->hasPermission('support.tickets.view') || $user->hasPermission('support.settings.manage')) {
                $supportNavItems[] = [
                    'title' => 'Ticket Monitor & Reports',
                    'route' => 'admin.support.reports',
                    'icon' => 'activity',
                    'active' => request()->routeIs('admin.support.reports*') || request()->routeIs('admin.support.monitor*'),
                ];
            }

            if ($user->isSuperAdmin() || $owner || $user->hasPermission('support.settings.manage') || $user->hasPermission('support.sla.manage') || $user->hasPermission('support.dashboard.view')) {
                $supportNavItems[] = [
                    'title' => 'Portal & SLA Settings',
                    'route' => 'admin.support.settings',
                    'icon' => 'settings',
                    'active' => request()->routeIs('admin.support.settings*'),
                ];
            }

            if ($user->isSuperAdmin() || $owner || $user->hasPermission('support.forms.manage') || $user->hasPermission('support.settings.manage') || $user->hasPermission('support.tickets.manage')) {
                $supportNavItems[] = [
                    'title' => 'Ticket Forms Builder',
                    'route' => 'admin.support.forms',
                    'icon' => 'file-text',
                    'active' => request()->routeIs('admin.support.forms*'),
                ];
            }

            if (! empty($supportNavItems)) {
                $menu[] = [
                    'header' => 'Aprilo Support',
                    'items' => $supportNavItems,
                ];
            }
        }

        // 8. Administration & Settings
        $adminItems = [];

        if ((! $owner || $canAccessAiKnowledge) && $user->hasPermission('roles.manage')) {
            $adminItems[] = [
                'title' => 'Roles & Permissions',
                'route' => 'admin.roles',
                'icon' => 'shield',
                'active' => request()->routeIs('admin.roles*'),
            ];
        }

        if ($canAccessAiKnowledge && $user->hasPermission('plugins.connect')) {
            $adminItems[] = [
                'title' => 'Channel Connectors',
                'route' => 'admin.settings.connect',
                'icon' => 'cpu',
                'active' => request()->routeIs('admin.settings.connect*'),
            ];
        }

        if ($user->hasPermission('billing.view') || $user->role_slug === 'owner' || $user->isSuperAdmin()) {
            $adminItems[] = [
                'title' => 'Payments & Invoices',
                'route' => 'admin.invoices.index',
                'icon' => 'receipt',
                'active' => request()->routeIs('admin.invoices*'),
            ];
            $adminItems[] = [
                'title' => 'Billing & Plans',
                'route' => 'admin.settings.pricing',
                'icon' => 'dollar-sign',
                'active' => request()->routeIs('admin.settings.pricing'),
            ];
        }

        if (! empty($adminItems)) {
            $menu[] = [
                'header' => 'Administration',
                'items' => $adminItems,
            ];
        }

        return $menu;
    }
}
