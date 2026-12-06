# Order Management System — Database Design

## 1. Database Overview

| Property | Value |
|---|---|
| Database | MySQL |
| ORM | Laravel Eloquent |
| Storage engine | InnoDB |
| Character set | utf8mb4 |
| Authentication | Laravel Sanctum |
| Permissions | Spatie Laravel Permission |

The database uses a relational structure with foreign keys, indexes, transactions, and organization-level data isolation.

The implemented modules are:

1. Organization management
2. User management and permissions
3. Customer management
4. Product management
5. Order management
6. Inventory management
7. Activity and audit logging
8. Authentication and background job infrastructure

**Multi-tenancy approach:** The application uses a shared database and shared tables. Organization-owned records contain an `organization_id` column to separate tenant data.

---

## 2. Database Tables

### 2.1 Organizations

#### `organizations`

Stores the organizations using the system.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| name | VARCHAR(255) | No | Organization name |
| slug | VARCHAR(255) | No | Unique organization identifier |
| email | VARCHAR(255) | Yes | Organization email |
| phone | VARCHAR(20) | Yes | Contact number |
| status | VARCHAR(255) | No | Organization status, default `active` |
| created_at | TIMESTAMP | Yes | Creation time |
| updated_at | TIMESTAMP | Yes | Last update |

**Constraints and indexes:**
- Primary key: `id`
- Unique: `slug`

A default organization is inserted when this table is created.

Organization status is used to control whether an organization can access the system.

### 2.2 Users

#### `users`

Stores employees, administrators, and platform administrators.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| organization_id | BIGINT UNSIGNED | Yes | Organization reference |
| name | VARCHAR(255) | No | User name |
| email | VARCHAR(255) | No | Unique email address |
| email_verified_at | TIMESTAMP | Yes | Email verification time |
| password | VARCHAR(255) | No | Hashed password |
| is_active | BOOLEAN | No | Account status, default `true` |
| is_platform_admin | BOOLEAN | No | Platform administrator flag, default `false` |
| remember_token | VARCHAR(100) | Yes | Remember-me token |
| created_at | TIMESTAMP | Yes | Creation time |
| updated_at | TIMESTAMP | Yes | Last update |

**Foreign key:**
- `organization_id` → `organizations.id`, nullable, `ON DELETE SET NULL`

**Constraints and indexes:**
- Primary key: `id`
- Unique: `email`

`organization_id` is nullable because platform administrators are not associated with a tenant organization.

Organization users are assigned one of the application roles:

- Admin
- Manager
- Staff

Platform administrators are identified separately using `is_platform_admin`.

### 2.3 Roles and Permissions

The application uses **Spatie Laravel Permission** rather than custom role and permission pivot tables.

#### `roles`

Stores application roles.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| name | VARCHAR(255) | Role name |
| guard_name | VARCHAR(255) | Authentication guard |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

Unique constraint: `(name, guard_name)`.

#### `permissions`

Stores individual permissions.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| name | VARCHAR(255) | Permission name |
| guard_name | VARCHAR(255) | Authentication guard |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

Unique constraint: `(name, guard_name)`.

#### `model_has_roles`

Polymorphic relationship between roles and models, including users.

Important columns:
- `role_id`
- `model_type`
- `model_id`

#### `model_has_permissions`

Polymorphic relationship between permissions and models.

Important columns:
- `permission_id`
- `model_type`
- `model_id`

#### `role_has_permissions`

Connects roles with permissions.

Important columns:
- `permission_id`
- `role_id`

The permission package creates primary keys, foreign keys, and indexes for these relationships.

The implemented role permissions are managed through the application's permission seeder.

### 2.4 Customers

#### `customers`

Stores customer information belonging to an organization.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| organization_id | BIGINT UNSIGNED | No | Organization reference |
| name | VARCHAR(255) | No | Customer name |
| email | VARCHAR(255) | Yes | Customer email |
| phone | VARCHAR(20) | Yes | Contact number |
| address | TEXT | Yes | Customer address |
| status | VARCHAR(20) | No | Status, default `active` |
| created_at | TIMESTAMP | Yes | Creation time |
| updated_at | TIMESTAMP | Yes | Last update |
| deleted_at | TIMESTAMP | Yes | Soft deletion time |

**Foreign key:**
- `organization_id` → `organizations.id`, `ON DELETE RESTRICT`

**Indexes:**
- `email`
- `phone`
- `(status, created_at)`
- `(organization_id, created_at)`

A customer can have multiple orders.

Customer records use soft deletion.

### 2.5 Products

#### `products`

Stores products and their current inventory balances.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| organization_id | BIGINT UNSIGNED | No | Organization reference |
| name | VARCHAR(255) | No | Product name |
| sku | VARCHAR(255) | No | Product SKU |
| description | TEXT | Yes | Product description |
| price | DECIMAL(12,2) | No | Current selling price |
| stock_quantity | INT UNSIGNED | No | Current available stock, default `0` |
| status | VARCHAR(20) | No | Status, default `active` |
| created_at | TIMESTAMP | Yes | Creation time |
| updated_at | TIMESTAMP | Yes | Last update |
| deleted_at | TIMESTAMP | Yes | Soft deletion time |

**Foreign key:**
- `organization_id` → `organizations.id`, `ON DELETE RESTRICT`

**Constraints and indexes:**
- Unique: `(organization_id, sku)`
- Index: `(status, name)`

SKU uniqueness is organization-specific. Two different organizations can use the same SKU.

Product price uses `DECIMAL(12,2)` to avoid floating-point precision issues.

Stock quantity is unsigned, so negative values are not supported by the column type.

Products use soft deletion. Existing order items restrict physical product deletion.

Stock changes are managed through inventory operations rather than normal product create/update operations.

### 2.6 Orders

#### `orders`

Stores the main order information.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| organization_id | BIGINT UNSIGNED | No | Organization reference |
| order_number | VARCHAR(255) | Yes | Organization-specific order number |
| customer_id | BIGINT UNSIGNED | No | Customer reference |
| created_by | BIGINT UNSIGNED | No | User who created the order |
| assigned_to | BIGINT UNSIGNED | Yes | Assigned employee |
| order_date | DATE | No | Order date |
| status | VARCHAR(30) | No | Current order status, default `pending` |
| priority | VARCHAR(20) | No | Order priority, default `normal` |
| subtotal | DECIMAL(12,2) | No | Items subtotal, default `0` |
| discount | DECIMAL(12,2) | No | Order discount, default `0` |
| tax_rate | DECIMAL(5,2) | No | Tax rate, default `10.00` |
| tax | DECIMAL(12,2) | No | Calculated tax, default `0` |
| total | DECIMAL(12,2) | No | Final order amount, default `0` |
| version | INT UNSIGNED | No | Optimistic concurrency version, default `1` |
| stock_deducted_at | TIMESTAMP | Yes | Time stock was deducted |
| created_at | TIMESTAMP | Yes | Creation time |
| updated_at | TIMESTAMP | Yes | Last update |
| deleted_at | TIMESTAMP | Yes | Soft deletion time |

**Foreign keys:**
- `organization_id` → `organizations.id`, `ON DELETE RESTRICT`
- `customer_id` → `customers.id`, `ON DELETE RESTRICT`
- `created_by` → `users.id`, `ON DELETE RESTRICT`
- `assigned_to` → `users.id`, `ON DELETE SET NULL`

**Constraints and indexes:**
- Unique: `(organization_id, order_number)`
- Index: `(status, order_date)`
- Index: `(organization_id, status, order_date)`
- Index: `(assigned_to, status, order_date)`
- Index: `(customer_id, order_date)`
- Index: `created_at`

Order numbers are unique within an organization, rather than globally.

The application generates readable order numbers using the order ID, for example:

`ORD-000001`

The order stores monetary snapshots and tax information. Changes to the current product price do not change historical order item prices.

Orders use soft deletion.

### 2.7 Order Items

#### `order_items`

Stores the products and quantities belonging to an order.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| order_id | BIGINT UNSIGNED | No | Order reference |
| product_id | BIGINT UNSIGNED | No | Product reference |
| product_name | VARCHAR(255) | No | Product name snapshot |
| product_sku | VARCHAR(255) | No | Product SKU snapshot |
| quantity | INT UNSIGNED | No | Ordered quantity |
| unit_price | DECIMAL(12,2) | No | Price at order time |
| line_total | DECIMAL(12,2) | No | Quantity multiplied by unit price |
| created_at | TIMESTAMP | Yes | Creation time |
| updated_at | TIMESTAMP | Yes | Last update |

**Foreign keys:**
- `order_id` → `orders.id`, `ON DELETE CASCADE`
- `product_id` → `products.id`, `ON DELETE RESTRICT`

**Index:**
- `(product_id, order_id)`

Product name, SKU, and unit price are stored as snapshots. Historical order information therefore remains accurate when the original product details change.

There are no separate item-level discount or tax columns in the current implementation. Discount and tax are stored at the order level.

### 2.8 Inventory Transactions

#### `inventory_transactions`

Records stock movements for products.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| organization_id | BIGINT UNSIGNED | No | Organization reference |
| product_id | BIGINT UNSIGNED | No | Product reference |
| user_id | BIGINT UNSIGNED | Yes | User responsible for the movement |
| type | ENUM | No | `addition` or `subtraction` |
| quantity | INT UNSIGNED | No | Quantity changed |
| previous_quantity | INT UNSIGNED | No | Stock before the movement |
| new_quantity | INT UNSIGNED | No | Stock after the movement |
| reason | VARCHAR(255) | Yes | Reason for the movement |
| created_at | TIMESTAMP | Yes | Transaction creation time |
| updated_at | TIMESTAMP | Yes | Last update |

**Foreign keys:**
- `organization_id` → `organizations.id`, `ON DELETE RESTRICT`
- `product_id` → `products.id`, `ON DELETE RESTRICT`
- `user_id` → `users.id`, `ON DELETE SET NULL`

**Index:**
- `(organization_id, product_id, created_at)`

Every inventory transaction records the previous and new stock quantities.

The current implementation does not contain an `order_id` column. Order-related stock movements are recorded through the inventory transaction reason and related order activity.

### 2.9 Activity Logs

#### `activity_logs`

Stores important actions performed in the system.

| Column | Type | Nullable | Description |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | Primary key |
| organization_id | BIGINT UNSIGNED | No | Organization reference |
| user_id | BIGINT UNSIGNED | Yes | User responsible |
| subject_type | VARCHAR(255) | No | Related model class |
| subject_id | BIGINT UNSIGNED | No | Related model ID |
| action | VARCHAR(50) | No | Action performed |
| description | TEXT | Yes | Human-readable description |
| properties | JSON | Yes | Additional activity data |
| created_at | TIMESTAMP | Yes | Creation time |
| updated_at | TIMESTAMP | Yes | Last update |

**Foreign keys:**
- `organization_id` → `organizations.id`, `ON DELETE RESTRICT`
- `user_id` → `users.id`, `ON DELETE SET NULL`

**Indexes:**
- Polymorphic subject index: `(subject_type, subject_id)`
- `(organization_id, created_at)`

The subject relationship is polymorphic, allowing different model types to be associated with an activity log.

Examples include:
- Order created.
- Order assigned.
- Order status changed.
- Order updated.
- Inventory adjusted.

The `properties` JSON column stores additional information about the activity.

### 2.10 Laravel Authentication and Infrastructure Tables

The project also uses Laravel framework tables.

| Table | Purpose |
|---|---|
| `personal_access_tokens` | Sanctum API access tokens |
| `password_reset_tokens` | Password reset token storage |
| `sessions` | Session storage |
| `cache` | Application cache |
| `cache_locks` | Cache locking |
| `jobs` | Queued jobs |
| `job_batches` | Job batch tracking |
| `failed_jobs` | Failed job records |

The Sanctum `personal_access_tokens` table uses a polymorphic `tokenable` relationship.

The project does not currently have a Laravel `notifications` table migration.

---

## 3. Database Relationships

The implemented relationships can be summarized as follows:

```text
organizations
  |
  |----< users
  |
  |----< customers
  |
  |----< products
  |
  |----< orders
  |
  |----< inventory_transactions
  |
  |----< activity_logs


users
  |
  |----< orders (created_by)
  |
  |----< orders (assigned_to)
  |
  |----< inventory_transactions
  |
  |----< activity_logs
  |
  |----< model_has_roles >---- roles
  |                              |
  |                         role_has_permissions
  |                              |
  |                         permissions


customers
  |
  |----< orders
             |
             |----< order_items >---- products


products
  |
  |----< inventory_transactions


activity_logs
  |
  |---- polymorphic subject relationship
```

### Relationship Summary

| Parent | Relationship | Child |
|---|---|---|
| Organization | One-to-many | Users |
| Organization | One-to-many | Customers |
| Organization | One-to-many | Products |
| Organization | One-to-many | Orders |
| Organization | One-to-many | Inventory transactions |
| Organization | One-to-many | Activity logs |
| User | Many-to-many (polymorphic) | Roles |
| Role | Many-to-many | Permissions |
| Customer | One-to-many | Orders |
| User | One-to-many | Created orders |
| User | One-to-many | Assigned orders |
| Order | One-to-many | Order items |
| Product | One-to-many | Order items |
| Product | One-to-many | Inventory transactions |
| User | One-to-many | Inventory transactions |
| User | One-to-many | Activity logs |

Activity logs use a polymorphic subject relationship.

---

## 4. Multi-Tenancy and Data Isolation

The system uses a shared database and shared schema approach.

Each organization owns its customers, products, orders, inventory transactions, and activity logs.

The `organization_id` column identifies the tenant that owns a record.

### Organization-level data isolation

- Customer, Product, and Order models use an organization global scope.
- Inventory transactions are explicitly filtered by organization ID.
- User management queries are filtered by organization ID.
- Activity logs include organization ID.
- Organization middleware checks that the authenticated user belongs to an active organization.
- Platform administrators use separate platform routes and middleware.

The database also uses foreign keys to protect organization relationships.

The application must always enforce organization ownership when reading or modifying tenant data.

---

## 5. Indexing Strategy

The following indexes are explicitly defined in the migrations.

| Table | Index |
|---|---|
| users | UNIQUE(email) |
| organizations | UNIQUE(slug) |
| roles | UNIQUE(name, guard_name) |
| permissions | UNIQUE(name, guard_name) |
| customers | email |
| customers | phone |
| customers | (status, created_at) |
| customers | (organization_id, created_at) |
| products | UNIQUE(organization_id, sku) |
| products | (status, name) |
| orders | UNIQUE(organization_id, order_number) |
| orders | (status, order_date) |
| orders | (organization_id, status, order_date) |
| orders | (assigned_to, status, order_date) |
| orders | (customer_id, order_date) |
| orders | created_at |
| order_items | (product_id, order_id) |
| inventory_transactions | (organization_id, product_id, created_at) |
| activity_logs | (subject_type, subject_id) |
| activity_logs | (organization_id, created_at) |

Laravel and MySQL also create or maintain indexes required by primary keys, unique constraints, and foreign keys.

Additional indexes should be introduced only when actual query patterns justify them.

`EXPLAIN` can be used to investigate query performance and determine whether additional indexes are needed.

---

## 6. Inventory Management Rules

The application follows these inventory rules:

1. Products maintain their current stock quantity.
2. Stock is deducted when an order is confirmed.
3. Stock cannot become negative.
4. Cancelling an order after stock deduction restores the deducted quantity.
5. Cancelling an order without stock deduction does not restore stock.
6. Every stock movement creates an inventory transaction.
7. Stock updates and transaction creation occur within the same database transaction.

### Example

Initial stock: 100

Order quantity: 5

After confirmation:

- Available stock: 95
- Transaction type: `subtraction`
- Quantity: 5
- Previous quantity: 100
- New quantity: 95

After cancellation:

- Available stock: 100
- Transaction type: `addition`
- Quantity: 5
- Previous quantity: 95
- New quantity: 100

### Concurrency Handling

To prevent overselling when multiple users confirm orders containing the same product, the application uses:

- Database transactions.
- `lockForUpdate()` on product records.
- Stock availability validation inside the transaction.
- Consistent product locking order when multiple products are involved.

This prevents concurrent requests from consuming the same available stock.

---

## 7. Order Management and Data Integrity

The database supports the order lifecycle:

- Draft
- Pending
- Confirmed
- Processing
- Ready
- Completed
- Cancelled

Order status changes and other important order actions are recorded in `activity_logs`.

The `version` column supports optimistic concurrency checks when multiple users update the same order.

The `stock_deducted_at` column records whether and when inventory was deducted for an order.

Foreign key deletion behavior is selected to protect historical data:

- Deleting an order cascades to its order items.
- Products referenced by order items cannot be physically deleted.
- Customers referenced by orders cannot be physically deleted.
- Users who created orders cannot be physically deleted while those orders reference them.
- Assigned users can be deleted without deleting orders; their `assigned_to` reference becomes null.
- Organization deletion is restricted while tenant-owned records reference it.

Orders, customers, and products use soft deletion where configured.

---

## 8. Performance Considerations

The schema is designed with common application queries in mind.

Current implementation includes:

1. Database-level pagination.
2. SQL-based filtering and sorting.
3. Eager loading for related records.
4. Composite indexes for common order and inventory queries.
5. Decimal columns for financial values.
6. Transactions for critical operations.
7. Row locking for inventory updates.

For larger datasets, possible future improvements include:

- Cursor-based pagination.
- Archiving older records.
- Query optimization using `EXPLAIN`.
- Background jobs for expensive reporting tasks.
- Read replicas where justified by database load.
- Additional composite indexes based on measured query performance.

Any capacity estimates should be validated through load testing rather than assumed from the schema alone.

---

## 9. Migration Implementation

The implemented application migrations are organized in the following order:

1. Users, password reset tokens, and sessions.
2. Cache and cache lock tables.
3. Jobs, job batches, and failed jobs.
4. Sanctum personal access tokens.
5. Spatie roles and permission tables.
6. User active status.
7. Customers.
8. Products.
9. Orders.
10. Order items.
11. Organizations.
12. Organization reference on users.
13. Organization reference on customers.
14. Organization reference on products.
15. Organization reference on orders.
16. Inventory transactions.
17. Organization-specific order number uniqueness.
18. Activity logs.

The migration files are maintained in `backend/database/migrations`.

Laravel's existing framework migrations are reused rather than creating duplicate infrastructure tables.

---

## 10. Features Not Yet Implemented in the Database

The following tables were part of the initial design proposal but do not currently have migrations:

| Proposed table | Current status |
|---|---|
| `order_notes` | Not implemented |
| `order_status_histories` | Not implemented; order activities are recorded in `activity_logs` |
| `notifications` | Not implemented |
| Order-linked inventory transactions | No `order_id` column currently exists |

These features can be introduced later if the application requires separate notes, dedicated status history, database notifications, or direct order-to-inventory transaction relationships.

---

## 11. Final Design Decisions

| Decision | Reason |
|---|---|
| MySQL relational database | Foreign keys and transaction support |
| InnoDB | Transactional storage engine |
| DECIMAL(12,2) | Accurate monetary values |
| Organization-level data ownership | Multi-tenant data separation |
| Organization-specific SKU uniqueness | Allows different tenants to use the same SKU |
| Organization-specific order number uniqueness | Prevents cross-tenant uniqueness conflicts |
| Product price snapshots | Preserve historical order values |
| Inventory transaction table | Maintain stock movement history |
| Activity logs | Track important system actions |
| Spatie Laravel Permission | Role and permission management |
| Sanctum | API token authentication |
| Soft deletion | Preserve important business records |
| Transactions and row locking | Prevent inconsistent inventory updates |
| Optimistic concurrency version | Detect conflicting order updates |

**Document status:** Updated to reflect the current Laravel migrations. Proposed features that do not yet have database migrations are listed separately as future work.