# Order Management System — Order Workflow

## 1. Overview

This document describes the implemented order lifecycle, allowed status transitions, inventory handling, assignment rules, concurrency protection, and activity tracking.

It reflects the current Laravel backend implementation. Features that are not implemented are identified separately as future enhancements.

## 2. Order Statuses

The application supports seven order statuses:

| Status | Description |
|---|---|
| Draft | Order is created but not yet submitted |
| Pending | Order is awaiting confirmation |
| Confirmed | Order is approved and inventory has been deducted |
| Processing | Order preparation has started |
| Ready | Order is ready for delivery or collection |
| Completed | Order has been completed |
| Cancelled | Order has been cancelled |

New orders are created with the `pending` status.

## 3. Standard Order Lifecycle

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

Cancellation is allowed from Draft, Pending, and Confirmed.

Completed and Cancelled are terminal statuses.

## 4. Allowed Status Transitions

The backend enforces the following transitions:

| Current Status | New Status | Allowed |
|---|---|---|
| Draft | Pending | Yes |
| Draft | Cancelled | Yes |
| Pending | Confirmed | Yes |
| Pending | Cancelled | Yes |
| Confirmed | Processing | Yes |
| Confirmed | Cancelled | Yes |
| Processing | Ready | Yes |
| Ready | Completed | Yes |

All other transitions are rejected.

### Role-based status permissions

- Admin and Manager can perform allowed status transitions.
- Staff can only move orders assigned to them from Confirmed to Processing or from Processing to Ready.
- Staff cannot confirm, cancel, or complete orders.
- Completed and Cancelled orders cannot be reopened through the normal workflow.

The backend validates both the requested transition and the user's permissions.

## 5. Order Creation Process

The implemented order creation flow is:

```text
User submits order
       |
       v
Validate request data
       |
       v
Validate customer belongs to organization
       |
       v
Validate products and quantities
       |
       v
Begin database transaction
       |
       v
Lock relevant product rows
       |
       v
Create order
       |
       v
Create order items with product snapshots
       |
       v
Calculate subtotal, discount, tax and total
       |
       v
Set initial status to Pending
       |
       v
Generate order number
       |
       v
Record activity log
       |
       v
Commit transaction
```

### Order number

The order number is generated after the order is created using its database ID.

Example:

`ORD-000001`

Order numbers are unique within an organization.

### Financial calculations

The backend calculates order totals. It does not trust a total supplied by the frontend.

The current calculation is:

```text
Subtotal = Sum of (Quantity × Unit Price)

Taxable Amount = Subtotal - Discount

Tax = Taxable Amount × Tax Rate / 100

Total = Taxable Amount + Tax
```

The default tax rate for new orders is 10%.

The order item stores product name, SKU, unit price, quantity, and line total as snapshots. This preserves the details used when the order was created.

## 6. Inventory Management Workflow

Inventory is deducted when an order moves from Pending to Confirmed.

### Stock deduction

Example:

- Initial product stock: 100
- Order quantity: 5
- Stock after confirmation: 95

The backend:

1. Starts a database transaction.
2. Locks the relevant product rows.
3. Checks that the product is active.
4. Checks available stock.
5. Deducts the ordered quantity.
6. Creates an inventory transaction.
7. Updates the order status.
8. Records the order activity.
9. Commits the transaction.

The inventory transaction uses the `subtraction` type and records the previous and new stock quantities.

If stock is insufficient, confirmation is rejected and the transaction is rolled back.

### Stock restoration

If an order is cancelled after confirmation, the deducted stock is restored.

Example:

- Stock after confirmation: 95
- Quantity restored: 5
- Stock after cancellation: 100

The backend restores stock only when the order has a `stock_deducted_at` timestamp.

The inventory transaction uses the `addition` type and records the previous and new stock quantities.

### Inventory rules

1. Stock cannot become negative.
2. Stock is deducted when an order is confirmed.
3. Stock is restored only if it was previously deducted.
4. Every stock movement creates an inventory transaction.
5. Inventory updates and their transaction records are performed within a database transaction.
6. A failed inventory operation rolls back the related order status change.
7. Cancellation cannot restore stock more than once through the normal workflow.

## 7. Concurrency Protection

The implementation uses database transactions, row-level locking, and optimistic concurrency checks.

### Product stock protection

When multiple users attempt to confirm orders containing the same product:

1. Begin a database transaction.
2. Lock the relevant product rows using `lockForUpdate()`.
3. Read the latest stock quantity.
4. Validate stock availability.
5. Deduct stock if sufficient.
6. Create inventory transaction records.
7. Update the order status.
8. Commit the transaction.

This prevents concurrent confirmations from relying on the same outdated stock quantity.

### Order version protection

Orders have a `version` field.

Update, status-change, and assignment requests must provide the expected version.

The backend checks the supplied version against the current order version while processing the operation.

- If the versions match, the operation can continue.
- If the versions do not match, the backend returns HTTP `409 Conflict`.
- Successful operations increment the order version.

This helps prevent one user from silently overwriting another user's recent changes.

## 8. Cancellation Rules

The implemented cancellation policy is:

| Current Status | Cancellation |
|---|---|
| Draft | Allowed |
| Pending | Allowed |
| Confirmed | Allowed; restore deducted stock |
| Processing | Not allowed |
| Ready | Not allowed |
| Completed | Not allowed |
| Cancelled | Already cancelled |

Orders in Processing or Ready cannot be cancelled through the normal workflow.

A future enhancement could introduce a separate manager-approved cancellation process for these statuses.

## 9. Order Assignment

Orders can be assigned to employees.

Only Admin and Manager users can assign orders.

The backend validates that:

- The employee exists.
- The employee belongs to the same organization.
- The employee account is active.
- The employee is not a platform administrator.
- The order is not Completed or Cancelled.

The backend then:

1. Updates the order's `assigned_to` field.
2. Increments the order version.
3. Records the assignment activity.

Assignment changes are recorded in the activity log.

Automatic assignment notifications are not currently implemented.

## 10. Order Updates and Deletion

### Order updates

The backend allows changes to customer, order date, discount, and items only while an order is in Draft or Pending.

Priority can be updated unless the order is Completed or Cancelled.

When order items are changed, the backend recalculates the order totals.

The update request must include the current order version.

### Order deletion

Orders can be deleted through the normal endpoint only when their status is Draft or Cancelled.

Deletion uses soft deletes, preserving the database record rather than permanently removing it.

Orders in other statuses cannot be deleted through this endpoint.

## 11. Activity Logging

Important order operations are recorded in the `activity_logs` table.

The implemented logging covers operations such as:

- Order creation
- Order updates
- Status changes
- Order assignment
- Order deletion

The activity log contains:

- Organization ID
- User ID, when available
- Related subject type and ID
- Action
- Description
- JSON properties
- Creation and update timestamps

The activity log uses a polymorphic relationship, allowing it to record actions for different types of application records.

Order activity can be retrieved through:

`GET /api/organization/orders/{order}/activities`

### Status history

A separate `order_status_histories` table is not currently implemented.

Status changes are recorded in the activity log rather than a dedicated status history table.

A dedicated status history table and a timeline-specific API can be considered as future enhancements if more detailed lifecycle reporting is required.

## 12. Transaction Boundaries

Critical order and inventory operations use database transactions.

### Order confirmation

```text
Begin transaction
       |
Lock order and relevant product rows
       |
Validate current order version
       |
Validate status transition
       |
Check product availability
       |
Deduct inventory
       |
Create inventory transactions
       |
Update order status and stock_deducted_at
       |
Increment order version
       |
Create activity log
       |
Commit transaction
```

If a critical operation fails, the transaction is rolled back.

### Order cancellation

```text
Begin transaction
       |
Lock order and relevant product rows
       |
Validate current order version
       |
Validate status transition
       |
Check stock_deducted_at
       |
Restore inventory if required
       |
Create inventory transactions
       |
Update order status
       |
Clear stock deduction marker
       |
Increment order version
       |
Create activity log
       |
Commit transaction
```

The implementation uses the stock deduction marker to determine whether stock needs to be restored.

## 13. Backend Implementation

The current implementation uses the following components:

| Component | Responsibility | Status |
|---|---|---|
| OrderController | Handles order creation, listing, updates, assignment, status changes, and deletion | Implemented |
| Order model | Stores order data and relationships | Implemented |
| OrderItem model | Stores order item snapshots | Implemented |
| InventoryController | Handles manual inventory adjustments and transaction history | Implemented |
| InventoryTransaction model | Records inventory movements | Implemented |
| ActivityLog model | Records important application activities | Implemented |
| OrganizationScope | Restricts tenant-owned order and product data | Implemented |
| EnsureOrganization middleware | Validates organization access | Implemented |
| Spatie permissions | Controls role-based access | Implemented |
| OrderService | Dedicated order business service | Not currently implemented |
| OrderStatusService | Dedicated status workflow service | Not currently implemented |
| OrderPolicy | Dedicated Laravel policy for order authorization | Not currently implemented |
| OrderResource | Dedicated API resource for order responses | Not currently implemented |
| OrderStatusChanged event | Dedicated order status event | Not currently implemented |
| Notification listener/job | Automatic assignment or status notifications | Not currently implemented |

Business logic is currently handled in the controllers and supporting models/middleware. A dedicated service layer can be introduced in a future refactoring.

## 14. Automated Testing

The backend test suite covers order management and related business rules.

Relevant scenarios include:

### Order creation and updates
- Create an order with valid customer and products.
- Reject invalid customer or product references.
- Reject invalid quantities.
- Calculate totals on the backend.
- Update permitted order fields.
- Recalculate totals when order items change.
- Reject updates when the order version is stale.

### Status management
- Allow valid status transitions.
- Reject invalid status transitions.
- Prevent changes to Completed orders.
- Prevent changes to Cancelled orders.
- Enforce role-based status restrictions.
- Enforce assignment restrictions for Staff.
- Increment order versions after successful changes.

### Inventory
- Deduct stock when an order is confirmed.
- Reject confirmation when stock is insufficient.
- Restore stock when a confirmed order is cancelled.
- Avoid restoring stock for an order whose stock was never deducted.
- Record inventory transactions.
- Protect stock updates using database transactions and row locking.

### Assignment and activity
- Assign an order to an eligible employee.
- Reject invalid, inactive, or cross-organization employees.
- Prevent assignment of terminal orders.
- Record order creation, updates, assignment, status changes, and deletion in activity logs.

The full backend test suite currently passes:

`89 tests passed (318 assertions)`

## 15. Future Enhancements

The following features are not part of the current implementation:

- Separate `order_notes` table and order notes API.
- Dedicated `order_status_histories` table.
- Status history timeline with remarks.
- Automatic assignment notifications.
- Notification events, listeners, and background jobs.
- Dedicated order and status service classes.
- Dedicated order policies and API resources.
- Manager-approved cancellation after Processing or Ready.

These features should be added only when required by the business workflow.

## 16. Final Business Decisions

| Area | Current Implementation |
|---|---|
| Initial status | Pending |
| Stock deduction | On confirmation |
| Stock restoration | On cancellation after confirmation |
| Cancellation | Allowed through Confirmed |
| Processing cancellation | Not allowed |
| Completed orders | Terminal status |
| Cancelled orders | Terminal status |
| Inventory transaction types | Addition and subtraction |
| Inventory audit | Inventory transactions |
| Order activity tracking | Activity logs |
| Dedicated status history | Not implemented |
| Order notes | Not implemented |
| Assignment notifications | Not implemented |
| Concurrency | Transactions, row locking, and order version checks |
| Order deletion | Soft delete for Draft and Cancelled orders |

**Document status:** Updated to reflect the current backend implementation. Future enhancements are listed separately and are not represented as existing functionality.