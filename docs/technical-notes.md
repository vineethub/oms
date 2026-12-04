# Technical Notes

## 1. Project Overview

The Order Management System (OMS) is a full-stack application designed to manage the complete order lifecycle.

The system allows administrators, managers, and operations employees to manage customers, products, orders, inventory, assignments, and order activities.

The main objective is to build a maintainable and scalable application with proper separation of concerns, secure APIs, reliable database operations, and a responsive user interface.

---

## 2. Technology Stack

| Technology | Purpose |
|---|---|
| Laravel | Backend application and REST APIs |
| PHP | Backend programming language |
| MySQL 8 | Relational database |
| Vue 3 | Frontend application |
| Composition API | Vue component logic |
| Tailwind CSS | UI styling |
| Pinia | Frontend state management |
| Vue Router | Frontend navigation |
| Axios | HTTP requests |
| Laravel Sanctum | Authentication |
| PHPUnit | Backend automated testing |
| Postman | API testing |

Redis, queues, and real-time broadcasting may be introduced where they provide a meaningful benefit.

---

## 3. Architecture Decisions

### 3.1 Separate Frontend and Backend

The project uses separate frontend and backend applications within a single Git repository.

```text
oms/
├── backend/
├── frontend/
├── docs/
├── README.md
└── .gitignore
```

**Reason:**

- Clear separation between frontend and backend.
- Independent development and testing.
- Easier maintenance.
- Backend APIs can support other clients in the future.

### 3.2 Laravel Service Classes

Business logic will be placed in dedicated service classes instead of putting complex logic inside controllers.

Example:

- `OrderService`
- `InventoryService`
- `DashboardService`
- `CustomerService`
- `ProductService`

**Reason:**

Controllers should handle HTTP requests and responses. Services should handle business operations.

This makes the application easier to test, maintain, and extend.

### 3.3 Form Requests

Laravel Form Requests will handle request validation.

**Reason:**

- Keeps validation separate from controllers.
- Allows reusable validation rules.
- Provides consistent validation errors.
- Prevents invalid data from reaching business logic.

### 3.4 API Resources

Laravel API Resources will standardize API response structures.

**Reason:**

- Consistent JSON responses.
- Control over exposed fields.
- Easier frontend integration.
- Avoid exposing unnecessary database fields.

### 3.5 Policies and Permissions

Laravel Policies will control access to protected operations.

**Reason:**

Authentication verifies who the user is. Authorization verifies what the user is allowed to do.

This separation helps enforce role-based access securely.

---

## 4. Database Design Decisions

MySQL 8 with InnoDB will be used.

Important decisions:

- Use foreign keys to maintain relationships.
- Use `DECIMAL` for monetary values.
- Use unique indexes for SKU, email, and order number where appropriate.
- Use timestamps to track record creation and updates.
- Use soft deletes where records should be retained.
- Maintain order status history separately.
- Maintain inventory transactions for stock movement tracking.
- Store product name, SKU, and price snapshots in order items.

### Why store product snapshots in order items?

Product prices and names can change over time.

An existing order should continue showing the product details and price that were applicable when the order was created.

Therefore, order items will store historical product information instead of relying only on the current product record.

---

## 5. Database Performance

The assessment expects the application to consider datasets containing:

- 1,000,000+ orders
- 500,000+ customers
- 100,000+ products
- 5,000,000+ order items

The application will use the following practices:

### Indexing

Indexes will be added to frequently searched, filtered, joined, and sorted columns.

Examples include:

- `orders.order_number`
- `orders.customer_id`
- `orders.status`
- `orders.assigned_to`
- `orders.created_at`
- `order_items.order_id`
- `order_items.product_id`
- `products.sku`

Composite indexes may be introduced after reviewing actual query patterns.

### Pagination

Large datasets will not be loaded all at once.

Listing APIs will use pagination with configurable page sizes and sensible limits.

### Eager Loading

Eloquent relationships will be loaded using eager loading where appropriate.

This helps prevent N+1 query problems.

### Query Optimization

- Select only required columns.
- Apply filters at the database level.
- Avoid unnecessary database queries.
- Review slow queries using query analysis tools.
- Use `EXPLAIN` to understand query execution plans.

---

## 6. Order and Inventory Reliability

Order creation and inventory operations are critical business operations.

The application will use database transactions for operations that must succeed or fail together.

### Order Creation

The process will follow this sequence:

1. Validate the request.
2. Start a database transaction.
3. Create the order.
4. Create order items.
5. Calculate order totals on the backend.
6. Record relevant activity.
7. Create audit history.
8. Commit the transaction.

If a critical operation fails, the transaction will roll back.

### Inventory Concurrency

When confirming an order, the application must prevent two users from consuming the same available stock.

The implementation will use:

- Database transactions.
- `lockForUpdate()` when reading stock for an update.
- Stock validation inside the transaction.
- Inventory transaction records.

This ensures that stock is checked and updated safely when multiple users confirm orders simultaneously.

### Cancellation

Stock will be restored when an eligible confirmed order is cancelled.

The application will track whether stock has already been deducted so that cancellation cannot restore the same stock multiple times.

---

## 7. Order Status Management

Order status changes will be controlled by an explicit transition workflow.

The application will reject invalid transitions rather than allowing arbitrary status updates.

Business rules will be implemented in the backend, not only in the frontend.

Order status history will record:

- Previous status.
- New status.
- User who made the change.
- Remarks, where provided.
- Timestamp.

This provides traceability and helps prevent unauthorized or invalid updates.

---

## 8. Security Considerations

The following security practices will be applied:

### Authentication

Laravel Sanctum will protect authenticated API routes.

### Authorization

Laravel Policies and role/permission checks will restrict sensitive operations.

### Input Validation

All important inputs will be validated on the backend.

### Mass Assignment Protection

Models will define appropriate `$fillable` or `$guarded` properties.

### SQL Injection

Eloquent and parameterized database queries will be used instead of unsafe SQL string concatenation.

### XSS Protection

Frontend output will use Vue's normal escaped interpolation. Untrusted HTML will not be rendered using `v-html` without sanitization.

### CSRF

CSRF protection will be enabled for the Sanctum first-party SPA authentication flow.

### Sensitive Information

- Passwords will never be returned in API responses.
- Tokens and secrets will not be committed to Git.
- Environment variables will store sensitive configuration.
- Production error responses will not expose stack traces or database details.

### Rate Limiting

Rate limits will be applied to sensitive endpoints where appropriate, especially authentication endpoints.

---

## 9. Frontend Architecture Decisions

The frontend will use Vue 3 Composition API.

Main responsibilities:

- Vue Router: navigation and route protection.
- Pinia: shared application state.
- Axios: communication with Laravel APIs.
- Reusable components: consistent UI.
- Tailwind CSS: responsive styling.

Major screens will support:

- Loading states.
- Empty states.
- Error states.
- Form validation feedback.

API calls and business-related UI state will be kept separate from reusable presentation components where practical.

---

## 10. Queues, Events, and Notifications

Laravel Events, Listeners, Jobs, and Queues will be used where asynchronous processing is appropriate.

Potential use cases:

- Sending order-related emails.
- Sending assignment notifications.
- Processing notification tasks.
- Other operations that do not need to block the main request.

The order and inventory transaction itself must remain reliable and should not depend on a background job completing later.

Real-time notifications through Laravel Broadcasting or WebSockets can be considered as an enhancement.

---

## 11. Testing Strategy

Automated tests will cover important application workflows.

### Backend Tests

- Authentication.
- Customer creation.
- Product creation.
- Order creation.
- Order update.
- Order validation.
- Valid status transitions.
- Invalid status transitions.
- Inventory deduction.
- Inventory restoration.
- Authorization.
- Concurrent inventory updates where practical.

### Frontend Tests

Important components and workflows will be tested using Vue Test Utils and Vitest.

### API Testing

Postman will be used to verify API requests, responses, validation errors, and authentication.

---

## 12. Challenges and Solutions

This section will be updated during implementation with actual challenges and their solutions.

| Challenge | Planned approach |
|---|---|
| Concurrent stock updates | Transactions and row-level locking |
| Invalid order status changes | Centralized transition validation |
| Large order datasets | Indexing and pagination |
| N+1 queries | Eager loading |
| Unauthorized actions | Sanctum and Laravel Policies |
| Inconsistent API responses | Laravel API Resources and standardized exception handling |
| Duplicate inventory restoration | Track inventory deduction state |

Only record challenges that were actually encountered and the solutions that were actually implemented.

---

## 13. Trade-offs and Future Improvements

The initial implementation will prioritize a reliable working MVP.

Potential future improvements include:

- Redis caching.
- Queue workers for background processing.
- Real-time order updates.
- Advanced reporting.
- CSV/PDF exports.
- Bulk order operations.
- Multi-tenancy.
- Advanced monitoring and logging.
- CI/CD automation.

These features will be introduced based on actual requirements rather than adding unnecessary complexity to the initial version.

---

## 14. AI Tool Usage

AI tools are permitted by the assessment, but responsibility for the submitted implementation remains with the developer.

### Tools Used

- ChatGPT: planning, architecture discussions, documentation assistance, debugging, and technical explanations.

Add other tools here only if they are actually used.

### Where AI Was Used

- Understanding the assessment requirements.
- Planning the project architecture.
- Discussing database design.
- Preparing API documentation.
- Understanding Laravel implementation approaches.
- Debugging and reviewing code when needed.
- Preparing test scenarios.

### Developer Responsibilities

- Review all AI-generated suggestions.
- Understand the implementation.
- Test the generated code.
- Modify solutions according to project requirements.
- Be able to explain technical decisions during the interview.

### AI-Generated Code

Update this section after implementation to identify:

- Which code was generated with AI assistance.
- Which parts were manually implemented.
- Which AI-generated suggestions required modification.
- How the final implementation was tested.

---

## 15. Final Notes

The primary objective is to deliver a working, maintainable, and well-tested Order Management System.

Quality, correctness, security, and the ability to explain technical decisions are more important than implementing every optional feature.

This document will be updated as implementation progresses so that it reflects the actual application rather than only the initial design.