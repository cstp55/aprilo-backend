---
name: agentic-pim-engineering
description: Standards for building Aprilo's Agentic PIM & Machine-Readable Catalogs: AI SKU ingestion (CSV/Excel/PDF/Image), structured attribute normalization, JSON-LD Schema.org output, and MCP/Agentic commerce feeds.
---

# Agentic PIM & Machine-Readable Catalog Skill

## 1. Canonical SKU Model Requirements
Every catalog item in Aprilo PIM MUST support:
- **Multi-tenant ownership:** `organization_id`, unique `sku` per org, `vertical_type` (`retail`, `grocery`, `restaurant`, `b2b_wholesale`, `d2c`).
- **Rich structured attributes (`attributes_json`):** brand, GTIN/EAN/barcode, HSN/SAC tax code, weight/unit (`250g`, `1kg`, `pack`), dietary/veg flags (restaurants), variant options (size/color/flavor), and MOQ/tiered pricing (distributors).
- **Real-time availability:** `stock_qty`, `stock_status`, `price`, `compare_at_price`, `currency` (ISO 4217, default `INR`).

## 2. AI Ingestion & Enrichment Pipeline
- Accept CSV, Excel, supplier PDF price lists, or product photos.
- Run enrichment asynchronously via queued jobs (`app/Jobs/Commerce/*`) using `GeminiAiProvider`/`LocalAiProvider` with strict JSON schema validation.
- Record `ai_enrichment_status` (`pending`, `enriched`, `approved`, `rejected`) and meter AI usage per organization.
- Never auto-publish price/tax mutations from AI without merchant review or explicit auto-approve rule.

## 3. Machine-Readable Agent Feeds
- Expose `/api/v1/commerce/{orgSlug}/agent-catalog.json` containing:
  - Schema.org `Product` + `Offer` JSON-LD blocks.
  - Structured specs, live stock status, delivery eligibility, and direct checkout / WhatsApp order action URLs.
- Support ETag / `Cache-Control` headers so external AI shopping agents and storefronts fetch catalogs with sub-100ms latency.
