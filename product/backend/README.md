# Aprilo Infotech — Backend Core (`aprilo-backend`)

**Multi-Tenant Laravel 13 + MySQL Platform** powering Aprilo Infotech's three flagship product divisions, hosted on **cPanel** (`https://app.apriloinfotech.com`) and paired with the **Next.js + Firebase Hosting** frontend (`https://apriloinfotech.com`).

- **Repository:** `https://github.com/cstp55/aprilo-backend`
- **Production Backend (cPanel):** `https://app.apriloinfotech.com`
- **Demo Backend (cPanel):** `https://demo.apriloinfotech.com`
- **Public Marketing & Interactive Demo Frontend (Firebase):** `https://apriloinfotech.com` · `https://apriloinfotech.com/demo-env`
- **Detailed Operations & Architecture Runbook:** [`docs/BACKEND_ARCHITECTURE_AND_DEPLOYMENT.md`](docs/BACKEND_ARCHITECTURE_AND_DEPLOYMENT.md)

---

## 1. Platform Divisions

| Division | Core Modules | Key Routes / Consoles |
| :--- | :--- | :--- |
| **Aprilo E-Commerce OS** | Agentic PIM & Machine-Readable Catalog (`JSON-LD` / `MCP`), Magento 2 / Shopify / WooCommerce connectors, White-Label Storefront & Delivery Apps, TradeFlow B2B, Aprilo POS | `/admin/ecommerce/*`, `/api/v1/commerce/*`, `/api/v1/sales/commerce/*` |
| **Aprilo HR** *(Best-Seller)* | AI Resume Evaluation, Visual Workflow Canvas, Multi-Round Interviews, PAN/Aadhaar eKYC Onboarding, Digital Agreements, Assets, Leaves & Payslips, Public Career Portal | `/admin/hr/*`, `/api/v1/hr/*`, `/api/v1/hr/public/*` |
| **Aprilo Chatbot & AI Agent** *(Best-Seller)* | Verifiable RAG Knowledge Base, Website Embed Widget, WhatsApp Cloud API & Teams AI Agent, Live Agent Inbox, Support SLA | `/admin/*`, `/widget/*`, `/api/webhooks/support/*` |
| **Super Admin & Growth** | Multi-Tenant Organizations, Subscriptions, Razorpay Payment Links, GST Invoicing, WhatsApp Campaigns, Firestore Live Analytics & Website Campaign Leads | `/admin/super/dashboard`, `/admin/super/monitoring`, `/admin/super/analytics`, `/admin/super/whatsapp-campaigns` |

---

## 2. Tech Stack & Requirements

- **PHP:** `8.3+` (`mbstring`, `xml`, `bcmath`, `curl`, `pdo_mysql`, `zip`, `gd`, `openssl`)
- **Framework:** Laravel `13.8` + Sanctum `4.3`
- **Database:** MySQL `8.0+` (production & demo) / SQLite (local tests)
- **Frontend Console Assets:** Vite + Tailwind CSS + Vue 3 (HR Console) + Blade
- **Integrations:** Cloud Firestore & Realtime DB (`aprilo-infotech`), Meta WhatsApp Cloud API, Razorpay Payment Links, Gemini / Local AI Providers

---

## 3. Local Development Quickstart

```bash
git clone https://github.com/cstp55/aprilo-backend.git
cd aprilo-backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoShowcaseSeeder
npm install && npm run build
php artisan serve
```

Run tests:
```bash
composer test
```

---

## 4. Dedicated Customer Demo Environment (`demo.apriloinfotech.com`)

We support **two complementary demo layers**:
1. **Instant Self-Serve Interactive Sandbox (No Login):** Hosted on Firebase at `https://apriloinfotech.com/demo-env?product=aprilo-pos&client=CustomerName` — lets customers test Aprilo POS, TradeFlow, Own Brand Customer/Rider App, Magento AI PIM, HR, and AI Agent in seconds.
2. **Full Live Backend Demo (`https://demo.apriloinfotech.com`):** A separate cPanel subdomain backed by its own isolated MySQL database so prospects can log into the real Laravel consoles without touching production data.

### Bootstrap Demo Environment on cPanel
1. Create subdomain `demo.apriloinfotech.com` in cPanel pointing to `/home/<cpanel_user>/demo.apriloinfotech.com/public`.
2. Create an isolated MySQL database (`aprilo_demo_db`) and user in cPanel.
3. Copy `.env.demo.example` to `.env` in `/home/<cpanel_user>/demo.apriloinfotech.com/.env` and set your demo DB credentials + `php artisan key:generate`.
4. Run the safe demo bootstrapper:
   ```bash
   bash scripts/setup-demo.sh
   ```
   *(Optional nightly reset via cPanel Cron: `0 3 * * * cd /home/<user>/demo.apriloinfotech.com && bash scripts/setup-demo.sh --fresh >> storage/logs/demo-reset.log 2>&1`)*

---

## 5. Automated GitHub → cPanel Deployment

Auto-deploy is configured via **[`.github/workflows/deploy-cpanel.yml`](.github/workflows/deploy-cpanel.yml)** and **[`.cpanel.yml`](.cpanel.yml)**:

- Pushing to **`main`** builds production PHP + Vite assets (`public/build`) on GitHub Actions and deploys automatically to **Production (`app.apriloinfotech.com`)**.
- Pushing to **`demo`** (or triggering **Actions → Deploy Aprilo Backend to cPanel → Run workflow → `demo`**) deploys automatically to **Demo (`demo.apriloinfotech.com`)** with an optional checkbox to re-run `DemoShowcaseSeeder`.

### Required GitHub Repository Secrets (`Settings → Secrets and variables → Actions`)

#### Recommended: SSH Deployment (fast, runs migrations & artisan cache automatically)
| Secret Name | Example Value |
| :--- | :--- |
| `CPANEL_SSH_HOST` | `app.apriloinfotech.com` (or server IP) |
| `CPANEL_SSH_USER` | Your cPanel username |
| `CPANEL_SSH_PORT` | `22` (or your host's SSH port, e.g. `2222` / `65002`) |
| `CPANEL_SSH_KEY` | Private SSH key authorized in cPanel → SSH Access |
| `CPANEL_PROD_PATH` | `/home/<user>/app.apriloinfotech.com` |
| `CPANEL_DEMO_PATH` | `/home/<user>/demo.apriloinfotech.com` *(for demo branch)* |
| `CPANEL_PHP_BIN` | `/usr/local/bin/ea-php83` *(optional, defaults to `php`)* |

#### Fallback: FTPS Deployment (if SSH is disabled on your cPanel plan)
| Secret Name | Example Value |
| :--- | :--- |
| `CPANEL_FTP_SERVER` | `ftp.apriloinfotech.com` |
| `CPANEL_FTP_USERNAME` | Your cPanel FTP account username |
| `CPANEL_FTP_PASSWORD` | Your cPanel FTP account password |
| `CPANEL_PROD_FTP_DIR` | `/app.apriloinfotech.com/` |

---

## 6. Key Public & Webhook Endpoints

| Endpoint | Purpose |
| :--- | :--- |
| `POST /api/public/website-leads` | Receives website/campaign/popup demo leads from Firebase `leadsApi` into `marketing_leads` |
| `POST /api/v1/hr/public/demo-requests` | Public Aprilo HR live demo booking endpoint |
| `GET /api/v1/commerce/{orgSlug}/agent-catalog.json` | Machine-readable Schema.org JSON-LD + MCP catalog feed |
| `GET /api/v1/commerce/{orgSlug}/app-config` | White-label customer & delivery app configuration |
| `POST /api/webhooks/razorpay` | Razorpay payment webhook |
| `POST /api/webhooks/support/whatsapp` | Support WhatsApp Cloud API inbound webhook |

See [`docs/BACKEND_ARCHITECTURE_AND_DEPLOYMENT.md`](docs/BACKEND_ARCHITECTURE_AND_DEPLOYMENT.md) for cPanel cron jobs, queue workers, Firestore sync configuration, and troubleshooting.
