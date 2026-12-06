# Order Management System (OMS) — Architecture

## 1. Project Overview

The Order Management System (OMS) is a multi-tenant application designed to manage business operations, including:

- Customer management.
- Product and inventory management.
- Order creation and processing.
- Employee management and order assignment.
- Dashboard statistics and business reports.
- Activity tracking.
- Organization management through a Platform Super Admin.

The backend follows a REST API architecture built with Laravel. Each organization operates within the same database while its business data remains isolated from other organizations.

The frontend is planned as a separate Vue 3 application that will communicate with the backend through REST APIs.

## 2. Technology Stack

### Implemented backend

| Layer | Technology |
|---|---|
| Backend framework | Laravel 13 |
| Programming language | PHP 8.5 |
| Database | MySQL |
| Authentication | Laravel Sanctum |
| Role and permission management | Spatie Laravel Permission |
| ORM | Laravel Eloquent |
| API architecture | REST |
| Automated testing | PHPUnit / Laravel Feature Tests |
| Version control | Git |

### Planned frontend

| Layer | Technology |
|---|---|
| Frontend framework | Vue 3 |
| Component API | Composition API |
| State management | Pinia |
| Routing | Vue Router |
| UI styling | Tailwind CSS |
| API communication | Axios |

The frontend technologies describe the intended frontend architecture; the current repository contains the Laravel backend.

## 3. High-Level Architecture

The implemented backend follows this request flow:

```text
                 Client
                   |
                   v
              REST API
                   |
                   v
            Laravel Backend
                   |
          Authentication
          (Sanctum)
                   |
                   v
          Middleware Layer
                   |
          -------------------
          |                 |
          v                 v
    Organization       Platform Admin
      Middleware         Middleware
          |                 |
          v                 v
       Permission       Platform Access
        Checks             Checks
          |                 |
          v                 v
             Controllers
                   |
                   v
             Eloquent ORM
                   |
                   v
               MySQL
                   |
          -------------------
          |        |        |
          v        v        v
       Business  Inventory Activity
        Data     Records    Logs
```

The backend is organized around Laravel controllers, middleware, Eloquent models, database transactions, and application-level business rules.

## 4. Multi-Tenant Architecture

The application uses a shared database architecture with organization-based data isolation.

Each organization has its own customers, products, orders, and users.

### Organization isolation

Tenant-owned records contain an `organization_id` field.

The application uses an Eloquent global organization scope on the Customer, Product, and Order models.

This ensures that authenticated organization users normally retrieve records belonging only to their organization.

Inventory transaction queries explicitly apply organization filtering.

### Organization middleware

The organization middleware verifies:

- The user is authenticated.
- The user account is active.
- The user is not a Platform Super Admin.
- The user belongs to an organization.
- The organization is active.

Requests that fail these checks cannot access organization APIs.

### Platform administration

Platform Super Admin access is handled separately through the `is_platform_admin` attribute and dedicated middleware.

Platform administrators can manage organizations without using normal organization-level access.

## 5. Backend Architecture

The backend uses Laravel's MVC structure with additional middleware and domain-specific business rules.

### Controllers

Controllers handle incoming HTTP requests and return JSON responses.

Implemented API controller areas include:

- Customer management.
- Product management.
- Inventory management.
- Order management.
- User management.
- Dashboard statistics.
- Reports.
- Platform organization management.

Request validation is currently handled through Laravel's request validation functionality in the controllers.

### Middleware

Middleware handles authentication and access control before requests reach the controllers.

Implemented middleware includes:

- `auth:sanctum` for authentication.
- `EnsureOrganization` for organization access.
- `EnsurePlatformAdmin` for platform administration.
- Spatie Permission middleware for permission checks.

### Eloquent models

Models represent database entities and manage their relationships and query behavior.

Main models include:

- Organization
- User
- Customer
- Product
- Order
- OrderItem
- InventoryTransaction
- ActivityLog

Customer, Product, and Order models use organization-based global scopes.

### Business logic

Business rules are implemented in the relevant controllers and supporting model/query logic.

Examples include:

- Order total calculation.
- Order status transition validation.
- Inventory deduction and restoration.
- Stock adjustment.
- User role restrictions.
- Organization data isolation.
- Report calculations.

Database transactions and row-level locking are used for critical inventory and order operations.

### Activity logging

The application uses a polymorphic activity log structure to record important actions.

Activity records can include:

- Organization ID.
- User ID.
- Related model or resource.
- Action.
- Description.
- Additional properties.
- Timestamp.

Order activities can be retrieved through the order activities API.

## 6. Authentication and Authorization

### Authentication

Laravel Sanctum provides API authentication.

Protected API routes require a valid authenticated request.

The current API exposes the authenticated user endpoint:

`GET /api/user`

### Role-based access control

The application uses Spatie Laravel Permission for organization-level roles and permissions.

Organization roles:

| Role | Responsibility |
|---|---|
| Admin | Full organization management access |
| Manager | Operational management with restrictions on Admin accounts |
| Staff | Limited operational access |

Permissions determine which operations each role can perform.

Examples include:

- `view-dashboard`
- `create-customers`
- `adjust-stock`
- `create-orders`
- `assign-orders`
- `update-order-status`
- `view-reports`

Platform Super Admin access is separate from these organization roles.

## 7. Order Processing Architecture

Order processing follows a controlled status-based workflow.

### Order lifecycle

```text
Draft
  |
  v
Pending
  |
  v
Confirmed
  |
  v
Processing
  |
  v
Ready
  |
  v
Completed
```

Orders can also be cancelled from Draft, Pending, or Confirmed.

Completed and Cancelled are terminal statuses.

### Order creation

The order creation process includes:

1. Validate the customer and requested items.
2. Verify that the customer and products belong to the organization.
3. Start a database transaction.
4. Lock relevant product records when required.
5. Capture product name, SKU, and price as order-item snapshots.
6. Calculate subtotal, discount, tax, and total.
7. Create the order and its items.
8. Record the creation activity.
9. Commit the transaction.

The backend calculates order totals rather than trusting totals supplied by the client.

### Inventory integration

Inventory is deducted when an order moves from Pending to Confirmed.

When an eligible stock-deducted order is cancelled, the deducted stock is restored.

Orders cannot be cancelled after processing has started.

### Concurrency control

The application uses:

- Database transactions.
- Product row locking during stock operations.
- An order `version` field for optimistic concurrency control.

The version field helps prevent concurrent updates from silently overwriting each other.

Conflicting updates return HTTP 409.

### Order assignment

Admin and Manager users can assign eligible orders to active employees belonging to the same organization.

Staff users can process their assigned orders through the permitted status transitions.

## 8. Inventory Architecture

Inventory management is handled separately from product creation and updates.

The Product model stores the current stock quantity.

Inventory movements are recorded in the InventoryTransaction model.

Each transaction records:

- Organization.
- Product.
- User.
- Movement type: addition or subtraction.
- Quantity.
- Previous quantity.
- New quantity.
- Reason.

Stock adjustments use database transactions and product row locking.

The system prevents subtraction when sufficient stock is unavailable.

This provides a record of inventory movements and supports inventory reporting.

## 9. Reporting and Dashboard Architecture

The dashboard and reports provide organization-specific business information.

### Dashboard

The dashboard provides:

- Order counts by status.
- Total customers.
- Total products.
- Low-stock product count.
- Revenue from completed orders.

The low-stock threshold is currently five units or fewer.

### Reports

The application implements four report APIs:

1. **Sales Report:** Completed order revenue, discounts, taxes, average order value, and daily sales.
2. **Order Report:** Order counts grouped by status and priority.
3. **Product Performance Report:** Quantity sold, revenue, and distinct order counts.
4. **Inventory Report:** Current stock information and inventory movement summaries.

Report queries are restricted to the authenticated user's organization.

## 10. Frontend Architecture (Planned)

The frontend is intended to be a separate Vue 3 application using the Composition API.

Planned application areas include:

- Dashboard.
- Orders.
- Customers.
- Products.
- Inventory.
- User management.
- Reports.
- Login and authentication.

The intended frontend structure includes:

- **Pages:** Main application screens.
- **Components:** Reusable tables, forms, modals, filters, and status indicators.
- **Stores:** Pinia stores for shared state.
- **Services:** Axios-based API communication.
- **Router:** Vue Router with protected routes.

The frontend will handle loading, empty, success, and error states.

This section describes the planned frontend and not an already delivered frontend implementation.

## 11. Security Considerations

The implemented architecture includes:

- Sanctum authentication.
- Role and permission-based authorization.
- Organization-level data isolation.
- Active user and organization checks.
- Request validation.
- Eloquent mass-assignment protection.
- Parameterized database queries through Eloquent and Laravel query builder.
- Database transactions for critical operations.
- Restricted access to platform administration.

Environment variables are used for application configuration and database credentials.

## 12. Scalability and Performance

The architecture includes several measures to support growth:

- Database indexes on frequently queried columns.
- Pagination for large result sets.
- Eager loading of related models where needed.
- Database-level filtering and aggregation.
- Organization-based query isolation.
- Transactions for critical operations.
- Row locking for inventory consistency.
- Optimistic concurrency control for order updates.

Redis, background queues, and real-time notifications may be introduced when required by future workloads.

Large-scale capacity targets should be validated through load testing before being treated as guaranteed performance figures.

## 13. Testing Strategy

The backend uses Laravel feature tests to verify API behavior and business rules.

Test coverage includes:

- Customer and product management.
- Order creation and updates.
- Order status transitions.
- Inventory adjustments and stock consistency.
- Organization data isolation.
- User management and permissions.
- Platform organization management.
- Sales, order, product performance, and inventory reports.

Latest verified test result:

**89 tests passed — 318 assertions.**

## 14. Architecture Decisions

| Decision | Reason |
|---|---|
| Shared database multi-tenancy | Centralized management with organization-level data isolation |
| Laravel REST APIs | Structured backend and API-based communication |
| MySQL | Relational data and transactional consistency |
| Sanctum | API authentication |
| Spatie Laravel Permission | Role and permission management |
| Eloquent global scopes | Automatic organization filtering for tenant-owned models |
| Database transactions | Maintain data consistency |
| Row locking | Protect concurrent stock operations |
| Optimistic concurrency | Prevent conflicting order updates |
| Activity logs | Maintain an audit trail of important actions |
| PHPUnit feature tests | Verify API behavior and business rules |

---

**Document status:** Updated to reflect the implemented Laravel backend architecture. The Vue frontend remains a planned component of the overall system.