# Order Management System (OMS)

A production-oriented, multi-tenant **Order Management System (OMS)** built with **Laravel 13 + MySQL 8** on the backend and **Vue 3 + Pinia + Tailwind CSS** on the frontend.

The application manages the full B2B/SaaS order lifecycle — from customer and product catalog management, multi-step order creation, server-side financial calculations, strict state-machine transitions, inventory concurrency locking, queued domain notifications, audit logging, and analytics reporting.

---

## Project Status

| Component | Status |
|---|---|
| Laravel 13 REST API | Implemented |
| Sanctum Authentication & Rate Limiting | Implemented |
| Multi-Tenancy (Organization Isolation) | Implemented |
| RBAC (`Admin`, `Manager`, `Staff`, Platform Admin) | Implemented |
| Platform Admin Organization Management | Implemented |
| Service Layer, Form Requests, Resources, Policies | Implemented |
| Order Lifecycle, Status History & Optimistic Locking | Implemented |
| Inventory Concurrency Locking (`lockForUpdate`) | Implemented |
| Events, Queued Listeners & In-App Notifications | Implemented |
| Dashboard Analytics & Revenue Trends (`day`/`week`/`month`) | Implemented |
| Vue 3 SPA Frontend (Reusable UI System + 5-Step Wizard) | Implemented |
| Automated Backend (PHPUnit) & Frontend (Vitest) Tests | Implemented |
| Postman Collection & GitHub Actions CI | Implemented |

---

## Technology Stack

### Backend
- **PHP 8.3+** & **Laravel 13**
- **MySQL 8** (SQLite `:memory:` for fast automated test execution)
- **Laravel Sanctum** (Bearer token API authentication)
- **Spatie Laravel Permission** (Role & permission management)
- **Laravel Queues, Events & Notifications** (Async notification & low-stock alert processing)
- **PHPUnit** (111 feature/unit tests)

### Frontend
- **Vue 3** (Composition API) & **Vite**
- **Pinia** (Authentication & global state)
- **Vue Router** (Role-guarded SPA routing)
- **Axios** (Centralized HTTP client with token interceptor)
- **Tailwind CSS** + reusable UI component library (`BaseButton`, `BaseInput`, `BaseSelect`, `BaseModal`, `ConfirmDialog`, `StatusBadge`, `PaginationBar`, `SkeletonLoader`, `EmptyState`, `ErrorState`, `NotificationBell`)
- **Vitest** + **Vue Test Utils**

---

## Repository Structure

```text
oms/
├── .github/workflows/ci.yml          # Automated backend + frontend CI pipeline
├── backend/
│   ├── app/
│   │   ├── Events/                   # OrderAssigned, OrderStatusChanged, LowStockDetected
│   │   ├── Exceptions/               # DomainRuleException + global API JSON handlers
│   │   ├── Http/
│   │   │   ├── Controllers/Api/      # Thin REST controllers
│   │   │   ├── Middleware/           # EnsureOrganization, EnsurePlatformAdmin
│   │   │   ├── Requests/             # FormRequest validation classes
│   │   │   └── Resources/            # JsonResource API transformers
│   │   ├── Listeners/                # Queued (ShouldQueue) event listeners
│   │   ├── Models/                   # Eloquent models + OrganizationScope
│   │   ├── Notifications/            # Database notifications
│   │   ├── Policies/                 # OrderPolicy
│   │   ├── Services/                 # OrderService, ActivityLogService
│   │   └── Support/                  # ApiResponse helper
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/                  # RolePermissionSeeder, OmsDemoSeeder
│   ├── routes/api.php
│   └── tests/Feature/
├── frontend/
│   └── src/
│       ├── __tests__/                # Vitest component & view tests
│       ├── components/ui/            # Reusable design-system components
│       ├── composables/              # usePermissions
│       ├── layouts/                  # AppLayout with NotificationBell
│       ├── router/                   # Route-level auth & role guards
│       ├── services/                 # Axios API client
│       ├── stores/                   # Pinia auth store
│       └── views/                    # Dashboard, Orders, Wizard, Details, etc.
├── docs/
│   ├── api-documentation.md
│   ├── architecture.md
│   ├── database-design.md
│   ├── oms-postman-collection.json
│   ├── order-workflow.md
│   └── technical-notes.md
└── README.md
```

---

## Installation & Setup

### Prerequisites
- PHP 8.3+, Composer
- MySQL 8
- Node.js 20+, npm

### 1. Backend Setup

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Configure MySQL in `backend/.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=oms_db
DB_USERNAME=your_mysql_user
DB_PASSWORD=your_mysql_password
QUEUE_CONNECTION=database
```

Create the database in MySQL, then run migrations and seed demo data:

```bash
php artisan migrate --seed
```

The seeders create:
- Two demo organizations.
- Admin, Manager and Staff users for each organization.
- One Platform Admin account.
- Customers, products and sample orders.
- Order status histories, notes, inventory transactions and activity logs.

Start the Laravel development server:

```bash
php artisan serve
```

By default, the backend is available at `http://127.0.0.1:8000`.

### 2. Queue Worker

Start the queue worker in a separate terminal to process queued notification listeners:

```bash
cd backend
php artisan queue:work
```

### 3. Frontend Setup

Open another terminal:

```bash
cd frontend
npm install
```

Create `frontend/.env` if needed. The default API URL is `http://127.0.0.1:8000/api`.

```env
VITE_API_BASE_URL=http://127.0.0.1:8000/api
```

Start the frontend development server:

```bash
npm run dev
```

Open the frontend URL displayed by Vite, usually `http://localhost:5173`.

---

## Demo Accounts

All seeded demo accounts use the following password:

**Password:** `Password@123`

### Platform Admin

| Field | Value |
|---|---|
| Email | `platform@oms.test` |
| Password | `Password@123` |
| Role | Platform Admin |
| Organization | None |
| Access | Organization management |

The Platform Admin is a platform-level account and is not associated with any individual organization.

After logging in, the Platform Admin can:
- View the organizations registered on the platform.
- Create new organizations.
- Update organization details.
- Activate or deactivate organizations.

### Organization Users

| Organization | Role | Email |
|---|---|---|
| Acme Technologies | Admin | `admin@acme-technologies.test` |
| Acme Technologies | Manager | `manager@acme-technologies.test` |
| Acme Technologies | Staff | `staff@acme-technologies.test` |
| Global Retail Solutions | Admin | `admin@global-retail.test` |
| Global Retail Solutions | Manager | `manager@global-retail.test` |
| Global Retail Solutions | Staff | `staff@global-retail.test` |

**Password for all organization users:** `Password@123`

Organization users can access only the data and operations permitted by their organization membership and assigned role.

---

## Running Tests

### Backend (PHPUnit)

```bash
cd backend
php artisan test
```

Verified result: **111 tests passed (409 assertions)**.

### Frontend (Vitest & Production Build)

```bash
cd frontend
npm test
npm run build
```

Verified result: **5 test files / 8 tests passed**, Vite production bundle built cleanly.

---

## API Documentation & Postman

- Markdown API Reference: [docs/api-documentation.md](docs/api-documentation.md)
- Postman Collection (v2.1): [docs/oms-postman-collection.json](docs/oms-postman-collection.json)

Import the Postman collection into Postman and configure the required API base URL and authentication token before testing protected endpoints.

---

## Architecture & Trade-offs

Detailed documentation:

- [Architecture](docs/architecture.md)
- [Database Design](docs/database-design.md)
- [Order Workflow](docs/order-workflow.md)
- [Technical Notes](docs/technical-notes.md)

Key architectural decisions:

- **Thin Controllers + Service Layer:** `OrderController` delegates transactional workflows, pricing calculations, stock locking, status history and event dispatch to `OrderService`. `OrderPolicy` enforces object-level authorization, including restricting Staff access to assigned orders.
- **Multi-Tenancy:** Organization-level data isolation is enforced through organization context and scoped database queries. Platform Admin access is handled separately from organization-level access.
- **Concurrency & Data Integrity:** `DB::transaction` and `lockForUpdate()` help prevent negative stock race conditions. The `version` column implements optimistic locking, returning `409 Conflict` for stale updates.
- **Scalability:** Composite MySQL indexes, backend pagination and server-side search help avoid loading unnecessarily large datasets into the frontend.
- **Database Notifications + Queued Listeners:** Events (`OrderAssigned`, `OrderStatusChanged`, `LowStockDetected`) use queued listeners with after-commit handling to avoid processing notifications for transactions that roll back.

---

## AI Usage Disclosure

AI coding assistants (ChatGPT and Antigravity/Gemini) were used during development for architectural planning, refactoring controllers into Services/Form Requests/Policies/Resources, generating boilerplate tests and documentation, and identifying edge cases.

Generated code was reviewed and modified where needed. Examples include preserving paginator contracts while introducing `JsonResource` transformers, fixing deterministic ordering on `OrderStatusHistory` queries, and securing Staff order scoping.

The final implementation was verified through backend PHPUnit tests, frontend Vitest tests and the frontend production build.