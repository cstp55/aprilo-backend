---
name: whatsapp-commerce-growth
description: Playbook for autonomous WhatsApp Commerce, AI sales workflows, abandoned cart recovery, B2B distributor reorder nudges, Razorpay Payment Links, and automated commercial invoicing in Aprilo Commerce OS.
---

# WhatsApp Commerce & Autonomous Growth Skill

## 1. Reuse Existing Aprilo Engines
- **Messaging:** `App\Services\WhatsAppCloudApi` (`sendCustomText`, template messages).
- **Payments:** `App\Services\RazorpayPaymentLinkService` (branded public checkout + coupons + HMAC verification).
- **Invoicing:** `App\Models\Invoice` (centralized `INV-YYYY-XXX` sequence, commercial sales invoice PDF).
- **Workflows:** Visual Workflow Canvas pattern (`trigger -> condition -> AI personalization -> WhatsApp/Email action -> conversion tracking`).

## 2. Core Automated Growth Playbooks
1. **Abandoned Cart Recovery:** Trigger 30 min after cart drop → send personalized WhatsApp reminder with direct resume-checkout / Razorpay link.
2. **B2B Distributor Reorder Loop:** Detect retailers who haven't ordered in `N` days → send 1-tap repeat order summary + payment link.
3. **Order & Delivery Lifecycle:** Instant WhatsApp updates for Order Confirmed (+ Invoice PDF link), Out for Delivery (with rider contact/OTP), and Delivered (+ feedback / loyalty coupon).
4. **Compliance:** Always respect opt-out preferences, rate-limit per customer, and log message delivery status & revenue attribution per tenant.
