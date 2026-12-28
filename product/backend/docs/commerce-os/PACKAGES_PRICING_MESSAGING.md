# Aprilo Commerce OS — Business-in-a-Box packages, pricing and messaging

Owner: `aprilo-ecommerce-ceo` · Division: `aprilo-ecommerce` · Status: finalized v1 for group CEO review
Scope: `aprilo-ecommerce` only. Nothing here changes `aprilo-hr` or `aprilo-chatbot`. Any AI-assistant or billing hook that needs a chatbot or shared-billing contract goes through `aprilo-group-ceo`.

All prices are in INR and exclude 18% GST. Setup is one-time. Monthly is billed in advance (annual billing: pay 10 months, get 12).

## 0. Consistency with what exists

| Source | Existing value | How this doc aligns |
| :--- | :--- | :--- |
| `ProductsAndPlansSeeder` — `aprilo-ecommerce` / `store-growth` | ₹1,999/mo | Package 1 Growth entry point is anchored here. Starter sits at ₹1,999 too, so seeded plans map to Starter without a price change. |
| `aprilo-magento-suite` / `single-store` | ₹1,999/mo | Same as Package 1 Starter (Magento module). |
| `aprilo-shopify-app` | ₹999/mo | Stays as the standalone app. Package 1 adds PIM, agent feed, WhatsApp and support on top. |
| Transformation plan | Setup fee + monthly + usage + app maintenance; 72-hour launch | Used as the revenue model for every package. |

Engineering follow-up (not done here, read-only scope): seed 12 plans (4 packages × 3 tiers) plus add-on SKUs under `aprilo-ecommerce` via `aprilo-cto-architect`. Plan slugs are proposed in section 7.

## 1. Shared structure

Every package has the same 4 layers:
1. **Core:** catalog (Agentic PIM), orders, inventory, invoicing, Razorpay/UPI payment links.
2. **Channel:** the vertical's store, app or connector.
3. **Growth:** WhatsApp commerce and CRM.
4. **Care:** 3-tier AI-first support (L1 AI agent, L2 diagnostic agent, L3 engineer).

Tier logic (same across packages):
- **Starter:** go live and take orders.
- **Growth:** branded app and automations.
- **Scale:** multiple locations or stores, priority support, custom work.

## 2. Package 1 — Seller Box (Magento, Shopify, WooCommerce and custom stores)

**ICP:** D2C and multi-brand sellers doing ₹5 lakh–₹5 crore a month on Magento 2, Shopify or WooCommerce. Owner or head of e-commerce. Pain: messy supplier data, invisible to AI shopping assistants, abandoned carts, no support after the agency leaves. Existing Magento clients of Aprilo are the first pilot group.

**What is in the box**
- Two-way connector for one platform (Magento 2, Shopify or WooCommerce): products, stock, price, orders.
- Agentic PIM: upload supplier PDF, Excel or photos; AI cleans titles, attributes and tax codes; you approve before anything goes live.
- Machine-readable catalog: Schema.org JSON-LD and the agent catalog feed at `/api/v1/commerce/{orgSlug}/agent-catalog.json`.
- WhatsApp: order updates, abandoned cart recovery, Razorpay payment links.
- AI support (L1/L2) inside your admin console and WhatsApp.
- Sync health dashboard and failed-webhook retry.

| | Starter | Growth | Scale |
| :--- | :--- | :--- | :--- |
| Setup fee | ₹14,999 | ₹24,999 | ₹49,999 |
| Monthly | ₹1,999 | ₹4,999 | ₹12,999 |
| Stores / connectors | 1 | 2 | Up to 5 |
| Active SKUs | 2,000 | 20,000 | 100,000 |
| AI SKU enrichment (included/mo) | 500 SKUs | 5,000 SKUs | 25,000 SKUs |
| Agent catalog feed | Yes | Yes + live stock and ETA | Yes + order placement by agents |
| WhatsApp automations | Order updates | + Cart recovery, cross-sell | + Segments, campaigns, A/B tests |
| Branded app | — | Branded PWA | PWA + Android app |
| Support | AI L1, business hours L3 | AI L1/L2, 12-hour L3 reply | 24/7 AI, 4-hour L3 reply, named engineer |

## 3. Package 2 — Distributor Box (TradeFlow)

**ICP:** distributors and wholesalers with 50–2,000 retailer customers, taking orders by phone and WhatsApp. Owner or sales head. Pain: manual order entry, missed reorders, slow payment follow-up, GST invoicing errors.

**What is in the box**
- TradeFlow B2B ordering app for retailers (web and branded PWA): MOQ, tiered retailer pricing, scheme and credit limit.
- Order capture on WhatsApp: retailer sends a message or photo, AI drafts the order, salesperson confirms.
- Reorder reminders and low-stock purchase-order drafts.
- GST invoicing, credit ledger and Razorpay payment links for dues.
- Catalog import from supplier sheets with Agentic PIM.
- Tally-ready export (CSV) for your accountant.

| | Starter | Growth | Scale |
| :--- | :--- | :--- | :--- |
| Setup fee | ₹19,999 | ₹39,999 | ₹79,999 |
| Monthly | ₹2,999 | ₹7,999 | ₹19,999 |
| Retailer accounts | 100 | 500 | 2,500 |
| Salesperson logins | 3 | 10 | 40 |
| Price lists | 2 | 6 | Unlimited |
| Credit and dues tracking | Yes | + Auto payment-link reminders | + Credit limits with approval flow |
| Reorder nudges | Manual send | Automatic every 14 days inactive | + Predicted reorder by retailer |
| Branded retailer app | PWA | PWA | PWA + Android app |
| Support | AI L1, business hours L3 | 12-hour L3 reply | 24/7 AI, 4-hour L3 reply |

## 4. Package 3 — Shop Box (shopkeepers and grocery)

**ICP:** kirana, grocery, general and pharmacy-style stores with 1–10 outlets, 200–10,000 SKUs, already losing margin to quick-commerce apps. Owner-operator. Pain: no direct customer relationship, commission on marketplaces, slow billing, no online presence.

**What is in the box**
- Aprilo POS: barcode billing, GST invoice, stock, purchase entry.
- Photo-to-SKU: photograph the shelf or supplier bill; AI builds the catalog.
- Your own branded customer app (PWA, optional Android) with your logo, colors and `yourstore.aprilostore.com` address.
- Delivery partner app: assign, pick up, OTP delivery proof, cash-on-delivery reconciliation into POS.
- WhatsApp: order confirmations, "your usual list" reorder, offers.
- UPI, Razorpay and COD checkout. No commission on orders.

| | Starter | Growth | Scale |
| :--- | :--- | :--- | :--- |
| Setup fee | ₹9,999 | ₹19,999 | ₹39,999 |
| Monthly | ₹999 | ₹2,499 | ₹5,999 |
| Outlets | 1 | 1–3 | Up to 10 |
| POS counters | 1 | 3 | 15 |
| SKUs | 2,000 | 10,000 | 50,000 |
| Branded customer app | PWA | PWA + delivery app | PWA + Android + delivery app |
| Delivery riders | — | 5 | 30 |
| WhatsApp | Order updates | + Reorder list, offers | + Customer segments, campaigns |
| Support | AI L1, business hours L3 | 12-hour L3 reply | 24/7 AI, 4-hour L3 reply |

## 5. Package 4 — Restaurant Box (restaurants, cafes, cloud kitchens)

**ICP:** restaurants, cafes and cloud kitchens with 1–10 outlets, 20–60% of orders from aggregators. Owner or operations head. Pain: 20–30% commission on repeat customers, no customer data, kitchen and delivery on separate tools.

**What is in the box**
- Branded ordering app and website: menu, veg/non-veg badges, modifiers, combos, schedule orders.
- QR table menu and dine-in ordering.
- POS and KOT: kitchen display, printer support, live order status.
- Rider app: assign, pickup, live status, delivery proof.
- WhatsApp: order updates, loyalty, win-back messages for lapsed guests.
- Menu import: upload a menu photo or PDF; AI builds items and modifiers.

| | Starter | Growth | Scale |
| :--- | :--- | :--- | :--- |
| Setup fee | ₹14,999 | ₹29,999 | ₹59,999 |
| Monthly | ₹1,499 | ₹3,499 | ₹8,999 |
| Outlets | 1 | 1–3 | Up to 10 |
| Branded ordering | PWA + QR menu | + Delivery app | + Android app |
| KOT and kitchen display | 1 screen | 3 screens | Per outlet |
| Riders | — | 10 | 60 |
| Loyalty and win-back | Points | + WhatsApp win-back | + Segments, birthday and offer campaigns |
| Support | AI L1, business hours L3 | 12-hour L3 reply | 24/7 AI, 4-hour L3 reply |

## 6. Add-ons (all packages)

### 6.1 Usage
| Item | Price | Notes |
| :--- | :--- | :--- |
| WhatsApp conversations | Meta rate + ₹0.20 per conversation handling fee | Pass-through. Customer-started service replies are free under Meta rules. Check the current Meta India rate card before publishing numbers. |
| WhatsApp included credit | Starter ₹0 · Growth ₹300/mo · Scale ₹1,500/mo | Applied against usage first. |
| AI credits | ₹499 per 1,000 credits | 1 credit = 1 SKU enrichment or 5 AI chat replies or 1 menu/bill photo parse. Growth includes 1,000/mo, Scale 5,000/mo, Starter 200/mo. |
| GMV fee (orders paid in Aprilo apps) | 0% up to ₹2 lakh/mo (Starter), ₹10 lakh/mo (Growth), ₹50 lakh/mo (Scale). 0.5% on the amount above. | Razorpay gateway fee is separate and billed by Razorpay. COD and POS cash orders do not count. |
| Extra riders | ₹49 per rider per month | |
| Extra outlet | ₹999 per month | Packages 3 and 4. |
| Extra store connector | ₹1,499 per month | Package 1. |

### 6.2 White-label app maintenance
The PWA is included in the tier. Native apps need store accounts (merchant pays Google ₹2,100 one-time, Apple about ₹8,700/year) and ongoing updates.

| Item | Price |
| :--- | :--- |
| Store publishing (one app, one store) | ₹4,999 one-time |
| Android app maintenance (customer app) | ₹999/mo |
| Android + iOS maintenance (customer app) | ₹2,499/mo |
| Delivery app maintenance | ₹499/mo |
| Includes | OS-compatibility updates, security patches, brand refresh once a year, store-review fixes, release within 3 business days of a critical bug |
| Excludes | New features, custom screens (quoted at ₹1,500/hour or a fixed fee) |

Scale tier includes Android customer-app maintenance in the monthly fee.

## 7. Plan slugs (for the plan seeder)

`ecom-box-starter|growth|scale`, `trade-box-starter|growth|scale`, `shop-box-starter|growth|scale`, `dine-box-starter|growth|scale`. Add-ons as separate SKUs: `addon-whatsapp-credit`, `addon-ai-credits`, `addon-rider`, `addon-outlet`, `addon-connector`, `app-publish`, `app-android`, `app-android-ios`, `app-delivery`.

## 8. The 72-hour launch promise

**Promise:** if you send the checklist items below, your store, app or ordering link takes its first live order within 72 hours of payment. If we miss it for a reason on our side, you get the setup fee credited against your next two months (50% of setup on Starter and Growth, 100% on Scale).

The clock starts when we have everything on the checklist. Native Android or iOS store approval depends on Google and Apple and is outside the 72 hours; the PWA goes live first.

| Hour | Step |
| :--- | :--- |
| 0–4 | Kickoff call (30 minutes). Tenant created, vertical template chosen, logo and colors captured. |
| 4–24 | Catalog import and AI cleanup. You approve prices and tax rates. Connector or POS linked. |
| 24–48 | Branded app or store configured. Razorpay/UPI, WhatsApp number and invoice details connected. |
| 48–60 | Test orders end to end: order, payment, invoice, delivery or KOT, WhatsApp message. |
| 60–72 | Staff walkthrough, go live, first-week check-in booked. |

**Merchant checklist:** logo and brand colors; product list (sheet, PDF or photos); GST number and bank details; Razorpay account (we help create it); WhatsApp Business number; for Package 1, admin access to the store; for Package 4, menu photo and outlet timings.

**Internal gates (do not skip):** `commerce-qa-security` signs off tenant isolation, webhook HMAC, payment integrity and sibling non-regression before each tenant goes live. AI-enriched prices and tax rates never go live without merchant approval.

## 9. Messaging for apriloinfotech.com

Voice: plain verbs, active voice, sentence case, no filler. Error and empty states say what happened and what to do.

### 9.1 Hero
**Headline:** Your store, app and AI team. Live in 72 hours.
**Subhead:** Aprilo gives sellers, distributors, shopkeepers and restaurants their own branded app, billing, catalog and WhatsApp selling. One monthly price. We keep it running.
**Primary CTA:** Pick your business
**Secondary CTA:** Book a 20-minute demo
**Proof line under hero:** Built on 10 years of Magento and commerce delivery. Payments by Razorpay. Orders and updates on WhatsApp.

The hero opens with the characteristic element: a phone showing a live branded app next to the 72-hour timeline (section 8), not stat cards. Lead with the vertical picker.

### 9.2 Vertical picker
"What do you run?"
- I sell online (Magento, Shopify, WooCommerce)
- I distribute to retailers
- I run a shop or grocery store
- I run a restaurant or cloud kitchen

### 9.3 Per-vertical copy

**Sellers**
- Heading: Make your catalog readable by people and AI shopping assistants.
- Body: Clean up supplier data in minutes, sync it with your store, and publish a feed that ChatGPT, Gemini and WhatsApp assistants can read. Recover abandoned carts on WhatsApp.
- Bullets: Works with Magento 2, Shopify and WooCommerce. You approve every price and tax change. Sync errors retry on their own and tell you what failed.
- Price line: From ₹14,999 setup and ₹1,999 a month.
- CTA: See the seller plan

**Distributors**
- Heading: Stop taking orders by phone.
- Body: Retailers order from their own app or on WhatsApp at their own price list. You get GST invoices, dues and payment links in one place.
- Bullets: Tiered pricing and minimum quantities. Reorder reminders after 14 quiet days. Credit limits per retailer.
- Price line: From ₹19,999 setup and ₹2,999 a month.
- CTA: See the distributor plan

**Shopkeepers and grocery**
- Heading: Your customers, your app, no commission.
- Body: Bill at the counter, update stock, and take home-delivery orders in an app with your name on it. Photograph your shelf to build the catalog.
- Bullets: POS and online stock stay in sync. Delivery app for your riders. Customers reorder their usual list on WhatsApp.
- Price line: From ₹9,999 setup and ₹999 a month.
- CTA: See the shop plan

**Restaurants**
- Heading: Keep the margin on your repeat guests.
- Body: Take orders in your own app, send them to the kitchen screen, and track the rider. Win back guests who stopped ordering with one WhatsApp message.
- Bullets: Menu from a photo. QR table ordering. Kitchen tickets and rider status in one view.
- Price line: From ₹14,999 setup and ₹1,499 a month.
- CTA: See the restaurant plan

### 9.4 How it works (a real sequence)
1. Tell us about your business. 30-minute call.
2. We load your catalog and brand. You approve prices.
3. We test an order end to end.
4. You go live within 72 hours.

### 9.5 Pricing section
Heading: Pick a plan. Upgrade when you grow.
Subhead: Setup fee once. Monthly price after. Usage billed only when you use it.
Table: Starter, Growth, Scale per vertical (section 2–5). Footnote: Prices exclude 18% GST. WhatsApp fees are Meta's rates plus ₹0.20. Orders paid in your app are free of our fee up to your tier's monthly limit.
CTA per tier: Start with Starter / Choose Growth / Talk to us (Scale)

### 9.6 Support block
Heading: Help at any hour.
Body: An AI agent answers how-to questions and fixes common sync and invoice problems. If it can't, an Aprilo engineer takes over. Scale plans get a named engineer.

### 9.7 FAQ

**What does "live in 72 hours" mean?**
Your store or app takes its first real order within 72 hours after you send us your logo, product list, tax and bank details. If we miss it, you get credit on your setup fee. See the full terms on this page.

**Do I get my own app on Google Play and the App Store?**
You get an installable branded app (PWA) at launch. Android and iOS store apps are available on Growth and Scale, or as add-ons. Store review takes extra time that we don't control.

**Do you charge commission on my orders?**
No fee up to your plan's monthly limit. Above it, 0.5% on orders paid in your app. Razorpay charges its own gateway fee. Cash and POS sales are never counted.

**Can I keep my current Shopify, Magento or WooCommerce store?**
Yes. We connect to it and keep products, stock and orders in sync both ways. You don't need to move.

**Who controls my prices and tax rates?**
You do. AI suggests changes. Nothing goes live until you approve it.

**What does WhatsApp cost?**
Meta charges per conversation. We pass that rate through and add ₹0.20 per conversation. Replies to customers who message you first are free under Meta's rules. Your plan includes some credit.

**Is my data separate from other businesses?**
Yes. Each business has its own isolated tenant. Store credentials are encrypted. Webhooks are signature-checked.

**What happens if I cancel?**
You can export your catalog, orders and customers any time. Your app stays live until the end of the paid month.

**Can I switch plans?**
Yes. Upgrade any time and pay the difference for the rest of the month. Downgrade at your next billing date.

**Do you work with my existing POS or accounting software?**
We support Aprilo POS, TradeFlow and the three store platforms directly. We export CSV for Tally. Other systems: ask us about a custom connector.

### 9.8 Closing CTA
Heading: Ready to take your first order?
Buttons: Pick your business · Book a demo
Microcopy under form: We reply within 2 business hours. No card needed to book.

### 9.9 Microcopy examples
- Form success: "Thanks. We'll call you within 2 business hours."
- Form error: "Enter a 10-digit mobile number so we can call you."
- Empty pricing state: "Choose your business type to see prices."
- Do not use: all-caps labels, numbered "01/02/03" badges on non-sequential content, single-word bold highlights in headlines, generic fade-up on every section.

## 10. Open decisions for group CEO

1. Approve the 72-hour credit policy (50% / 100% of setup).
2. Confirm 0.5% GMV fee above the free limit, and whether COD stays excluded.
3. Confirm the shared-billing hook for usage add-ons (WhatsApp, AI credits, GMV) with `aprilo-group-ceo`, since `Plan` and `Subscription` are shared tables.
4. Whether Package 1 Starter replaces the existing `store-growth` ₹1,999 plan or sits beside it.
