---
name: aprilo-org-hierarchy
description: Corporate organization chart, product division boundaries, and inter-department communication protocol for Aprilo Infotech (Main Group CEO -> Aprilo E-Commerce CEO, Aprilo HR CEO, Aprilo Chatbot & AI Agent CEO). Read before assigning cross-product tasks or touching shared platform services.
---

# Aprilo Infotech — Corporate Hierarchy & Department Isolation Protocol

## 1. Parent Organization & Product Divisions

**Parent Brand:** **Aprilo Infotech** (Legal Entity: **APRILO ENTERPRISES**)
**Main Group CEO:** `aprilo-group-ceo`

Aprilo Infotech operates **three independent product divisions** on one shared Laravel/MySQL platform. Each division has its own **Department CEO**, dedicated specialist agents, and strict code boundaries so no division ever breaks a sibling product:

| Division | Department CEO | Flagship Products & Scope | Specialist Agents |
| :--- | :--- | :--- | :--- |
| **`aprilo-ecommerce`** | `aprilo-ecommerce-ceo` | Unified Agentic E-Commerce OS: Agentic PIM & Machine-Readable Catalogs, Magento 2 / Shopify / WooCommerce / Custom Connectors, TradeFlow, Aprilo POS, White-Label Customer & Delivery Apps (Shopkeepers, Grocery, Restaurants, Distributors), E-Commerce WhatsApp CRM & Merchant Support | `aprilo-cto-architect`, `pim-catalog-engineer`, `store-connector-engineer`, `whitelabel-app-factory`, `growth-crm-agent`, `support-ops-engineer`, `commerce-qa-security` |
| **`aprilo-hr`** *(Best-Seller)* | `aprilo-hr-ceo` | Aprilo HR Operations & AI Recruitment SaaS: ATS, AI Resume Intelligence, Workflow Canvas, Interviews & Offers, Onboarding & eKYC, Payroll/Payslips, Leave/WFH, Employee & Candidate Portals | `engineering-lead`, `solution-architect`, `product-analyst`, `laravel-backend`, `nextjs-frontend`, `qa-engineer`, `security-reviewer` |
| **`aprilo-chatbot`** *(Best-Seller)* | `aprilo-chatbot-ceo` | Aprilo AI & Chatbot Agent: Knowledge Base/RAG, Widget AI & Prompts, Embed Script, Live Agent Chat, WhatsApp/Teams AI Agent, Escalations & Support SLA | Chatbot / AI Support & Platform specialists |

## 2. Strict Non-Breaking Rules (NEVER VIOLATE)
1. **Stay Inside Your Division:** An `aprilo-ecommerce` agent MUST ONLY create/modify `aprilo-ecommerce` files (`app/Models/Commerce/*`, `app/Services/Commerce/*`, `app/Http/Controllers/Api/V1/Commerce/*`, `EcommerceAdminController`, `resources/js/commerce/*`, `tests/Feature/Commerce/*`, `docs/commerce-os/*`).
2. **Protect Sibling Best-Sellers:** NEVER modify `aprilo-hr` routes/controllers/models/migrations or `aprilo-chatbot` / `aprilo-ai` widget, RAG, or live chat pipelines while working on `aprilo-ecommerce`.
3. **Shared Platform Core (Contract-Only Reuse):**
   - Shared services (`Organization`, `User`, `Role`, `Permission`, `Product`, `Plan`, `Subscription`, `Invoice`, `RazorpayPaymentLinkService`, `WhatsAppCloudApi`, `GeminiAiProvider`/`LocalAiProvider`, `DocumentParser`, `AuditLogger`) may be **reused read-only via their existing public methods**.
   - Any additive change to a shared service or shared DB table MUST be approved by `aprilo-group-ceo` with impact review from affected Department CEOs (`aprilo-hr-ceo`, `aprilo-chatbot-ceo`, `aprilo-ecommerce-ceo`).

## 3. Inter-Department Communication Protocol
When one division needs a feature or integration from another division (for example, `aprilo-ecommerce` wants to embed an AI Shopping Assistant powered by `aprilo-chatbot`, or wants a shared billing hook):
1. **Requesting Department CEO** (e.g. `aprilo-ecommerce-ceo`) sends a structured **Cross-Department Request** to **`aprilo-group-ceo`** specifying: *Need, API/Contract Expected, Zero-Impact Guarantee, Target Timeline*.
2. **`aprilo-group-ceo`** validates alignment with parent company priorities and routes the contract request to the **Owning Department CEO** (e.g. `aprilo-chatbot-ceo` or `aprilo-hr-ceo`).
3. **Owning Department** exposes a versioned service/API contract without exposing or breaking its internal implementation.
4. **QA Gate** (`commerce-qa-security` + sibling regression tests) verifies zero regressions before merge.
