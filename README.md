# Order Management System (OMS)

A multi-tenant Order Management System built with Laravel 13 and MySQL.

The application provides APIs for managing organizations, users, customers, products, orders, inventory, assignments, dashboards, and reports.

The project focuses on secure organization-level data isolation, role-based permissions, reliable order processing, inventory consistency, and automated testing.

## Project Status

| Component | Status |
|---|---|
| Laravel backend | Implemented |
| REST APIs | Implemented |
| Authentication and authorization | Implemented |
| Multi-tenancy | Implemented |
| Customer management | Implemented |
| Product management | Implemented |
| Order management | Implemented |
| Inventory management | Implemented |
| Dashboard and reports | Implemented |
| Automated backend tests | Implemented |
| Vue frontend | Planned |

## Technology Stack

### Backend
- PHP 8.5
- Laravel 13
- MySQL 8
- Laravel Sanctum
- Spatie Laravel Permission
- Eloquent ORM
- PHPUnit

### Planned Frontend
- Vue 3
- Composition API
- Pinia
- Vue Router
- Axios
- Tailwind CSS

The frontend is not currently included in this repository.

## Main Features

### 1. Multi-Tenant Organization Management
- Organization creation and management.
- Organization-level data isolation.
- Platform administrator access.
- Active and inactive organization management.

### 2. User Management and Permissions
- Admin, Manager, and Staff roles.
- Role-based API permissions.
- Organization-level user management.
- User activation and deactivation.
- Sanctum-protected API routes.

### 3. Customer Management
- Create, view, update, and delete customers.
- Customer status management.
- Organization-specific customer records.
- Paginated customer listing.

### 4. Product Management
- Create, view, update, and delete products.
- Organization-specific SKU uniqueness.
- Product pricing and status management.
- Stock management through inventory operations.

### 5. Order Management
- Create and manage orders.
- Order item snapshots.
- Backend-side subtotal, discount, tax, and total calculations.
- Order assignment to employees.
- Priority management.
- Controlled order status transitions.
- Optimistic concurrency using order versions.
- Soft deletion for eligible orders.

### 6. Inventory Management
- Manual stock additions and subtractions.
- Automatic stock deduction on order confirmation.
- Stock restoration when an eligible confirmed order is cancelled.
- Inventory transaction history.
- Database transactions and row-level locking.

### 7. Dashboard and Reports
- Organization dashboard statistics.
- Sales reports.
- Order reports.
- Product performance reports.
- Inventory reports.
- Date filtering and pagination where supported.

### 8. Activity Tracking
- Order activity logging.
- User and organization association.
- Polymorphic activity records.
- Order activity retrieval API.

## Architecture

The backend follows Laravel's application structure, using controllers, Eloquent models, middleware, database transactions, and permission checks.

Multi-tenancy uses a shared database with organization-level ownership.

Tenant-owned Customer, Product, and Order queries use an organization global scope. Inventory transactions are explicitly filtered by organization.

The application uses:
- Laravel Sanctum for API authentication.
- Spatie Laravel Permission for roles and permissions.
- Database transactions for critical operations.
- `lockForUpdate()` for inventory concurrency protection.
- Order version checks to detect conflicting updates.

## Repository Structure

```text
oms/
├── backend/
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── routes/
│   ├── tests/
│   ├── composer.json
│   └── README.md
│
├── docs/
│   ├── api-documentation.md
│   ├── architecture.md
│   ├── database-design.md
│   ├── order-workflow.md
│   └── technical-notes.md
│
├── .gitignore
└── README.md
```

## Getting Started

### Prerequisites

- PHP 8.5 or a compatible version satisfying the project's Composer requirements.
- Composer.
- MySQL 8.
- Required PHP extensions for Laravel and the installed Composer dependencies.

### Backend Installation

1. Clone the repository:

```bash
git clone https://github.com/vineethub/oms.git
cd oms
```

2. Open the backend directory:

```bash
cd backend
```

3. Install dependencies:

```bash
composer install
```

4. Create the environment file:

```bash
cp .env.example .env
```

5. Generate the application key:

```bash
php artisan key:generate
```

6. Configure your MySQL database in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=oms_db
DB_USERNAME=your_database_username
DB_PASSWORD=your_database_password
```

7. Run migrations and seeders:

```bash
php artisan migrate --seed
```

8. Start the Laravel development server:

```bash
php artisan serve
```

The backend will normally be available at:

`http://127.0.0.1:8000`

## Running Tests

Run the backend test suite:

```bash
php artisan test
```

Latest verified result:

- 89 tests passed.
- 318 assertions passed.

## API Documentation

Detailed API documentation is available in:

[`docs/api-documentation.md`](docs/api-documentation.md)

Additional technical documentation:

| Document | Description |
|---|---|
| [Architecture](docs/architecture.md) | Application architecture and design decisions |
| [Database Design](docs/database-design.md) | Database tables, relationships, indexes, and tenant isolation |
| [Order Workflow](docs/order-workflow.md) | Order lifecycle and inventory business rules |
| [Technical Notes](docs/technical-notes.md) | Technology choices, implementation notes, and future improvements |

## Security Notes

- Do not commit `.env` files or application secrets.
- Use organization-level authorization for tenant-owned data.
- Protect authenticated endpoints with Sanctum.
- Apply permission checks to restricted operations.
- Validate all incoming API data.
- Use database transactions for critical order and inventory operations.

## Future Improvements

Potential enhancements include:
- Vue 3 frontend.
- Automated notifications.
- Background queue processing.
- Real-time order updates.
- CSV and PDF exports.
- Advanced reporting.
- Monitoring and CI/CD automation.

## AI Tool Usage

ChatGPT was used to assist with planning, technical discussions, documentation, debugging, and code review.

The developer is responsible for reviewing, understanding, testing, and explaining the final implementation.

## Author

Developed as an Order Management System project demonstrating Laravel backend development, REST API design, multi-tenancy, authorization, database reliability, and automated testing.