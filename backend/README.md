# OMS Backend

Laravel 13 REST API backend for the Order Management System.

## Requirements

- PHP 8.5 or a compatible version satisfying `composer.json`.
- Composer.
- MySQL 8.
- Required PHP extensions.

## Installation

From the repository root:

```bash
cd backend
composer install
```

Create the environment file:

```bash
cp .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

Configure the database connection in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=oms_db
DB_USERNAME=your_database_username
DB_PASSWORD=your_database_password
```

Create the database in MySQL before running migrations.

Run migrations and seeders:

```bash
php artisan migrate --seed
```

Start the development server:

```bash
php artisan serve
```

Default local URL:

`http://127.0.0.1:8000`

## Main Backend Modules

| Module | Responsibility |
|---|---|
| Authentication | Sanctum-protected API access |
| Organizations | Platform-level organization management |
| Users | Organization-level user management |
| Customers | Customer CRUD operations |
| Products | Product CRUD and stock information |
| Orders | Order lifecycle, assignment, and status management |
| Inventory | Stock adjustments and transaction history |
| Dashboard | Organization dashboard statistics |
| Reports | Sales, order, product performance, and inventory reports |
| Activity Logs | Tracking important application operations |

## Roles

The application supports three organization roles:

- **Admin:** Full organization-level access.
- **Manager:** Operational management with restricted user administration.
- **Staff:** Limited access to customers, products, and assigned order processing.

Platform Super Admin access is controlled separately using the `is_platform_admin` user attribute.

## Multi-Tenancy

The application uses a shared MySQL database.

Tenant-owned records are associated with an organization through `organization_id`.

Organization middleware, global scopes, and explicit organization filters help prevent cross-organization data access.

## API Routes

Organization API routes use the `/api/organization` prefix.

Platform administration routes use the `/api/platform` prefix.

Authenticated API routes use Laravel Sanctum.

For the complete endpoint list, validation rules, permissions, and response details, see:

[`../docs/api-documentation.md`](../docs/api-documentation.md)

## Database

Migration files are located in:

`database/migrations`

Run migrations:

```bash
php artisan migrate
```

Run seeders:

```bash
php artisan db:seed
```

Run both together:

```bash
php artisan migrate --seed
```

## Testing

Run all backend tests:

```bash
php artisan test
```

The current verified test suite contains 89 passing tests and 318 assertions.

## Useful Commands

Clear application caches:

```bash
php artisan optimize:clear
```

List registered API routes:

```bash
php artisan route:list --path=api -v
```

Check migration status:

```bash
php artisan migrate:status
```

## Documentation

Project-level technical documentation is maintained in the repository's `docs/` directory:

- `api-documentation.md`
- `architecture.md`
- `database-design.md`
- `order-workflow.md`
- `technical-notes.md`

## Environment and Security

- Keep `.env` out of version control.
- Never commit database passwords, API keys, or application secrets.
- Use environment-specific configuration.
- Do not use production credentials in local development or automated tests.