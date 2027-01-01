# Aprilo Backend

[![Deploy Aprilo Backend to cPanel](https://github.com/cstp55/aprilo-backend/actions/workflows/deploy-cpanel.yml/badge.svg)](https://github.com/cstp55/aprilo-backend/actions/workflows/deploy-cpanel.yml)

Aprilo Backend is the Laravel API and administration platform for the Aprilo Infotech product suite. It provides multi-tenant commerce, HR and recruitment, support, onboarding, billing, AI/RAG, WhatsApp, and platform management capabilities.

**Production:** [app.apriloinfotech.com](https://app.apriloinfotech.com)  
**Demo:** [demo.apriloinfotech.com](https://demo.apriloinfotech.com)

## Platform capabilities

| Area | Highlights |
| --- | --- |
| Commerce | Catalog and machine-readable feeds, e-commerce integrations, POS and sales modules |
| HR | Recruitment, ATS, candidate evaluation, interviews, onboarding, assets, leave and payroll workflows |
| Chatbot and support | RAG knowledge base, website widget, WhatsApp and Teams integrations, live support and SLAs |
| Growth and billing | Organization provisioning, subscriptions, Razorpay payments, invoicing and analytics |
| Platform operations | Multi-tenant administration, permissions, licenses, extensions and monitoring |

## Repository structure

```text
.
├── .github/workflows/    GitHub Actions deployment workflow
├── .cpanel.yml           cPanel native Git deployment tasks
├── Aprilo Commerce Assistant/
│                         Commerce product requirements and specifications
├── product/
│   ├── backend/          Laravel application
│   └── docs/             Product, architecture and engineering documents
└── outputs/              Generated planning and implementation artifacts
```

The application lives in [`product/backend`](product/backend).

## Technology

- PHP 8.3+
- Laravel 13
- Laravel Sanctum
- MySQL 8 in production and demo environments
- SQLite for local development and tests
- Blade, Vite, Vue 3 and Tailwind CSS
- Razorpay, Meta WhatsApp Cloud API and Gemini/local AI integrations

## Local development

### Prerequisites

- PHP 8.3 or newer
- Composer
- Node.js 22 and npm
- A MySQL database for production-like local development, or SQLite for the default setup

### Start the backend

```bash
git clone https://github.com/cstp55/aprilo-backend.git
cd aprilo-backend/product/backend

composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoShowcaseSeeder
npm run build
php artisan serve
```

The API will normally be available at `http://127.0.0.1:8000`. Laravel's health endpoint is available at `http://127.0.0.1:8000/up`.

> The repository's default `.env.example` uses SQLite. For MySQL or MySQL-compatible hosting, set `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` before migrating.

### Run development services

The Composer development script starts the Laravel server, queue listener, Pail and Vite concurrently:

```bash
cd product/backend
composer run dev
```

### Run tests

```bash
cd product/backend
php artisan test
```

You can target a test suite or test class while developing:

```bash
php artisan test tests/Feature
php artisan test --filter=ExampleTestName
```

Format PHP source with Laravel Pint:

```bash
./vendor/bin/pint
```

## Configuration

Start from [`product/backend/.env.example`](product/backend/.env.example). Do not commit secrets or environment files.

Important integration variables include:

- `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`
- `WHATSAPP_APP_ID`, `WHATSAPP_APP_SECRET`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_VERIFY_TOKEN`
- `GEMINI_API_KEY` or another configured AI provider credential
- `MAIL_*` settings
- `APRILO_SUPPORT_APP_URL`

Use [`product/backend/.env.demo.example`](product/backend/.env.demo.example) as the starting point for an isolated demo environment.

## API overview

The backend exposes versioned product APIs and public webhooks under `/api`. Examples include:

| Endpoint | Purpose |
| --- | --- |
| `POST /api/auth/login` | Authenticate an API or console user |
| `POST /api/widget/chat` | Submit a chatbot/widget message |
| `POST /api/onboarding/initiate` | Start organization onboarding |
| `POST /api/webhooks/razorpay` | Receive Razorpay webhook events |
| `POST /api/webhooks/support/whatsapp` | Receive WhatsApp webhook events |
| `/api/v1/hr/*` | HR, recruitment and onboarding APIs |
| `/api/v1/commerce/*` | Commerce catalogs and application configuration |
| `/api/v1/sales/commerce/*` | Commerce sales APIs |

Route definitions are maintained in [`product/backend/routes`](product/backend/routes).

## Deployment

The repository includes two cPanel deployment paths:

- [`deploy-cpanel.yml`](.github/workflows/deploy-cpanel.yml) validates and tests the Laravel app, builds Vite assets, packages a release and deploys to production or demo over SSH.
- [`.cpanel.yml`](.cpanel.yml) supports cPanel native Git deployment for the production application directory.

Pushing to `main` targets production. Pushing to `demo` targets the demo environment. The workflow can also be run manually from the Actions tab.

Required deployment secrets and cPanel setup are documented in [`product/backend/docs/BACKEND_ARCHITECTURE_AND_DEPLOYMENT.md`](product/backend/docs/BACKEND_ARCHITECTURE_AND_DEPLOYMENT.md).

## Documentation

- [Backend architecture and cPanel deployment](product/backend/docs/BACKEND_ARCHITECTURE_AND_DEPLOYMENT.md)
- [Backend product and engineering README](product/backend/README.md)
- [Aprilo HR operations architecture](product/backend/docs/HR_OPERATIONS_ARCHITECTURE.md)
- [Product requirements](product/backend/docs/PRD_v2.md)
- [Release notes](product/backend/docs/RELEASES.md)
- [Commerce specifications](Aprilo%20Commerce%20Assistant/)

## Contributing

1. Create a focused branch from `main`.
2. Follow the existing Laravel structure and route/middleware conventions.
3. Keep tenant-owned operations scoped to the authorized organization.
4. Add or update tests for API behavior and authorization changes.
5. Run the relevant tests and Laravel Pint before opening a pull request.
6. Never commit `.env` files, private keys, credentials or customer data.
