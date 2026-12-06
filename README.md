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

Run migrations and seed demo data (creates 2 organizations, Admin/Manager/Staff users, 100 customers/org, 50 products/org, 500+ orders/org, status histories, notes, and audit logs):

```bash
php artisan migrate --seed
php artisan serve
```

Start the queue worker (in a separate terminal) to process queued notification listeners:

```bash
php artisan queue:work
```

Demo login credentials (password for all seeded users: `Password@123`):
- `admin@acme-technologies.test` (Admin)
- `manager@acme-technologies.test` (Manager)
- `staff@acme-technologies.test` (Staff)

### 2. Frontend Setup

```bash
cd frontend
npm install
```

Create `frontend/.env` if needed (defaults to `http://127.0.0.1:8000/api`):

```env
VITE_API_BASE_URL=http://127.0.0.1:8000/api
```

Start the dev server:

```bash
npm run dev
```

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

- Markdown Reference: [`docs/api-documentation.md`](docs/api-documentation.md)
- Postman Collection (v2.1): [`docs/oms-postman-collection.json`](docs/oms-postman-collection.json)

---

## Architecture & Trade-offs

Detailed breakdowns are in [`docs/architecture.md`](docs/architecture.md), [`docs/database-design.md`](docs/database-design.md), [`docs/order-workflow.md`](docs/order-workflow.md), and [`docs/technical-notes.md`](docs/technical-notes.md).

Key highlights:
- **Thin Controllers + Service Layer:** `OrderController` delegates transactional workflows, pricing math, stock locking, status history, and event dispatch to `OrderService`, while `OrderPolicy` enforces object-level RBAC (e.g., `Staff` only accesses assigned orders).
- **Concurrency & Data Integrity:** `DB::transaction` + `lockForUpdate()` prevents negative stock race conditions; `version` column implements optimistic locking (`409 Conflict` on stale updates).
- **Scalability Mindset:** Composite MySQL indexes on tenant/status/date columns, backend pagination everywhere, and async server-side search in the order wizard (`OrderCreateView.vue`) instead of loading full tables into memory.
- **Database Notifications + Queued Listeners:** Events (`OrderAssigned`, `OrderStatusChanged`, `LowStockDetected`) use `$afterCommit = true` queued listeners (`ShouldQueue`) so transactions never emit phantom notifications if rolled back.

---

## AI Usage Disclosure

AI coding assistants (ChatGPT & Antigravity/Gemini) were used during development for architectural planning, refactoring controllers into Services/FormRequests/Policies/Resources, generating boilerplate tests and documentation, and identifying edge cases. All generated code was reviewed, refactored where needed (e.g., preserving paginator contracts while introducing `JsonResource` transformers, fixing deterministic ordering on `OrderStatusHistory` queries, and securing `Staff` order scoping), and verified by running the full PHPUnit and Vitest suites.
