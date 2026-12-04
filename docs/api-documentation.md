# API Documentation

## 1. Overview

The Order Management System (OMS) provides RESTful APIs built with Laravel.

The APIs are responsible for:

- User authentication and authorization
- Dashboard statistics
- Customer management
- Product management
- Order management
- Order status management
- Order assignment
- Order notes
- Notifications

### Base URL

```text
http://localhost:8000/api
```

### API Format

- Protocol: HTTP/HTTPS
- Data format: JSON
- Authentication: Laravel Sanctum
- Database: MySQL 8

All protected endpoints require an authenticated user.

---

## 2. Authentication

Authentication will use Laravel Sanctum with a first-party SPA authentication flow.

| Method | Endpoint | Description |
|---|---|---|
| POST | `/login` | Authenticate user |
| POST | `/logout` | Logout user |
| GET | `/user` | Get authenticated user |

### Login

**POST** `/api/login`

Request:

```json
{
    "email": "admin@example.com",
    "password": "password"
}
```

Successful response:

```json
{
    "success": true,
    "message": "Login successful",
    "data": {
        "user": {
            "id": 1,
            "name": "Admin",
            "email": "admin@example.com"
        }
    }
}
```

For the Sanctum SPA flow, the frontend first obtains a CSRF cookie from `/sanctum/csrf-cookie`, then sends the login request with the required cookies and CSRF token.

### Logout

**POST** `/api/logout`

Invalidates the authenticated session.

### Get Authenticated User

**GET** `/api/user`

Returns the currently authenticated user's information.

---

## 3. Dashboard APIs

### Dashboard Summary

**GET** `/api/dashboard/summary`

Returns real statistics from the database.

Example response:

```json
{
    "success": true,
    "message": "Dashboard data retrieved successfully",
    "data": {
        "total_orders": 500,
        "pending_orders": 120,
        "confirmed_orders": 85,
        "processing_orders": 63,
        "completed_orders": 200,
        "cancelled_orders": 32,
        "total_revenue": 250000.00,
        "average_order_value": 1250.00,
        "total_customers": 150,
        "total_products": 80
    }
}
```

### Revenue Trend

**GET** `/api/dashboard/revenue-trend`

Query parameters:

| Parameter | Description |
|---|---|
| `period` | `day`, `week`, or `month` |
| `from` | Start date |
| `to` | End date |

Returns revenue grouped by the requested period.

Dashboard statistics must come from actual database records, not hardcoded values.

---

## 4. Customer APIs

| Method | Endpoint | Description |
|---|---|---|
| GET | `/customers` | List customers |
| POST | `/customers` | Create customer |
| GET | `/customers/{id}` | View customer |
| PUT | `/customers/{id}` | Update customer |
| DELETE | `/customers/{id}` | Delete or deactivate customer |

### Customer Listing

**GET** `/api/customers`

Supported query parameters:

| Parameter | Description |
|---|---|
| `search` | Search by name, email, or phone |
| `status` | Filter by customer status |
| `page` | Page number |
| `per_page` | Records per page |
| `sort_by` | Sort field |
| `sort_direction` | `asc` or `desc` |

Example:

```text
GET /api/customers?search=john&status=active&page=1&per_page=15
```

### Create Customer

**POST** `/api/customers`

Request:

```json
{
    "name": "John Doe",
    "email": "john@example.com",
    "phone": "9876543210",
    "address": "Delhi, India",
    "status": "active"
}
```

### Customer Details

**GET** `/api/customers/{id}`

The response should include:

- Customer information
- Total orders
- Pending orders
- Completed orders
- Cancelled orders
- Total order value
- Recent orders

---

## 5. Product APIs

| Method | Endpoint | Description |
|---|---|---|
| GET | `/products` | List products |
| POST | `/products` | Create product |
| GET | `/products/{id}` | View product |
| PUT | `/products/{id}` | Update product |
| DELETE | `/products/{id}` | Delete or deactivate product |

### Product Listing

**GET** `/api/products`

Supported query parameters:

| Parameter | Description |
|---|---|
| `search` | Search by product name or SKU |
| `status` | Filter by product status |
| `page` | Page number |
| `per_page` | Records per page |
| `sort_by` | Sort field |
| `sort_direction` | `asc` or `desc` |

### Create Product

**POST** `/api/products`

Request:

```json
{
    "name": "Premium Wheat Flour",
    "sku": "ATT-001",
    "description": "Premium quality wheat flour",
    "price": 500.00,
    "stock_quantity": 100,
    "status": "active"
}
```

The backend must validate the product data before saving it.

---

## 6. Order APIs

| Method | Endpoint | Description |
|---|---|---|
| GET | `/orders` | List orders |
| POST | `/orders` | Create order |
| GET | `/orders/{id}` | View order |
| PUT | `/orders/{id}` | Update order |
| DELETE | `/orders/{id}` | Delete or cancel order |
| POST | `/orders/{id}/status` | Change order status |
| POST | `/orders/{id}/assign` | Assign order to employee |
| POST | `/orders/{id}/notes` | Add order note |

### Order Listing

**GET** `/api/orders`

Supported query parameters:

| Parameter | Description |
|---|---|
| `search` | Search by order number or customer |
| `status` | Filter by order status |
| `priority` | Filter by priority |
| `customer_id` | Filter by customer |
| `assigned_to` | Filter by assigned employee |
| `from` | Filter by start date |
| `to` | Filter by end date |
| `page` | Page number |
| `per_page` | Records per page |
| `sort_by` | Sort field |
| `sort_direction` | `asc` or `desc` |

Example:

```text
GET /api/orders?status=pending&priority=high&page=1&per_page=15
```

### Create Order

**POST** `/api/orders`

Request:

```json
{
    "customer_id": 1,
    "priority": "normal",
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

The backend will:

1. Validate the customer and products.
2. Check product availability.
3. Fetch current product prices.
4. Calculate subtotal, discounts, taxes, and total.
5. Create the order and order items.
6. Set the initial status to `pending`.
7. Save the order within a database transaction.

The frontend must not be trusted to calculate or submit the final order total.

### View Order

**GET** `/api/orders/{id}`

Returns:

- Order information
- Customer information
- Order items
- Assigned employee
- Current status
- Status history
- Order notes
- Relevant activity history

### Update Order

**PUT** `/api/orders/{id}`

Allows updating permitted order information and items according to the order's current status.

The backend must enforce the order modification rules.

### Change Order Status

**POST** `/api/orders/{id}/status`

Request:

```json
{
    "status": "confirmed",
    "remarks": "Order confirmed successfully"
}
```

The backend must verify that the requested transition is allowed.

For example, changing an order from `pending` to `confirmed` is allowed, but changing a completed order back to pending is not allowed.

Inventory updates must happen within a database transaction.

### Assign Order

**POST** `/api/orders/{id}/assign`

Request:

```json
{
    "assigned_to": 2
}
```

The backend must verify that the assigned user is an active and eligible employee.

### Add Order Note

**POST** `/api/orders/{id}/notes`

Request:

```json
{
    "note": "Customer requested priority delivery."
}
```

The note should be associated with the authenticated user who created it.

---

## 7. Notification APIs

| Method | Endpoint | Description |
|---|---|---|
| GET | `/notifications` | List notifications |
| PATCH | `/notifications/{id}/read` | Mark notification as read |
| POST | `/notifications/read-all` | Mark all notifications as read |

Notifications may include:

- New order assigned to an employee
- Order confirmed
- Order cancelled
- Order requiring attention

The notification list should support read and unread states.

Real-time notifications using Laravel Broadcasting or WebSockets can be added as an enhancement.

---

## 8. Standard API Response Format

All successful API responses should follow a consistent structure.

### Success Response

```json
{
    "success": true,
    "message": "Order created successfully",
    "data": {}
}
```

### Paginated Response

```json
{
    "success": true,
    "message": "Orders retrieved successfully",
    "data": {
        "items": [],
        "pagination": {
            "current_page": 1,
            "per_page": 15,
            "total": 100,
            "last_page": 7
        }
    }
}
```

The exact pagination structure will be implemented consistently across listing APIs.

---

## 9. Error Handling

All API errors should use a consistent response format.

### Validation Error — 422

```json
{
    "success": false,
    "message": "Validation failed",
    "errors": {
        "customer_id": [
            "The selected customer is invalid."
        ],
        "items": [
            "An order must contain at least one product."
        ]
    }
}
```

### Unauthenticated — 401

```json
{
    "success": false,
    "message": "Unauthenticated",
    "data": null
}
```

### Unauthorized — 403

```json
{
    "success": false,
    "message": "You are not authorized to perform this action.",
    "data": null
}
```

### Not Found — 404

```json
{
    "success": false,
    "message": "Resource not found",
    "data": null
}
```

### Business Rule Conflict — 409

```json
{
    "success": false,
    "message": "Insufficient stock available.",
    "data": null
}
```

### Internal Server Error — 500

```json
{
    "success": false,
    "message": "Something went wrong. Please try again later.",
    "data": null
}
```

Internal errors must be logged securely. Stack traces, database credentials, secrets, and other sensitive information must not be exposed to API consumers.

---

## 10. API Validation Rules

Validation must be performed on the backend using Laravel Form Requests or equivalent validation logic.

Important rules:

- Customer must exist and be eligible for the operation.
- An order must contain at least one product.
- Product must exist and be active.
- Quantity must be greater than zero.
- Product stock must be sufficient when confirming an order.
- Order status must be a valid status.
- Invalid status transitions must be rejected.
- Assigned employee must exist and be eligible.
- Product SKU must be unique.
- Customer email must follow the required format.
- Prices and totals must be calculated by the backend.

Frontend validation is useful for user experience, but it does not replace backend validation.

---

## 11. Authorization

Authentication will be handled using Laravel Sanctum.

Authorization will be enforced through Laravel Policies and role/permission checks.

Examples:

- Only authorized users can create or update products.
- Only authorized users can delete or deactivate customers.
- Only users with the appropriate permission can assign orders.
- Only authorized users can change order statuses.
- Employees should only access actions permitted by their roles.

Every protected endpoint must verify the authenticated user's permissions.

---

## 12. Performance Considerations

The API should be designed to support large datasets.

Important practices:

- Use pagination for listing endpoints.
- Add database indexes for frequently filtered columns.
- Use eager loading to avoid N+1 queries.
- Select only the required database columns.
- Avoid loading all records into memory.
- Use appropriate database transactions for order and inventory operations.
- Use caching for suitable dashboard statistics if needed.
- Move suitable notification and email tasks to queues.

---

## 13. API Documentation Tools

During development, API requests and responses will be documented and tested using Postman.

The final repository will include a Postman collection or equivalent API documentation so that endpoints can be tested independently of the frontend.

