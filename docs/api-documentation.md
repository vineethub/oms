# API Documentation

## 1. Overview

This document describes the implemented REST API for the Order Management System (OMS).

**Backend:** Laravel 13
**Authentication:** Laravel Sanctum
**Authorization:** Spatie Laravel Permission
**Database:** MySQL
**API prefix:** `/api`

All organization APIs require authentication and an active organization. Platform APIs are restricted to Platform Super Admin users.

## 2. Authentication and access control

Protected endpoints use Laravel Sanctum authentication.

### Authentication requirements

- Send a valid Sanctum-authenticated request.
- Organization endpoints require an active user belonging to an active organization.
- Platform endpoints require an active Platform Super Admin.
- Users can access only data belonging to their organization.

The API exposes:

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/login` | Authenticate user and issue Sanctum token (rate-limited) |
| POST | `/api/logout` | Revoke current access token |
| GET | `/api/user` | Retrieve the authenticated user with roles |

See [`oms-postman-collection.json`](oms-postman-collection.json) for an importable Postman v2.1 collection covering all endpoints below.

### Notifications

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/organization/notifications` | List notifications (`?filter=all\|unread\|read`) and `unread_count` |
| PATCH | `/api/organization/notifications/{id}/read` | Mark a single notification as read |
| PATCH | `/api/organization/notifications/read-all` | Mark all unread notifications as read |

### User roles

The system supports three organization roles:

- **Admin:** Full organization management permissions.
- **Manager:** Operational management with restrictions on Admin accounts.
- **Staff:** Limited access to customers, products, orders, and assigned order processing.

Platform Super Admin access is controlled separately through the `is_platform_admin` user attribute.

## 3. Organization APIs

All endpoints in this section use the `/api/organization` prefix.

### 3.1 Organization profile

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/organization/profile` | Organization access |

Returns the current user's organization information.

### 3.2 Dashboard

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/organization/dashboard` | `view-dashboard` |

Returns organization dashboard statistics.

Response data includes:

- Total orders and counts by status.
- Total customers.
- Total products.
- Low-stock products (stock quantity ≤ 5).
- Revenue from completed orders only.

### 3.3 Customers

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/organization/customers` | `view-customers` |
| POST | `/api/organization/customers` | `create-customers` |
| GET | `/api/organization/customers/{customer}` | `view-customers` |
| PUT | `/api/organization/customers/{customer}` | `update-customers` |
| DELETE | `/api/organization/customers/{customer}` | `delete-customers` |

**Create customer request:**

```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "phone": "9876543210",
  "address": "New Delhi",
  "status": "active"
}
```

Validation:

- `name`: Required, string, maximum 255 characters.
- `email`: Optional, valid email, maximum 255 characters.
- `phone`: Optional, string, maximum 20 characters.
- `address`: Optional, string.
- `status`: Optional, `active` or `inactive`.

Update requests support the same fields. The name must be supplied if included.

Customer listing is paginated with 10 records per page.

### 3.4 Products

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/organization/products` | `view-products` |
| POST | `/api/organization/products` | `create-products` |
| GET | `/api/organization/products/{product}` | `view-products` |
| PUT | `/api/organization/products/{product}` | `update-products` |
| DELETE | `/api/organization/products/{product}` | `delete-products` |

**Create product request:**

```json
{
  "name": "Premium Wheat Flour",
  "sku": "WHEAT-001",
  "description": "Premium quality wheat flour",
  "price": 450,
  "status": "active"
}
```

Validation:

- `name`: Required, string, maximum 255 characters.
- `sku`: Required, string, maximum 255 characters, unique within the organization.
- `description`: Optional, string.
- `price`: Required, numeric, minimum 0.
- `status`: Optional, `active` or `inactive`.

Update requests support the same fields. Stock quantity is managed through inventory endpoints rather than product creation or update.

Product listing is paginated with 10 records per page.

### 3.5 Inventory management

| Method | Endpoint | Permission |
|---|---|---|
| POST | `/api/organization/products/{product}/adjust-stock` | `adjust-stock` |
| GET | `/api/organization/products/{product}/inventory-transactions` | `view-products` |

**Adjust stock request:**

```json
{
  "type": "addition",
  "quantity": 50,
  "reason": "New stock received"
}
```

Validation:

- `type`: Required, `addition` or `subtraction`.
- `quantity`: Required integer, minimum 1.
- `reason`: Optional string, maximum 255 characters.

The API records inventory movements with:

- Product ID.
- User ID.
- Movement type.
- Quantity.
- Previous quantity.
- New quantity.
- Reason.

Stock adjustments use database transactions and product row locking.

Subtracting more stock than is available returns HTTP 409.

Inventory transaction history is paginated with 10 records per page.

### 3.6 Orders

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/organization/orders` | `view-orders` |
| POST | `/api/organization/orders` | `create-orders` |
| GET | `/api/organization/orders/{order}` | `view-orders` |
| PUT | `/api/organization/orders/{order}` | `update-orders` |
| DELETE | `/api/organization/orders/{order}` | `delete-orders` |
| PATCH | `/api/organization/orders/{order}/status` | `update-order-status` |
| PATCH | `/api/organization/orders/{order}/assign` | `assign-orders` |
| GET | `/api/organization/orders/{order}/activities` | `view-orders` |

**Create order request:**

```json
{
  "customer_id": 1,
  "order_date": "2026-12-06",
  "priority": "normal",
  "discount": 50,
  "items": [
    {
      "product_id": 1,
      "quantity": 2
    },
    {
      "product_id": 2,
      "quantity": 1
    }
  ]
}
```

Validation:

- `customer_id`: Required, existing customer belonging to the organization.
- `order_date`: Required, valid date.
- `priority`: Optional, `low`, `normal`, `high`, or `urgent`.
- `discount`: Optional numeric value, minimum 0.
- `items`: Required array containing at least one item.
- `items.*.product_id`: Required existing product ID, distinct within the request.
- `items.*.quantity`: Required integer, minimum 1.

Order totals are calculated by the backend. The current tax rate is 10%.

Product name, SKU, and unit price are stored as order-item snapshots.

**Order listing filters:**

| Parameter | Description |
|---|---|
| `search` | Search order number or customer name |
| `status` | Filter by order status |
| `priority` | Filter by priority |
| `order_date` | Filter by order date |
| `per_page` | Records per page; default 10, maximum 100 |

**Update order:**

Supports updating customer, order date, priority, discount, and items, subject to order status restrictions.

The `version` field is required for updates to prevent concurrent changes from overwriting one another.

**Update status request:**

```json
{
  "status": "confirmed",
  "version": 1
}
```

Supported statuses:

- `draft`
- `pending`
- `confirmed`
- `processing`
- `ready`
- `completed`
- `cancelled`

Supported status transitions:

| Current status | Allowed next status |
|---|---|
| Draft | Pending, Cancelled |
| Pending | Confirmed, Cancelled |
| Confirmed | Processing, Cancelled |
| Processing | Ready |
| Ready | Completed |
| Completed | None |
| Cancelled | None |

Additional rules:

- Stock is deducted when an order is confirmed.
- Stock is restored when a stock-deducted order is cancelled.
- Orders cannot be cancelled after processing starts.
- Staff can move their assigned orders from Confirmed to Processing and from Processing to Ready.
- Admin and Manager users can manage order status transitions.
- Version conflicts return HTTP 409.

**Assign order request:**

```json
{
  "assigned_to": 3,
  "version": 1
}
```

Only Admin and Manager users can assign orders. The assigned employee must be active and belong to the same organization.

Orders can only be deleted while in Draft or Cancelled status. Deletion uses soft deletes.

### 3.7 User management

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/organization/users` | `view-users` |
| POST | `/api/organization/users` | `create-users` |
| PUT | `/api/organization/users/{user}` | `update-users` |
| PATCH | `/api/organization/users/{user}/status` | `update-users` |

**Create user request:**

```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "password123",
  "role": "Staff"
}
```

Validation:

- `name`: Required, string, maximum 255 characters.
- `email`: Required, valid email, unique across users.
- `password`: Required, minimum 8 characters.
- `role`: Required, `Admin`, `Manager`, or `Staff`.

**Update user request:**

```json
{
  "name": "John Smith",
  "email": "john.smith@example.com",
  "role": "Manager"
}
```

At least one field must be provided.

**Update user status request:**

```json
{
  "is_active": false
}
```

Access restrictions:

- Only Admin users can create Admin accounts.
- Managers cannot modify Admin accounts or assign the Admin role.
- Managers can manage Staff account status only.
- Users cannot change their own role or deactivate themselves.
- Deactivating a user revokes their existing Sanctum tokens.
- Users cannot access or manage users from another organization.

User listing is paginated with 20 records per page.

## 4. Platform APIs

Platform APIs use the `/api/platform` prefix and require Platform Super Admin access.

### Organization management

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/platform/organizations` | List organizations |
| POST | `/api/platform/organizations` | Create organization |
| GET | `/api/platform/organizations/{organization}` | View organization |
| PUT | `/api/platform/organizations/{organization}` | Update organization |
| PATCH | `/api/platform/organizations/{organization}/status` | Activate or deactivate organization |

**Create organization request:**

```json
{
  "name": "ABC Company",
  "slug": "abc-company",
  "email": "contact@abc.com",
  "phone": "9876543210"
}
```

Validation:

- `name`: Required, string, maximum 255 characters.
- `slug`: Required, unique, alpha-numeric characters, dashes or underscores.
- `email`: Optional, valid email, maximum 255 characters.
- `phone`: Optional, string, maximum 20 characters.

New organizations are created with `active` status.

**Update organization status request:**

```json
{
  "status": "inactive"
}
```

Allowed values: `active`, `inactive`.

**Organization listing filters:**

| Parameter | Description |
|---|---|
| `search` | Search by name, email, or slug |
| `status` | Filter by organization status |
| `per_page` | Records per page; default 10 |

Organization list and detail responses include counts of users, customers, products, and orders.

## 5. Reports

All report endpoints require the `view-reports` permission.

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/organization/reports/sales` | Sales report |
| GET | `/api/organization/reports/orders` | Order report |
| GET | `/api/organization/reports/product-performance` | Product performance report |
| GET | `/api/organization/reports/inventory` | Inventory report |

### Common date filters

Reports support:

| Parameter | Description |
|---|---|
| `from_date` | Start date |
| `to_date` | End date; must be on or after `from_date` |

### Sales report

Includes completed orders only.

Returns:

- Total completed orders.
- Total subtotal.
- Total discount.
- Total tax.
- Total revenue.
- Average order value.
- Daily sales grouped by date.

### Order report

Returns:

- Total orders.
- Orders grouped by status.
- Orders grouped by priority.

### Product performance report

Includes completed orders only.

Returns product-level:

- Total quantity sold.
- Total revenue.
- Total distinct orders.

Supports `per_page` (default 10, maximum 100).

### Inventory report

Returns:

- Total products.
- Low-stock product count.
- Paginated product stock information.
- Inventory transaction totals.
- Additions and subtractions grouped by movement type.

Additional filters:

| Parameter | Description |
|---|---|
| `low_stock` | Filter products with stock quantity ≤ 5 |
| `per_page` | Records per page; default 10, maximum 100 |

## 6. Response format

Most endpoints return a JSON response with the following structure:

```json
{
  "success": true,
  "message": "Operation completed successfully.",
  "data": {}
}
```

Some endpoints, such as the authenticated user endpoint, return their own response structure.

Paginated endpoints return Laravel pagination metadata inside `data`.

## 7. HTTP status codes

| Status | Meaning |
|---|---|
| 200 | Request successful |
| 201 | Resource created successfully |
| 401 | Unauthenticated |
| 403 | Authenticated but not authorized |
| 404 | Resource not found or outside the accessible organization |
| 409 | Conflict, such as insufficient stock or version mismatch |
| 422 | Validation error or business-rule validation failure |
| 500 | Internal server error |

## 8. Multi-tenancy and data isolation

The application uses a shared database with organization-based data isolation.

- Tenant-owned customers, products, and orders are scoped by `organization_id`.
- Inventory transaction queries explicitly filter by organization.
- Organization middleware verifies user and organization status.
- Platform administration uses separate middleware.
- Cross-organization resource access is prevented.

## 9. Permissions

The system uses Spatie Laravel Permission for organization-level access control.

The implemented permission names include:

- `view-dashboard`
- `view-customers`
- `create-customers`
- `update-customers`
- `delete-customers`
- `view-products`
- `create-products`
- `update-products`
- `delete-products`
- `adjust-stock`
- `view-orders`
- `create-orders`
- `update-orders`
- `delete-orders`
- `assign-orders`
- `update-order-status`
- `view-users`
- `create-users`
- `update-users`
- `delete-users`
- `view-reports`

Platform Super Admin access is handled separately and is not an organization role.

## 10. Testing

The API is covered by Laravel feature tests for authentication, organization isolation, customers, products, orders, inventory, reports, user management, and platform organization management.

Latest verified test result:

**89 tests passed — 318 assertions.**
