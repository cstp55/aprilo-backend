# Aprilo AI — Enterprise Platform UI Transformation Plan

**Date:** 2026-12-15  
**Target Codebase:** `E:\aprilo\product\backend` (Laravel 13.19, Vite 8.4, Vue 3.5, Tailwind v4)

## 1. Architecture Audit & Frontend Modernization Evaluation

### Current State
- **Backend:** Multi-tenant Laravel 13 with Sanctum + Web session auth, granular RBAC (`Role`, `Permission`, `CheckPermission`), product entitlements (`OrganizationEntitlement`), and 5 product lines (Platform Admin, Aprilo AI/Chatbot, Aprilo HR, Aprilo Support, Aprilo Commerce).
- **Frontend:** Hybrid architecture — ~30 Blade admin views extending `resources/views/admin/layout.blade.php`, plus a Vue 3 SPA (`resources/js/hr/HrApp.vue`) mounted inside `/admin/hr`.

### Option Comparison (A vs. B vs. C)
| Option | Trade-offs | Verdict |
|---|---|---|
| **A. Unified Aprilo Shell in Blade + Progressive Vue 3 Islands** | Zero backend controller rewrites, 100% immediate visual transformation across all ~30 Blade screens AND the Vue 3 HR Console, preserves all routes/sessions/RBAC, allows migrating individual high-value modules to Vue 3 or Inertia incrementally without big-bang risk. | **Selected for Phase 1–4 Pilot & Shell** |
| **B. Inertia.js + Vue 3** | Strong SPA feel for new pages, but requires adding `inertiajs/inertia-laravel` + rewriting controller responses (`return Inertia::render(...)`) across every Blade controller. | **Recommended for Phase 5+ new product dashboards** once the shared shell & design tokens are live. |
| **C. Decoupled Vue SPA** | Duplicates auth/routing and risks breaking Blade admin workflows. | **Rejected** |

---

## 2. Finalized Aprilo Enterprise Design Tokens

Preserves the existing Aprilo logo (`/logo.png`), green primary identity, and orange accent identity while elevating visual precision:

- `--aprilo-green: #16A765` (Primary brand green, active indicators, primary CTAs)
- `--aprilo-green-deep: #087D4A` (Hover/pressed primary, active text contrast)
- `--aprilo-orange: #F39A36` (Secondary brand accent — alerts, AI highlights, badges)
- `--aprilo-navy: #172A35` (High-contrast headings & dark accents)
- `--aprilo-bg: #F5F7F5` (Main workspace canvas)
- `--aprilo-surface: #FFFFFF` (Elevated cards, modals, sidebar, topbar)
- `--aprilo-surface-alt: #F0F5F1` (Subtle tinted panels, active hover states)
- `--aprilo-ink: #172B26` (Primary text)
- `--aprilo-muted: #75847D` (Secondary text & metadata)
- `--aprilo-border: #E5EBE6` (Crisp 1px structural hairline borders)
- `--aprilo-success: #16A765` | `--aprilo-warning: #E9A23B` | `--aprilo-error: #DC5B5B`

Typography: `Outfit` (600–700 display/headings) + `Inter` (400–600 UI body & tables, `tabular-nums` for KPIs).

---

## 3. Centralized Multi-Product Registry (`ProductRegistryService`)
Every product registers its `key`, `name`, `tagline`, `accent`, `home_route`, `route_patterns`, and permission/entitlement resolver in `App\Services\Navigation\ProductRegistryService`.
- Users with access to multiple products switch seamlessly via the topbar **Product Switcher** without re-authenticating.
- Unauthorized products and routes are never exposed to the UI and remain enforced on the backend via `CheckPermission`.

---

## 4. Phased Rollout
1. **Phases 1–4 (Completed in this slice):** Design System (`resources/css/aprilo-design-system.css`), `ProductRegistryService`, unified Global Application Shell (`admin/layout.blade.php`) with collapsible icon-first sidebar + tooltips, compact topbar with Product Switcher, Breadcrumbs, `Ctrl+K` Global Command Search, Quick Create, Contextual AI Copilot drawer, and smooth `prefers-reduced-motion`-safe micro-interactions.
2. **Phase 5:** Role-specific Dashboard upgrades (Super Admin, HR Admin, Chatbot Admin, ERP/Commerce Admin) using shared KPI & Apache ECharts widgets.
3. **Phase 6–8:** Progressive Vue 3 / Inertia module migration, full regression & mobile QA.
