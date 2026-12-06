# Technical Notes

## 1. Project Overview

The Order Management System (OMS) is a Laravel-based backend application designed to manage the order lifecycle and related business operations.

The implemented backend supports:

- Organization and user management.
- Role-based permissions.
- Customer management.
- Product management.
- Order creation and updates.
- Order assignment and status management.
- Inventory adjustments and stock tracking.
- Dashboard statistics.
- Sales, order, product performance, and inventory reports.
- Order activity tracking.

The system uses a shared database with organization-based data isolation.

The repository includes both the **Laravel 13 REST API backend** (with Services, FormRequests, API Resources, Policies, Events, Queued Listeners, and Notifications) and the **Vue 3 + Pinia + Tailwind CSS frontend** (with reusable UI components, a 5-step async order wizard, dashboard visualizations, and Vitest tests).

The primary objective is to deliver a reliable, secure, maintainable, and well-tested full-stack application.

---

## 2. Technology Stack

### Implemented backend

| Technology | Purpose |
|---|---|
| Laravel 13 | Backend application and REST APIs |
| PHP 8.5 | Backend programming language |
| MySQL 8 | Relational database |
| Laravel Sanctum | API authentication |
| Spatie Laravel Permission | Role and permission management |
| Eloquent ORM | Database operations and relationships |
| PHPUnit / Laravel testing | Automated backend tests |
| Postman | API testing |

### Implemented frontend

| Technology | Purpose |
|---|---|
| Vue 3 | Frontend application (Composition API) |
| Tailwind CSS | UI styling and responsive design |
| Pinia | Frontend authentication & state management |
| Vue Router | Role-guarded SPA navigation |
| Axios | HTTP requests with Sanctum token interceptor |
| Vitest & Vue Test Utils | Automated frontend component and view tests |

---

## 3. Architecture Decisions

### 3.1 Backend API architecture

The backend exposes REST API endpoints through Laravel.

The general request flow is:

```text
Client Application
       |
       v
Laravel API Routes
       |
       v
Sanctum Authentication
       |
       v
Organization / Platform Middleware
       |
       v
Permission Checks
       |
       v
Controllers
       |
       v
Eloquent Models and Database
       |
       v
JSON Response
```

Organization APIs and platform administration APIs use separate middleware to enforce their access requirements.

### 3.2 Multi-tenancy

The application uses a shared database with organization-based data isolation.

Tenant-owned records contain an `organization_id` where required.

The implementation includes:

- An organizations table.
- Organization relationships on users, customers, products, and orders.
- Organization-based unique constraints for product SKUs and order numbers.
- `OrganizationScope` for automatic organization filtering on Customer, Product, and Order models.
- `EnsureOrganization` middleware for organization access validation.
- `EnsurePlatformAdmin` middleware for platform administration routes.

Inventory transaction queries explicitly filter by organization.

Platform administrators are identified through the `is_platform_admin` user field.

This approach allows multiple organizations to use the same application while keeping their business records isolated.

### 3.3 Authentication and authorization

Laravel Sanctum protects authenticated API endpoints.

Spatie Laravel Permission manages organization-level roles and permissions.

The implemented organization roles are:

- Admin
- Manager
- Staff

Platform Super Admin access is controlled separately through the `is_platform_admin` field and platform middleware.

Authentication establishes the user's identity. Middleware and permissions determine which operations the user can perform.

### 3.4 Validation and business logic

Request validation and business operations are currently handled primarily in controllers.

The implementation uses Laravel validation rules, database transactions, Eloquent relationships, and supporting middleware.

Dedicated Form Request classes and service classes can be introduced as the application grows, but they are not currently part of the confirmed implementation.

### 3.5 API responses

Controllers return JSON responses containing operation results, data, messages, validation errors, and paginated records where applicable.

Dedicated Laravel API Resources have not been confirmed as part of the current implementation.

---

## 4. Database Design Decisions

The application uses MySQL with InnoDB and relational constraints.

Important decisions include:

- Foreign keys to maintain relationships.
- Decimal columns for monetary values.
- Unique constraints for organization slugs, user emails, organization-specific product SKUs, and organization-specific order numbers.
- Timestamps for record creation and updates.
- Soft deletes for selected business records.
- Inventory transaction records for stock movement tracking.
- Product name, SKU, and unit price snapshots in order items.
- Organization IDs for tenant-owned records.

### Why store product snapshots in order items?

Product names, SKUs, and prices may change over time.

An existing order should continue showing the product information and price that were applicable when the order was created.

Therefore, order items store snapshots of:

- Product name.
- Product SKU.
- Unit price.
- Quantity.
- Line total.

This preserves historical order details even if the original product record changes later.

### Order numbering

Order numbers are generated using the order's database ID.

Example:

`ORD-000001`

The database enforces uniqueness within each organization.

---

## 5. Database Performance

The application uses indexing, pagination, eager loading, and database-level filtering to support efficient queries.

### Indexing

Indexes are defined for frequently used relationships and filtering conditions.

Examples include:

- Organization and order status/date.
- Organization and customer creation date.
- Organization and product SKU.
- Order customer and date.
- Order assignment, status, and date.
- Order item product and order.
- Inventory transaction organization, product, and creation date.
- Activity log organization and creation date.

Indexes should be reviewed as query patterns and data volumes grow.

### Pagination

Listing endpoints use pagination rather than returning entire datasets.

Some endpoints also validate configurable page sizes and enforce maximum limits.

### Eager loading

Eloquent relationships are loaded where appropriate to reduce unnecessary database queries and avoid common N+1 query problems.

For example, order listings load related customer, creator, assignee, and item information.

### Query optimization

The following practices are used or should be applied when optimizing future queries:

- Select only required columns.
- Apply filters at the database level.
- Avoid unnecessary database queries.
- Review slow queries.
- Use `EXPLAIN` to understand query execution plans.
- Add composite indexes based on actual query patterns.

### Scalability considerations

The database design considers growth in orders, customers, products, and order items.

However, million-record performance has not been established through load testing or benchmarking. Further query analysis, indexing, caching, and load testing would be required before making production-scale performance claims.

---

## 6. Order and Inventory Reliability

Order creation and inventory operations are critical business operations.

The implementation uses database transactions to keep related database changes consistent.

### Order creation

The process includes:

1. Validate the incoming request.
2. Validate that the customer belongs to the organization.
3. Validate products and quantities.
4. Begin a database transaction.
5. Lock relevant product rows.
6. Create the order.
7. Create order items with product snapshots.
8. Calculate subtotal, discount, tax, and total on the backend.
9. Generate the order number.
10. Record the order activity.
11. Commit the transaction.

The frontend is not trusted to provide the final order total.

### Inventory concurrency

When confirming an order, the backend must prevent multiple users from consuming the same available stock.

The implementation uses:

- Database transactions.
- `lockForUpdate()` on relevant product rows.
- Stock validation inside the transaction.
- Inventory transaction records.
- Order version checks.

This protects stock updates from conflicting operations.

### Cancellation

Stock is restored when an eligible confirmed order is cancelled.

The `stock_deducted_at` field tracks whether stock was deducted for the order.

This allows the backend to determine whether restoration is required.

Inventory transactions use the `addition` and `subtraction` types and record previous and new stock quantities.

---

## 7. Order Status Management

The application enforces an explicit order status workflow.

Supported statuses:

- Draft
- Pending
- Confirmed
- Processing
- Ready
- Completed
- Cancelled

New orders start with the Pending status.

Cancellation is allowed through Confirmed. Orders in Processing or Ready cannot be cancelled through the normal workflow.

Completed and Cancelled are terminal statuses.

### Role-based restrictions

- Admin and Manager can perform allowed status transitions.
- Staff can only move orders assigned to them from Confirmed to Processing or from Processing to Ready.

### Concurrency protection

Orders have a `version` field.

Update, status-change, and assignment operations validate the expected version.

If the submitted version does not match the current database version, the backend returns HTTP `409 Conflict`.

This prevents stale requests from silently overwriting newer changes.

### Activity tracking

Successful order status changes are recorded in the activity log.

A separate `order_status_histories` table is not currently implemented.

---

## 8. Security Considerations

### Authentication

Laravel Sanctum protects authenticated API routes.

### Authorization

The application uses organization middleware, platform administrator middleware, and Spatie permission checks to restrict access to protected operations.

### Organization data isolation

Organization middleware validates the user's organization access.

Global scopes automatically restrict Customer, Product, and Order queries to the authenticated user's organization.

Inventory transaction queries explicitly apply organization filtering.

### Input validation

Backend validation rules are applied to incoming API requests.

The backend also performs ownership and business-rule checks where required.

### Mass assignment protection

Eloquent models use appropriate mass-assignment configuration.

Sensitive fields such as organization ownership should be assigned by trusted backend logic rather than accepted directly from untrusted requests.

### SQL injection

Eloquent and parameterized database operations should be preferred over unsafe SQL string concatenation.

### Sensitive information

- Passwords are stored using Laravel's password hashing facilities.
- Passwords are not included in normal user API responses.
- Tokens and secrets must not be committed to Git.
- Environment variables are used for sensitive configuration.
- Production error responses should not expose stack traces or database credentials.

### Frontend security

The planned Vue application should use normal escaped Vue interpolation.

Untrusted HTML should not be rendered using `v-html` without appropriate sanitization.

Sanctum's CSRF protections must be configured appropriately if the frontend uses its first-party cookie-based SPA authentication flow.

---

## 9. Frontend Architecture

The frontend is planned as a separate Vue 3 application.

Its responsibilities will include:

- Vue Router for navigation.
- Pinia for shared application state.
- Axios for communication with Laravel APIs.
- Reusable components for consistent UI.
- Tailwind CSS for responsive styling.
- Route protection based on authentication and permissions.

Major screens should support:

- Loading states.
- Empty states.
- Error states.
- Form validation feedback.
- Pagination and filtering.

The frontend has not yet been included in the current repository, so these are architectural plans rather than implemented features.

---

## 10. Queues, Events, and Notifications

Laravel's queue infrastructure migrations are present in the project.

However, dedicated order notification workflows, assignment notifications, and real-time broadcasting have not been confirmed as implemented.

Potential future use cases include:

- Sending order-related emails.
- Sending assignment notifications.
- Processing background notification tasks.
- Generating reports asynchronously.
- Sending real-time order updates.

Critical order and inventory operations must remain transactionally reliable and must not depend on a background notification job completing successfully.

Redis, queue workers, and broadcasting can be introduced when required by actual application needs.

---

## 11. Testing Strategy

The backend uses Laravel's automated testing framework.

Tests cover important business workflows, API behavior, validation, permissions, and organization data isolation.

### Backend test coverage

Relevant scenarios include:

- Customer management.
- Product management.
- Order creation and updates.
- Order validation.
- Valid and invalid status transitions.
- Inventory deduction and restoration.
- Order assignment.
- Role-based authorization.
- Organization data isolation.
- Platform organization management.
- Dashboard statistics.
- Sales and order reports.
- Product performance reports.
- Inventory reports.
- Soft deletion behavior.

### Current test result

The latest full backend test run completed successfully:

**89 tests passed (318 assertions).**

### Future testing improvements

Potential additions include:

- Dedicated frontend tests using Vue Test Utils and Vitest.
- Load testing with larger datasets.
- More explicit concurrency tests against a production-like database.
- API contract testing.

Frontend tests are not applicable to the current repository until the frontend is implemented.

---

## 12. Challenges and Solutions

The following table summarizes important technical challenges and the implemented approaches.

| Challenge | Implemented approach |
|---|---|
| Organization data isolation | Organization IDs, global scopes, and middleware |
| Unauthorized operations | Sanctum, middleware, and Spatie permissions |
| Concurrent stock updates | Database transactions and row-level locking |
| Invalid order status changes | Explicit status transition validation |
| Stale order updates | Optimistic concurrency using the version field |
| Duplicate stock restoration | Track stock deduction using `stock_deducted_at` |
| Historical product information | Store product snapshots in order items |
| Large listing responses | Pagination |
| Related record queries | Eloquent eager loading |
| Order activity tracking | Polymorphic activity logs |

---

## 13. Trade-offs and Future Improvements

The implementation prioritizes a working and testable backend without introducing unnecessary architectural complexity.

Potential future improvements include:

- Dedicated service classes for business logic.
- Form Request classes for validation.
- Laravel API Resources for standardized responses.
- Dedicated Laravel Policies where appropriate.
- Dedicated order status history.
- Order notes.
- Assignment notifications.
- Redis caching.
- Background notification jobs.
- Real-time order updates.
- CSV/PDF report exports.
- Bulk order operations.
- Advanced monitoring and logging.
- CI/CD automation.
- Frontend implementation.
- Load testing and query optimization for larger datasets.

These improvements should be introduced based on actual requirements and measured needs.

---

## 14. AI Tool Usage

AI tools were used as development assistance during planning, technical discussions, documentation preparation, and debugging.

### Tools Used

- ChatGPT: architecture discussions, technical explanations, documentation assistance, debugging guidance, and test planning.

Other tools should be listed here only if they were actually used.

### Areas Where AI Assistance Was Used

- Understanding project requirements.
- Discussing Laravel architecture and database design.
- Reviewing API and technical documentation.
- Understanding implementation approaches.
- Investigating errors and debugging issues.
- Preparing and reviewing test scenarios.

### Developer Responsibilities

The developer remains responsible for the submitted implementation.

Responsibilities include:

- Reviewing AI-generated suggestions.
- Understanding the final code.
- Verifying implementation details.
- Running automated tests.
- Modifying suggestions to fit project requirements.
- Explaining technical decisions during the assessment or interview.

AI assistance does not replace code review, testing, or understanding the final implementation.

---

## 15. Final Notes

The primary objective is to deliver a working, maintainable, secure, and well-tested Order Management System.

The current implementation prioritizes:

- Reliable order processing.
- Accurate inventory management.
- Organization-level data isolation.
- Role-based access control.
- Consistent database operations.
- Automated backend testing.
- Clear technical documentation.

Implemented functionality and future improvements are documented separately to ensure that the project documentation accurately represents the current state of the application.

**Document status:** Updated to reflect the current backend implementation and planned future improvements.