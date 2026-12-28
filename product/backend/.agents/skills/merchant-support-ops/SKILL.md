---
name: merchant-support-ops
description: Standards for Aprilo's 24/7 AI-First Merchant Tech Support (L1 Autonomous, L2 Diagnostics, L3 Engineering Escalation) and the 72-Hour Merchant Launch Playbook for shopkeepers, restaurants, grocery stores, distributors, and e-commerce sellers.
---

# Merchant Support & 72-Hour Launch Ops Skill

## 1. 72-Hour Merchant Provisioning Checklist
Every new merchant onboarding tracks verifiable backend gates:
1. **Tenant & Brand Kit:** Organization created, logo/colors/domain configured, vertical selected (`grocery`, `restaurant`, `shopkeeper`, `distributor`, `d2c`).
2. **Catalog Ready:** Initial SKUs imported via AI PIM or synced from Magento/Shopify/WooCommerce/POS.
3. **Payments & Invoicing:** Razorpay / UPI / COD configured and test invoice verified.
4. **WhatsApp & Notifications:** WhatsApp sender verified and order notification templates tested.
5. **Apps Live:** Branded Customer App (PWA/APK) + Delivery Partner App verified with a live test order end-to-end.

## 2. 3-Tier AI Support Architecture
- **L1 Autonomous Support Agent:** Answers merchant questions in console/WhatsApp, checks live connector sync status, resends customer invoices/payment links.
- **L2 Diagnostic Agent:** Inspects failed queue jobs, webhook signature mismatches, Magento/Shopify API errors, and Razorpay verification logs; surfaces safe 1-click retry actions.
- **L3 Human Escalation:** Auto-creates a structured Aprilo Support ticket with full diagnostic context, tenant ID, and reproduction logs when L1/L2 cannot resolve.
