---
name: whitelabel-app-factory
description: Standards for building Aprilo's White-Label Branded Customer App (Grocery, Restaurant, Shopkeeper, B2B Distributor) and Delivery Partner (Rider) App as fast, config-driven PWAs + Capacitor/TWA mobile wrappers.
---

# White-Label Customer & Delivery App Factory Skill

## 1. Zero-Fork Multi-Tenant Architecture
- NEVER fork codebases per merchant.
- Both apps boot from `GET /api/v1/commerce/{orgSlug}/app-config`, which returns:
  - Brand identity: `display_name`, `logo_url`, `primary_color`, `accent_color`, `font_family`, `vertical` (`grocery`, `restaurant`, `shopkeeper`, `distributor`, `d2c`).
  - Enabled features: `cod_enabled`, `razorpay_enabled`, `whatsapp_order_enabled`, `delivery_slots`, `min_order_amount`, `serviceable_pincodes`.
  - Dynamic PWA manifest (`/manifest/{orgSlug}.webmanifest`) with merchant icon and theme color.

## 2. Vertical-Adaptive Storefront Layouts
- **Grocery & Shopkeeper:** Search-first header, category chips, quick `+ / -` quantity stepper cards, weight/pack selector, delivery slot picker.
- **Restaurant & Cloud Kitchen:** Veg/Non-Veg filter toggle, dish modifier/add-on drawer, kitchen prep ETA, live KOT order status timeline.
- **B2B Distributor (TradeFlow):** Compact SKU table, MOQ & volume-tier pricing badges, quick reorder from past invoices, Razorpay link or credit-limit checkout.

## 3. Delivery Partner (Rider) App
- Authenticated rider login scoped to `organization_id`.
- Live order queue (`assigned` → `picked_up` → `out_for_delivery` → `delivered` / `failed`).
- Capture delivery OTP or photo proof, record COD cash collected, and push real-time status updates to customer WhatsApp & merchant POS.
