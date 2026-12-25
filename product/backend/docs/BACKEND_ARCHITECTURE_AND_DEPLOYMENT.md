# Aprilo Backend — Architecture, Demo Environment & cPanel Auto-Deploy Guide

> **Repo:** `https://github.com/cstp55/aprilo-backend`  
> **Production Backend:** `https://app.apriloinfotech.com` (cPanel, Laravel 13 + MySQL)  
> **Demo Backend:** `https://demo.apriloinfotech.com` (cPanel, isolated Demo DB)  
> **Marketing & Interactive Sandbox Frontend:** `https://apriloinfotech.com` (Next.js static export + Firebase Cloud Functions)

---

## 1. End-to-End System Architecture

```mermaid
flowchart LR
    FE["apriloinfotech.com<br/>(Next.js on Firebase Hosting)"] -->|POST /api/leads| CF["Firebase Cloud Function<br/>leadsApi (Node 22)"]
    FE -->|Direct SDK Write| FS[("Cloud Firestore<br/>leads · product_analytics · conversations")]
    CF -->|Upsert + SMTP Mail| FS
    CF -->|SMTP Alert| MAIL["contact@apriloinfotech.com"]
    CF -->|POST /api/public/website-leads| BE["app.apriloinfotech.com<br/>(Laravel 13 on cPanel)"]
    BE -->|MySQL| DB[("MySQL DB<br/>organizations · marketing_leads · hr_* · ecommerce_*")]
    BE -->|FirebaseSyncService| FS
    FE -->|Interactive Sandbox| DEMO_FE["apriloinfotech.com/demo-env"]
    DEMO_BE["demo.apriloinfotech.com<br/>(Isolated cPanel Demo Backend)"] --> DEMO_DB[("Demo MySQL DB")]
```

---

## 2. cPanel Server Layout & Setup

### Directory Structure (Recommended on cPanel)
- **Production App Root:** `/home/<cpanel_user>/app.apriloinfotech.com`
  - Subdomain Document Root in cPanel **Domains**: `/home/<cpanel_user>/app.apriloinfotech.com/public`
- **Demo App Root:** `/home/<cpanel_user>/demo.apriloinfotech.com`
  - Subdomain Document Root in cPanel **Domains**: `/home/<cpanel_user>/demo.apriloinfotech.com/public`
- **PHP Version:** Select **PHP 8.3** (`ea-php83`) in cPanel **MultiPHP Manager** for both subdomains.

### Required cPanel Cron Jobs (Production)
Open **cPanel → Cron Jobs** and add:

1. **Laravel Scheduler (Every Minute):**
   ```cron
   * * * * * cd /home/<cpanel_user>/app.apriloinfotech.com && /usr/local/bin/ea-php83 artisan schedule:run >> /dev/null 2>&1
   ```
2. **Queue Worker (Every Minute, safe non-overlapping exit when empty):**
   ```cron
   * * * * * flock -n /tmp/aprilo_queue.lock /usr/local/bin/ea-php83 /home/<cpanel_user>/app.apriloinfotech.com/artisan queue:work --queue=default,commerce --stop-when-empty --tries=3 --timeout=90 >> /dev/null 2>&1
   ```
3. **Optional Nightly Demo Reset (3:00 AM IST on Demo Subdomain Only):**
   ```cron
   0 3 * * * cd /home/<cpanel_user>/demo.apriloinfotech.com && PHP_BIN=/usr/local/bin/ea-php83 bash scripts/setup-demo.sh --fresh >> storage/logs/demo-reset.log 2>&1
   ```

---

## 3. Setting Up GitHub Actions Auto-Deploy (`cstp55/aprilo-backend`)

### Option A: SSH Auto-Deploy (Recommended)
1. In **cPanel → SSH Access → Manage SSH Keys**, generate an RSA key pair (or import one) and click **Manage → Authorize** on the public key.
2. Download the private key and add these secrets in GitHub (`https://github.com/cstp55/aprilo-backend/settings/secrets/actions`):
   - `CPANEL_SSH_HOST`: Your cPanel server hostname or IP
   - `CPANEL_SSH_USER`: Your cPanel username
   - `CPANEL_SSH_PORT`: SSH port (check with your host, commonly `22` or `2222`)
   - `CPANEL_SSH_KEY`: Full private key text (`-----BEGIN ... PRIVATE KEY-----`)
   - `CPANEL_PROD_PATH`: `/home/<cpanel_user>/app.apriloinfotech.com`
   - `CPANEL_DEMO_PATH`: `/home/<cpanel_user>/demo.apriloinfotech.com`
   - `CPANEL_PHP_BIN`: `/usr/local/bin/ea-php83` (verify with `which php` or `which ea-php83` in cPanel Terminal)
3. Push to `main`: GitHub Actions builds Composer + Vite assets cleanly, uploads `release.tar.gz`, extracts it without touching `.env` or `storage/logs`, runs `php artisan migrate --force`, refreshes caches, and brings the site back up cleanly.

### Option B: FTPS Auto-Deploy (If Shared cPanel Plan Has No SSH)
Leave `CPANEL_SSH_HOST` empty and configure:
- `CPANEL_FTP_SERVER`
- `CPANEL_FTP_USERNAME`
- `CPANEL_FTP_PASSWORD`
- `CPANEL_PROD_FTP_DIR` (e.g. `/app.apriloinfotech.com/`)

*(Note: With FTP-only deploy, run `php artisan migrate --force` once via cPanel Terminal after schema updates.)*

---

## 4. Demo Environment Playbook (How to Demo Every Product to Customers)

| Step | What to Use | Best For |
| :--- | :--- | :--- |
| **1. Instant Self-Serve Link** | `https://apriloinfotech.com/demo-env?product=<slug>&client=<ShopName>&offer=6m-free` | Send immediately on WhatsApp right after a lead submits a form. Supports `aprilo-pos`, `tradeflow`, `own-brand-ecommerce-app`, `magento-2`, `aprilo-hr`, `aprilo-chatbot`. |
| **2. Live Console Walkthrough** | `https://demo.apriloinfotech.com/admin/login` | Screen-share during Zoom/Google Meet calls to show the real multi-tenant Laravel admin consoles (HR ATS/Workflow/eKYC, Super Admin Analytics, Commerce PIM, WhatsApp Campaigns). |
| **3. Trial Conversion** | `https://apriloinfotech.com/onboarding` | Immediately provision the customer's own live tenant organization on `app.apriloinfotech.com`. |

### Keeping Demo Safe
- `scripts/setup-demo.sh` refuses to run unless `APP_ENV=demo` or `APP_ENV=local`, protecting production from accidental resets.
- Always use Razorpay **Test Mode** keys (`rzp_test_...`) and `MAIL_MAILER=log` in `.env` on `demo.apriloinfotech.com`.

---

## 5. Firebase ↔ Laravel Admin Sync

1. **Leads Flow:** Every form on `apriloinfotech.com` saves to Cloud Firestore `leads` and calls `/api/leads` (`leadsApi` Cloud Function), which emails `contact@apriloinfotech.com` and forwards to `POST https://app.apriloinfotech.com/api/public/website-leads`.
2. **Pull Sync Fallback:** `FirebaseSyncService::syncLeadsToDatabase()` automatically syncs Firestore `leads` into MySQL `marketing_leads` when you visit `/admin/super/dashboard` (or click **Sync Firestore Leads**), using either `storage/app/firebase-service-account.json` or the protected `leadsApi` feed (`APRILO_ADMIN_SYNC_KEY`).
3. **Product Analytics (`/admin/super/analytics`):** To read Firestore `product_analytics` from Laravel, place your Firebase Service Account JSON at `storage/app/firebase-service-account.json` (excluded from Git via `.gitignore`).

---

## 6. Security Checklist Before Pushing to GitHub
- Never commit `.env`, `prod.env`, `*.zip`, or `firebase-service-account.json` (all excluded in `.gitignore`).
- Keep `APP_DEBUG=false` in both production and demo `.env` files.
- Rotate any API keys if they were ever exposed in local logs.
