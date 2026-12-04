# Order Management System — Database Design

## 1. Database Overview

**Database:** MySQL 8  
**ORM:** Laravel Eloquent  
**Character Set:** utf8mb4  
**Storage Engine:** InnoDB

The database will use a relational structure with foreign keys, indexes, and transactions to maintain data integrity.

The main modules are:

1. User management and permissions
2. Customer management
3. Product management
4. Order management
5. Inventory management
6. Order history and notes
7. Activity and audit logging
8. Notifications

---

## 2. Database Tables

### 2.1 Users and Permissions

#### `users`

Stores employees and administrators who access the system.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| name | VARCHAR(255) | User name |
| email | VARCHAR(255) | Unique email |
| password | VARCHAR(255) | Hashed password |
| is_active | BOOLEAN | Account active status |
| email_verified_at | TIMESTAMP NULL | Email verification |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

#### `roles`

Stores application roles.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| name | VARCHAR(100) | Role name |
| slug | VARCHAR(100) | Unique role identifier |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

Example roles:
- Admin
- Manager
- Staff

#### `permissions`

Stores individual permissions.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| name | VARCHAR(100) | Permission name |
| slug | VARCHAR(150) | Unique permission identifier |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

Example permissions:
- orders.view
- orders.create
- orders.update
- orders.delete
- orders.assign
- products.manage
- customers.manage
- users.manage

#### `role_user`

Pivot table connecting users and roles.

| Column | Type |
|---|---|
| user_id | BIGINT UNSIGNED |
| role_id | BIGINT UNSIGNED |

Unique constraint: `(user_id, role_id)`.

#### `permission_role`

Pivot table connecting roles and permissions.

| Column | Type |
|---|---|
| permission_id | BIGINT UNSIGNED |
| role_id | BIGINT UNSIGNED |

Unique constraint: `(permission_id, role_id)`.

Sanctum's `personal_access_tokens` table will be installed through Laravel's authentication setup if token authentication is required. For the SPA cookie-based authentication flow, we will configure Sanctum accordingly.

---

### 2.2 Customers

#### `customers`

Stores customer information.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| name | VARCHAR(255) | Customer name |
| email | VARCHAR(255) NULL | Customer email |
| phone | VARCHAR(30) NULL | Contact number |
| address | TEXT NULL | Customer address |
| status | VARCHAR(30) | active / inactive |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |
| deleted_at | TIMESTAMP NULL | Soft deletion |

A customer can have multiple orders.

---

### 2.3 Products

#### `products`

Stores products and their current stock information.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| name | VARCHAR(255) | Product name |
| sku | VARCHAR(100) | Unique product SKU |
| description | TEXT NULL | Product description |
| price | DECIMAL(12,2) | Current product price |
| stock_quantity | INT UNSIGNED | Current available stock |
| status | VARCHAR(30) | active / inactive |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |
| deleted_at | TIMESTAMP NULL | Soft deletion |

**Important decisions:**

- SKU must be unique.
- Product price uses `DECIMAL(12,2)` instead of FLOAT.
- Stock quantity cannot be negative.
- Product records referenced by existing orders should not be physically deleted.
- `stock_quantity` represents the current stock balance. Inventory transactions provide the history of changes.

---

### 2.4 Orders

#### `orders`

Stores the main order information.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| order_number | VARCHAR(50) | Unique order number |
| customer_id | BIGINT UNSIGNED | Customer reference |
| created_by | BIGINT UNSIGNED | User who created the order |
| assigned_to | BIGINT UNSIGNED NULL | Assigned employee |
| status | VARCHAR(30) | Current order status |
| priority | VARCHAR(30) | low / medium / high |
| subtotal | DECIMAL(12,2) | Items subtotal |
| discount | DECIMAL(12,2) | Total discount |
| tax | DECIMAL(12,2) | Total tax |
| total | DECIMAL(12,2) | Final order amount |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

Foreign keys:

- `customer_id` → customers.id
- `created_by` → users.id
- `assigned_to` → users.id

The order number must be unique.

We will generate readable order numbers, for example:

`ORD-20261204-0001`

The order's monetary values will be stored as snapshots so future changes to product prices do not change historical orders.

---

### 2.5 Order Items

#### `order_items`

Stores products belonging to an order.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| order_id | BIGINT UNSIGNED | Order reference |
| product_id | BIGINT UNSIGNED | Product reference |
| product_name | VARCHAR(255) | Product name snapshot |
| product_sku | VARCHAR(100) | SKU snapshot |
| quantity | INT UNSIGNED | Ordered quantity |
| unit_price | DECIMAL(12,2) | Price at order time |
| discount | DECIMAL(12,2) | Item discount |
| tax | DECIMAL(12,2) | Item tax |
| line_total | DECIMAL(12,2) | Final item amount |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

Relationships:

- An order has many order items.
- An order item belongs to an order.
- An order item references a product.

**Important:** Product name, SKU, and unit price are stored as snapshots. If the original product is renamed or repriced later, the historical order remains accurate.

Existing order items will prevent physical deletion of their referenced products.

---

### 2.6 Order Notes

#### `order_notes`

Stores comments and notes related to an order.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| order_id | BIGINT UNSIGNED | Order reference |
| user_id | BIGINT UNSIGNED | User who added the note |
| note | TEXT | Note content |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

An order can have multiple notes.

---

### 2.7 Order Status History

#### `order_status_histories`

Tracks every order status change.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| order_id | BIGINT UNSIGNED | Order reference |
| changed_by | BIGINT UNSIGNED | User who changed status |
| previous_status | VARCHAR(30) NULL | Previous status |
| new_status | VARCHAR(30) | New status |
| remarks | TEXT NULL | Reason or comment |
| created_at | TIMESTAMP | Change time |

This table provides a complete history of order status changes.

---

### 2.8 Inventory Transactions

#### `inventory_transactions`

Records every stock movement.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| product_id | BIGINT UNSIGNED | Product reference |
| user_id | BIGINT UNSIGNED NULL | User responsible |
| order_id | BIGINT UNSIGNED NULL | Related order |
| type | VARCHAR(30) | stock_in / stock_out |
| quantity | INT UNSIGNED | Quantity changed |
| reference | VARCHAR(100) NULL | Reference identifier |
| created_at | TIMESTAMP | Transaction time |

This table maintains an inventory movement history.

Examples:

| Event | Type | Quantity |
|---|---|---:|
| Initial stock added | stock_in | 100 |
| Order confirmed | stock_out | 5 |
| Cancelled order restored | stock_in | 5 |

Every stock adjustment must update the product's current stock and create its corresponding inventory transaction within the same database transaction.

---

### 2.9 Activity Logs

#### `activity_logs`

Tracks important actions performed in the system.

| Column | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED | Primary key |
| user_id | BIGINT UNSIGNED NULL | User responsible |
| action | VARCHAR(100) | Action performed |
| subject_type | VARCHAR(255) NULL | Related model type |
| subject_id | BIGINT UNSIGNED NULL | Related model ID |
| old_values | JSON NULL | Previous values |
| new_values | JSON NULL | Updated values |
| created_at | TIMESTAMP | Activity time |

Examples:
- Order created.
- Order assigned.
- Order status changed.
- Product updated.
- Customer deactivated.

This table will use a polymorphic subject relationship so different model types can be audited.

---

### 2.10 Notifications

We will use Laravel's database notification system.

Laravel will create the `notifications` table through its notification migration.

It will support:
- Read notifications.
- Unread notifications.
- Mark as read.
- Mark all as read.

Real-time notifications can be added later using Laravel broadcasting if needed.

---

## 3. Database Relationships

The main relationships are:

```text
users
  |
  |----< role_user >---- roles
  |                         |
  |                    permission_role
  |                         |
  |                    permissions
  |
  |----< orders (created_by)
  |
  |----< orders (assigned_to)
  |
  |----< order_notes
  |
  |----< order_status_histories
  |
  |----< activity_logs


customers
  |
  |----< orders
             |
             |----< order_items >---- products
             |
             |----< order_notes
             |
             |----< order_status_histories
             |
             |----< inventory_transactions


products
  |
  |----< order_items
  |
  |----< inventory_transactions
```

### Relationship Summary

| Parent | Relationship | Child |
|---|---|---|
| User | Many-to-many | Roles |
| Role | Many-to-many | Permissions |
| Customer | One-to-many | Orders |
| User | One-to-many | Created orders |
| User | One-to-many | Assigned orders |
| Order | One-to-many | Order items |
| Product | One-to-many | Order items |
| Order | One-to-many | Notes |
| Order | One-to-many | Status histories |
| Product | One-to-many | Inventory transactions |
| Order | One-to-many | Inventory transactions |

---

## 4. Indexing Strategy

Indexes will be added to columns frequently used for filtering, searching, sorting, and joining.

| Table | Index |
|---|---|
| users | UNIQUE(email) |
| roles | UNIQUE(slug) |
| permissions | UNIQUE(slug) |
| customers | email, phone, status |
| products | UNIQUE(sku), status |
| orders | UNIQUE(order_number) |
| orders | customer_id |
| orders | created_by |
| orders | assigned_to |
| orders | status |
| orders | priority |
| orders | created_at |
| orders | (status, created_at) |
| orders | (assigned_to, status) |
| order_items | order_id |
| order_items | product_id |
| order_status_histories | (order_id, created_at) |
| order_notes | (order_id, created_at) |
| inventory_transactions | (product_id, created_at) |
| inventory_transactions | order_id |
| activity_logs | (subject_type, subject_id) |

We will evaluate composite indexes against actual query patterns and use `EXPLAIN` when investigating slow queries.

Indexes improve reads but also add storage and write overhead. We will avoid adding unnecessary indexes.

---

## 5. Inventory Management Rules

For this project, we will follow these rules:

1. Products maintain their current stock quantity.
2. Stock is deducted when an order is confirmed.
3. Stock cannot become negative.
4. Cancelling a confirmed order restores its deducted stock.
5. Cancelling an order that has not deducted stock does not restore anything.
6. Every stock movement creates an inventory transaction.
7. Stock updates and inventory transaction records must succeed or fail together.

### Example

Initial stock: 100

Order quantity: 5

After confirmation:

- Available stock: 95
- Inventory transaction: stock_out, quantity 5

After cancellation:

- Available stock: 100
- Inventory transaction: stock_in, quantity 5

### Concurrency Handling

When multiple users confirm orders containing the same product, we must prevent overselling.

We will use:

- Database transactions.
- `lockForUpdate()` on the relevant product records.
- Stock availability validation inside the transaction.
- Consistent product locking order when multiple products are involved.

This ensures that concurrent requests cannot both consume the same available stock.

---

## 6. Data Integrity and Constraints

The database will use:

- Primary keys for all main tables.
- Foreign keys for relationships.
- Unique constraints for email, SKU, and order number where applicable.
- Appropriate nullable columns.
- Decimal data types for monetary values.
- Unsigned integer quantities.
- Database transactions for critical operations.

Orders and audit history should not be casually deleted. We will prefer status changes or soft deletion for records where appropriate.

Foreign key deletion behavior will be selected carefully to preserve historical order and inventory data.

---

## 7. Performance Considerations

The assessment anticipates:

- 1,000,000+ orders.
- 500,000+ customers.
- 100,000+ products.
- 5,000,000+ order items.

To prepare for this scale:

1. Use database-level pagination.
2. Apply filters and sorting in SQL.
3. Use eager loading for related records.
4. Avoid N+1 queries.
5. Select only the columns required by each API.
6. Add indexes based on query patterns.
7. Avoid loading entire order histories into memory.
8. Use background jobs for suitable expensive tasks.

For very large datasets, we can consider cursor-based pagination and archival strategies.

---

## 8. Migration Implementation Order

We will create Laravel migrations in this order:

1. Users
2. Roles
3. Permissions
4. Role-user pivot
5. Permission-role pivot
6. Customers
7. Products
8. Orders
9. Order items
10. Order notes
11. Order status histories
12. Inventory transactions
13. Activity logs
14. Notifications

Laravel's existing users migration and Sanctum installation migrations will be reused or adjusted rather than duplicated.

---

## 9. Final Design Decisions

| Decision | Reason |
|---|---|
| MySQL InnoDB | Transaction and foreign key support |
| DECIMAL(12,2) | Accurate monetary values |
| Product price snapshots | Preserve historical order prices |
| Inventory transaction table | Track stock movement history |
| Order status history | Maintain complete status history |
| Activity logs | Track important system actions |
| Foreign keys | Maintain relational integrity |
| Database indexes | Improve common query performance |
| Transactions and row locking | Prevent inconsistent stock updates |
| Soft deletion where appropriate | Preserve important records |

**Document status:** Initial database design. Final column constraints and indexes will be reflected in Laravel migrations and adjusted if implementation or testing reveals a need.