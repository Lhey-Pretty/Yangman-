# POS + Inventory + Custom Order (Canvasing) System

## 1) Overview
This starter design supports **4 main roles**:
1. Admin
2. Staff
3. Cashier
4. Customer

It follows a beginner-friendly **Clean Architecture** style:
- **Domain**: Entities and core rules
- **Application**: Use-cases/services + interfaces
- **Infrastructure**: Database and repository implementation
- **API**: Controllers and HTTP endpoints
- **Frontend**: Role-based starter pages

---

## 2) Functional Modules by Role

### Admin Module
- Login authentication
- Admin Dashboard (sales, inventory, users summary)
- Manage Users (approve/register staff/cashier)
- Manage Branches
- Manage Products (shirt type, fabric, printing method, pricing)
- View Inventory
- View Sales Reports (daily/monthly)
- View Audit Trail
- Approve restock requests

**Admin authority rule:**
- Full control over setup and correction
- Final approval on pricing and restocking
- Can override mistakes and audit changes

### Staff Module
- Login
- Staff Panel (dashboard)
- Manage Products (add/edit basic shirt info)
- Manage Inventory (add/update stock)
- View only assigned-branch inventory and low-stock alerts
- Custom Orders (Canvasing):
  - View requests
  - View uploaded images
  - View shirt type
  - View fabric choice
  - View printing method
  - Update status: Pending / In Progress / Ready
- View Sales
- View Audit Logs (branch-scoped)
- Notify admin when stock is low

**Staff authority rule:**
- Can operate daily tasks
- Cannot freely override product price or stock corrections
- Must work within assigned branch

### Cashier Module
- Login
- Dashboard entry (redirect to POS workspace)
- POS:
  - Select product
  - Select size
  - Add to cart
  - Compute total
- Payment methods: Cash, GCash
- Confirm transaction
- Handle Custom Order Payment:
  - Load Ready custom orders
  - Process payment
  - Record sale

**Cashier authority rule:**
- Payment-focused only
- No product or stock master control
- Stock updates happen automatically after sale

### Customer Module
- Register/Login
- Product Catalog
- Place Ready-Made Orders
- Canvasing:
  - Input description
  - Upload image
  - Select shirt type
  - Select fabric type (Cotton, Polyester, Cotton Blend)
  - Select printing method (Sublimation)
  - Submit request
- My Orders (status tracking)
- Profile Management

**Customer authority rule:**
- Self-service only
- Can create orders and track their own requests

---

## 3) System Flow
1. Admin sets up shirt products, branches, users, and inventory rules
2. Customer places order (ready-made or custom design)
3. Staff processes custom orders and updates status
4. System checks stock and creates low-stock notifications
5. Admin receives all alerts across branches
6. Staff receives only alerts for their branch
7. Admin approves restocking
8. Cashier performs payment via POS
9. System records sale, deducts stock automatically, and logs the action

---

## 4) Suggested Project Structure

```text
config.php
db.sql
includes/
  auth.php
  db.php
  audit.php
  layout.php
public/
  index.php
  dashboard.php
  users.php
  branches.php
  products.php
  inventory.php
  orders.php
  pos.php
  shop.php
  cart.php
  my_orders.php
  profile.php
  system_settings.php
  reports.php
  audit_logs.php
  assets/
  uploads/
scripts/
  seed_db.php
  diagnose_login.php
docs/
  system-design/

docs/system-design/
  README.md
  seed-data.sql
```

---

## 5) API Endpoint Starter Map

### Auth
- `POST /api/auth/login`
- `POST /api/auth/register-customer`

### Admin
- `GET /api/admin/dashboard-summary`
- `POST /api/admin/users/staff-cashier`
- `POST /api/admin/branches`
- `POST /api/admin/products`
- `GET /api/admin/reports/sales?period=daily|monthly`

### Staff
- `GET /api/staff/custom-orders`
- `PUT /api/staff/custom-orders/{id}/status`
- `POST /api/staff/inventory/update`

### Cashier
- `POST /api/cashier/checkout`
- `POST /api/cashier/custom-order-payment`

### Customer
- `GET /api/customer/catalog`
- `POST /api/customer/orders/ready-made`
- `POST /api/customer/canvasing`
- `GET /api/customer/my-orders`

---

## 6) Example Outputs (for Demo/Defense)

### A. Checkout success response
```json
{
  "saleId": 1201,
  "orNumber": "OR-20260418-1201",
  "totalAmount": 850.00,
  "paymentMethod": "GCash",
  "stockDeducted": true,
  "message": "Transaction completed successfully"
}
```

### B. Staff custom order status update
```json
{
  "customOrderId": 77,
  "oldStatus": "Pending",
  "newStatus": "Ready",
  "updatedBy": "staff@yangman.local",
  "message": "Custom order status updated"
}
```

### C. Admin dashboard sample
```json
{
  "totalSalesToday": 15230.50,
  "lowStockItems": 12,
  "activeUsers": 31,
  "pendingCustomOrders": 9
}
```

---

## 7) Notes for Implementation
- Keep role checks centralized (middleware/policy).
- Log all critical actions in `AuditLogs`.
- Wrap checkout + stock deduction in one DB transaction.
- For beginner teams: start with EF Core + MySQL provider.
- Use clear naming conventions and short service methods.
