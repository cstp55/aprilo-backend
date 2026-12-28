---
name: agentic-commerce-os
description: Authoritative architecture, product portfolio, multi-tenant rules, and execution constitution for Aprilo Agentic Commerce OS (Agentic PIM, Magento/Shopify/WooCommerce/POS/TradeFlow Connectors, White-Label Customer & Delivery Apps, WhatsApp Commerce, and AI Merchant Support). Read before modifying any Commerce OS feature.
---

# Aprilo E-Commerce (`aprilo-ecommerce`) — Agentic Commerce OS Master Skill

## 0. Strict Department Boundary (READ FIRST)
- **Division:** `aprilo-ecommerce` under parent company **Aprilo Infotech** (`APRILO ENTERPRISES`).
- **Department CEO:** `aprilo-ecommerce-ceo` (reports to Main Group CEO `aprilo-group-ceo`).
- **Sibling Flagship Products (DO NOT TOUCH OR BREAK):**
  - `aprilo-hr` (owned by `aprilo-hr-ceo`) — HR Operations, ATS, Workflow Canvas, Payroll, ESS.
  - `aprilo-chatbot` / `aprilo-ai` (owned by `aprilo-chatbot-ceo`) — Knowledge Base/RAG, Website Widget, Live Agent Chat, Support SLA.
- **Inter-Department Protocol:** Read `.agents/skills/aprilo-org-hierarchy/SKILL.md`. Any cross-department request or shared-platform change MUST be routed through `aprilo-group-ceo`.

## 1. Strategic Context
Within **`aprilo-ecommerce`**, we are unifying Aprilo's commerce tools into one **AI-Native Agentic Commerce Operating System** serving:
1. **E-Commerce Owners** (Magento 2, Shopify, WooCommerce, Custom Commerce) — Agentic Machine-Readable Catalog (PIM), real-time sync, AI shopping & conversion workflows.
2. **Distributors & Wholesalers** (TradeFlow B2B) — Tiered pricing, MOQ, credit tracking, automated WhatsApp reorders & Razorpay payment links.
3. **Shopkeepers & Grocery Stores** — Aprilo POS ↔ Live Inventory ↔ Branded Store App ↔ Delivery Partner App.
4. **Restaurant & Cloud Kitchen Owners** — Branded Menu/Ordering App, modifiers, KOT/POS sync, Rider Delivery App, zero-commission repeat orders.

Authoritative strategy plan: `docs/APRILOINFOTECH_AGENTIC_TRANSFORMATION_PLAN.md`.

## 2. Platform Preservation & Reuse Rules
1. **Single Multi-Tenant Core:** Laravel 13 + MySQL (`E:\aprilo\product\backend`) remains the system of record.
2. **Reuse Shared Services:** Always reuse `Organization`, `User`, `Role`, `Permission`, `Product`, `Plan`, `Subscription`, `Invoice`, `RazorpayPaymentLinkService`, `WhatsAppCloudApi`, `GeminiAiProvider`/`LocalAiProvider`, `DocumentParser`, `AuditLogger`, and existing `EcommerceAdminController` / Support SLA engines.
3. **Versioned APIs:** All new Commerce OS APIs live under `/api/v1/commerce/*` with strict `organization_id` scoping.
4. **Zero Regressions:** Never break existing `aprilo-hr`, `aprilo-ai`, `aprilo-chatbot`, `aprilo-support`, or `aprilo-ecommerce` routes or tests.
5. **Security & AI Governance:**
   - Encrypt third-party store credentials (Magento/Shopify/WooCommerce API keys) at rest.
   - Validate webhook HMAC signatures and enforce idempotency keys on all inbound order/payment webhooks.
   - Validate all AI catalog/workflow outputs against strict JSON schemas; never silently overwrite live merchant prices or tax rates without guardrails/approval.
