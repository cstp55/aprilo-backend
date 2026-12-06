# Aprilo HR Operations — Architecture & Business Logic Guide

## 1. Multi-Product Backend Architecture
`E:\aprilo\product\backend` is a multi-tenant Laravel SaaS platform hosting multiple business products under one unified identity, billing (Razorpay), and RBAC engine:
- **Aprilo AI & Chatbot** (`ai_support`, `chatbot`) — Website AI widget, RAG knowledge base, live agent chat, WhatsApp/Teams connectors.
- **Aprilo Support** (`support_saas`) — IT/SaaS ticketing, SLA tracking, public support portal & dynamic form builder.
- **Aprilo Commerce** (`ecommerce`) — Magento 2 / Shopify connectors, catalog sync, plugin license management.
- **Aprilo HR** (`hr` / `aprilo-hr`) — End-to-end corporate HR Operations SaaS with Vue 3 interactive workspace and Employee Self-Service (ESS) portal.

Navigation and route access are strictly isolated per organization's active product subscriptions (`organization_products` / `subscriptions`) and per user's RBAC role (`roles` / `permissions` / `NavigationService`).

---

## 2. HR Operations Modules Implemented

### 2.1 Vue 3 HR Operations Workspace (`/admin/hr`)
Mounted via Vite (`resources/js/hr/main.js` -> `HrApp.vue`) and backed by session-authenticated JSON APIs (`/admin/hr/api/*`), providing instant client-side switching across 7 operational views:
1. **Overview:** Real-time workforce, approvals, hiring, and checklist KPIs + inline approval queues.
2. **Hiring ATS:** Publish job openings with required skills, add candidates with automatic **AI Fit Scoring (0–100% match + skill gap summary)**, move candidates across stages (`applied → screening → interview → offer → hired → rejected`), and **1-click Hire & Start Onboarding**.
3. **Onboarding:** Launch 6-step cross-team onboarding checklists (HR, IT, Manager) for new joiners with live progress bars and instant task toggling.
4. **Offboarding & Exit:** Log resignations with notice period & Last Working Day (LWD), auto-trigger 6-step clearance checklists, track Full & Final (FnF) status (`pending → processed → settled`), record exit interview notes, and auto-suspend ID cards on exit completion.
5. **Letters & Docs:** Generate official HR letters from customizable merge-token templates (Offer Letter, NOC, Salary Certificate, Experience & Relieving Letter) with unique reference numbers (`LTR-YYYY-NNNN`) and clean **Print / Save as PDF** letterhead view.
6. **Approvals:** Unified console for Leave Requests, WFH Requests, and Special HR Requests (NOC, certificates, IT assets, reimbursements, confidential POSH/grievances).
7. **People:** Fast searchable employee directory with inline "Add Team Member" workflow.

### 2.2 Employee Self-Service Portal (`/admin/ess`)
Dedicated portal for `employee` (and `dept_manager`) accounts:
- Live leave balances per leave type (`CL`, `SL`, `EL`, `LOP`).
- Digital Employee ID Card preview.
- Self-service forms to apply for Leave (full/half day), request WFH, or raise Special HR Requests (including confidential grievance/POSH).

---

## 3. Demo Organization Seed (`Aprilo Infotech`)
Run `php artisan db:seed --class=ApriloInfotechHrDemoSeeder` to populate a complete corporate tenant (**Aprilo Infotech**) with active `aprilo-hr` subscription:

| Role | Name | Email | Password | Emp ID | Portal Landing |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Owner** | Chandan Singh | `owner@apriloinfotech.com` | `password` | `APR-001` | `/admin/hr` |
| **HR Admin** | Meera Kapoor | `hr@apriloinfotech.com` | `password` | `APR-002` | `/admin/hr` |
| **Eng Manager** | Arjun Mehta | `manager@apriloinfotech.com` | `password` | `APR-003` | `/admin/hr` (Team-scoped) |
| **Senior Dev** | Rohit Verma | `rohit.dev@apriloinfotech.com` | `password` | `APR-004` | `/admin/ess` |
| **Vue Dev** | Priya Nair | `priya.dev@apriloinfotech.com` | `password` | `APR-005` | `/admin/ess` |
| **QA Engineer** | Neha Joshi | `neha.qa@apriloinfotech.com` | `password` | `APR-006` | `/admin/ess` |
| **New Joiner** | Kabir Sharma | `kabir.dev@apriloinfotech.com` | `password` | `APR-007` | `/admin/ess` (Active Onboarding) |
| **Exiting Staff** | Amit Tiwari | `amit.support@apriloinfotech.com` | `password` | `APR-008` | `/admin/ess` (Active Offboarding) |

---

## 4. Next Planned Phase (Phase 4)
- Attendance Check-In/Out & Shift Rosters
- Monthly Payroll Input Export (LOP + Reimbursements + PF/ESIC/TDS summary)
- Conversational HR Bot Actions via WhatsApp Cloud API & Microsoft Teams (*"Apply casual leave tomorrow"*, *"Send my NOC"*)
- Public Organization Careers Page (`/careers/{org-slug}`)
