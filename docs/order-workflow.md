# Order Management System — Order Workflow

## 1. Overview

This document defines the order lifecycle, allowed status transitions, inventory handling, assignment rules, and order activity tracking.

The objective is to ensure that every order follows a controlled workflow and that invalid status changes or inconsistent inventory updates are prevented.

## 2. Order Statuses

The application will support the following statuses:

| Status | Description |
|---|---|
| Draft | Order has been created but is not yet submitted |
| Pending | Order is awaiting confirmation |
| Confirmed | Order has been approved and stock has been reserved by deduction |
| Processing | Order is being prepared |
| Ready | Order is ready for delivery or collection |
| Completed | Order has been successfully completed |
| Cancelled | Order has been cancelled |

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

Cancellation is a separate path and is subject to business rules.

## 4. Allowed Status Transitions

The following transitions will be allowed:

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

All other transitions will be rejected unless explicitly added to the business rules.

### Invalid Transitions

Examples of invalid transitions:

- Completed → Draft
- Completed → Processing
- Cancelled → Processing
- Cancelled → Confirmed
- Ready → Pending
- Processing → Confirmed

Once an order is Completed or Cancelled, it is considered terminal and cannot be reopened through the normal workflow.

## 5. Order Creation Process

When a user creates an order, the following process will execute:

```text
User submits order
       |
       v
Validate request
       |
       v
Validate customer
       |
       v
Validate products and quantities
       |
       v
Start database transaction
       |
       v
Create order
       |
       v
Create order items
       |
       v
Calculate totals on backend
       |
       v
Set initial status to Pending
       |
       v
Record activity and status history
       |
       v
Commit transaction
```

The backend will calculate all important financial values.

The frontend must not be trusted to provide the final order total.

## 6. Inventory Management Workflow

### Stock Deduction

For this project, inventory will be deducted when an order moves from Pending to Confirmed.

Example:

Initial product stock: 100

Order quantity: 5

After confirmation:

- Available stock: 95
- Inventory transaction: stock_out
- Transaction quantity: 5

### Stock Restoration

If a Confirmed order is cancelled, the deducted quantity must be restored.

Example:

Available stock after confirmation: 95

Order cancellation:

- Available stock: 100
- Inventory transaction: stock_in
- Transaction quantity: 5

### Inventory Rules

1. Stock cannot become negative.
2. Stock deduction happens only once per order confirmation.
3. Stock restoration happens only if stock was previously deducted.
4. Every stock movement must be recorded.
5. Inventory updates and transaction records must happen within the same database transaction.
6. A failed inventory operation must roll back the related status change.

### Concurrency Protection

When two users attempt to confirm orders containing the same product simultaneously:

1. Start a database transaction.
2. Lock the relevant product rows using `lockForUpdate()`.
3. Check the latest available stock.
4. Deduct stock if sufficient.
5. Record inventory transactions.
6. Update the order status.
7. Commit the transaction.

If sufficient stock is unavailable, reject the confirmation and roll back the transaction.

## 7. Cancellation Rules

The following cancellation policy will be implemented:

| Current Status | Cancellation |
|---|---|
| Draft | Allowed |
| Pending | Allowed |
| Confirmed | Allowed; restore stock |
| Processing | Not allowed through normal workflow |
| Ready | Not allowed through normal workflow |
| Completed | Not allowed |
| Cancelled | Already cancelled |

**Reason:** Once an order enters Processing, work may already have started. Cancelling it requires a separate operational decision. This assessment implementation will keep the normal cancellation flow simple and predictable.

If the business later requires manager-approved cancellation after Processing, that can be introduced as a separate workflow.

## 8. Order Assignment

An order can be assigned to an employee.

Assignment process:

1. An authorized user selects an employee.
2. Backend validates that the employee exists and is active.
3. The order's `assigned_to` field is updated.
4. An activity log is created.
5. An assignment notification can be sent to the employee.

Assignment changes will be tracked in the audit log.

## 9. Order Notes

Users with the appropriate permission can add notes to an order.

Each note will contain:

- Order reference
- User who added the note
- Note content
- Creation timestamp

Notes will be stored separately in the `order_notes` table.

Notes will not overwrite order details or status history.

## 10. Order Status History

Every successful status change must create a status history record.

The record will contain:

- Order ID
- Previous status
- New status
- User who changed the status
- Timestamp
- Optional remarks

Example:

| Time | User | Previous Status | New Status | Remarks |
|---|---|---|---|---|
| 10:00 AM | Admin | — | Pending | Order created |
| 10:15 AM | Manager | Pending | Confirmed | Customer confirmed |
| 10:30 AM | Staff | Confirmed | Processing | Preparation started |
| 11:30 AM | Staff | Processing | Ready | Order prepared |
| 12:00 PM | Manager | Ready | Completed | Order completed |

The order detail page will display this information as a timeline.

## 11. Audit Logging

Important order operations will be recorded in the activity log.

Operations include:

- Order created
- Order updated
- Order deleted, if deletion is supported
- Order status changed
- Order assigned
- Order priority changed
- Order cancelled

The audit log should record the responsible user, action, related record, previous values where appropriate, new values where appropriate, and timestamp.

Status history and audit logs serve different purposes:

- Status history tracks the lifecycle of an order.
- Audit logs track broader changes and actions performed in the application.

## 12. Transaction Boundaries

Critical operations will use database transactions.

### Order Confirmation

```text
Begin transaction
       |
Lock product rows
       |
Validate available stock
       |
Deduct inventory
       |
Create inventory transactions
       |
Update order status
       |
Create status history
       |
Create audit record
       |
Commit transaction
```

If any critical step fails, the transaction must roll back.

### Order Cancellation

```text
Begin transaction
       |
Lock relevant product rows
       |
Check whether stock was deducted
       |
Restore inventory if required
       |
Create inventory transactions
       |
Update order status
       |
Create status history
       |
Create audit record
       |
Commit transaction
```

The implementation must prevent duplicate stock restoration if cancellation is requested more than once.

## 13. Backend Implementation Responsibilities

| Component | Responsibility |
|---|---|
| OrderController | Receive order-related HTTP requests |
| OrderRequest | Validate incoming order data |
| OrderService | Create and update orders |
| OrderStatusService | Validate and process status transitions |
| InventoryService | Deduct and restore stock |
| OrderPolicy | Authorize order operations |
| OrderStatusChanged | Represent a status change event |
| Notification Listener / Job | Handle suitable notification work |
| OrderResource | Format order API responses |

Business rules will remain in services rather than being placed directly inside controllers.

## 14. Testing Scenarios

The following scenarios must be covered by automated tests:

### Order Creation
- Create an order with valid customer and products.
- Reject an order without products.
- Reject invalid product IDs.
- Reject zero or negative quantities.
- Calculate totals on the backend.

### Status Management
- Allow valid status transitions.
- Reject invalid status transitions.
- Prevent changes to completed orders.
- Prevent changes to cancelled orders.
- Record every successful status change.

### Inventory
- Deduct stock on confirmation.
- Reject confirmation when stock is insufficient.
- Restore stock when a confirmed order is cancelled.
- Do not restore stock when an unconfirmed order is cancelled.
- Prevent duplicate stock restoration.
- Handle concurrent stock updates safely.

### Assignment and Notes
- Assign an order to an active employee.
- Reject an invalid or inactive employee.
- Record assignment changes.
- Add notes to an order.
- Preserve existing notes.

### Audit
- Record order creation.
- Record order updates.
- Record assignment changes.
- Record cancellation.
- Record status changes.

## 15. Final Business Decisions

| Area | Decision |
|---|---|
| Initial status | Pending |
| Stock deduction | On confirmation |
| Stock restoration | On cancellation after confirmation |
| Cancellation | Allowed through Confirmed |
| Processing cancellation | Not allowed in normal workflow |
| Completed orders | Terminal status |
| Cancelled orders | Terminal status |
| Status history | Required for every status change |
| Audit logging | Required for important operations |
| Concurrency | Database transactions and row locking |

**Document status:** Initial workflow specification. The implementation and automated tests must follow these rules.