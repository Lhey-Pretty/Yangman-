# Yangman Store — Database Schema
**Database:** `yangmans_shirt`  
**Last updated:** 2026-05-20

---

## Table of Contents
1. [Core Entities](#1-core-entities)
2. [Order & Payment Flow](#2-order--payment-flow)
3. [Inventory & Products](#3-inventory--products)
4. [Customization](#4-customization)
5. [Logs & System](#5-logs--system)
6. [Views](#6-views)
7. [Entity Relationship Summary](#7-entity-relationship-summary)

---

## 1. Core Entities

### `branches`
Stores all physical branch locations.

| Column        | Type           | Key | Notes                        |
|---------------|----------------|-----|------------------------------|
| id            | int            | PK  | Auto increment               |
| branch_code   | varchar(20)    | UNI |                              |
| branch_name   | varchar(120)   |     |                              |
| name          | varchar(120)   | IDX | Display name                 |
| address       | text           |     |                              |
| contact_no    | varchar(30)    |     |                              |
| deleted_at    | timestamp      | IDX | Soft delete                  |
| created_at    | timestamp      |     |                              |

---

### `users`
All system users — super_admin, admin, staff, cashier, client.

| Column          | Type                                              | Key | Notes                    |
|-----------------|---------------------------------------------------|-----|--------------------------|
| id              | int                                               | PK  |                          |
| branch_id       | int                                               | FK  | → branches.id            |
| role            | enum(super_admin, admin, staff, cashier, client)  | IDX |                          |
| first_name      | varchar(80)                                       |     |                          |
| last_name       | varchar(80)                                       |     |                          |
| full_name       | varchar(150)                                      |     |                          |
| email           | varchar(120)                                      | UNI |                          |
| phone           | varchar(30)                                       |     |                          |
| avatar_url      | varchar(255)                                      |     |                          |
| password_hash   | varchar(255)                                      |     |                          |
| status          | enum(pending, active, inactive)                   | IDX |                          |
| deleted_at      | timestamp                                         | IDX | Soft delete              |
| created_at      | timestamp                                         |     |                          |
| last_login_at   | timestamp                                         |     |                          |
| last_login_ip   | varchar(45)                                       |     |                          |

---

### `clients`
Extended profile for users with role = 'client'.

| Column              | Type                  | Key | Notes                    |
|---------------------|-----------------------|-----|--------------------------|
| id                  | int                   | PK  |                          |
| user_id             | int                   | UNI | FK → users.id            |
| address             | text                  |     |                          |
| notes               | text                  |     |                          |
| preferred_payment   | enum(cash, gcash)     |     |                          |
| default_address_id  | int                   |     | → client_addresses.id    |
| created_at          | timestamp             |     |                          |

---

### `client_addresses`
Multiple saved addresses per client.

| Column       | Type         | Key | Notes             |
|--------------|--------------|-----|-------------------|
| id           | int          | PK  |                   |
| user_id      | int          | FK  | → users.id        |
| label        | varchar(80)  |     | e.g. "Home"       |
| address_line | text         |     |                   |
| is_default   | tinyint(1)   |     | 1 = default       |
| created_at   | timestamp    |     |                   |

---

## 2. Order & Payment Flow

### `orders`
Central table for all transactions — POS, online, canvasing.

| Column                  | Type                                                              | Key | Notes                          |
|-------------------------|-------------------------------------------------------------------|-----|--------------------------------|
| id                      | int                                                               | PK  |                                |
| order_no                | varchar(40)                                                       | UNI | e.g. POS-20260520104709-682    |
| branch_id               | int                                                               | FK  | → branches.id                  |
| client_id               | int                                                               | FK  | → clients.id (nullable)        |
| client_user_id          | int                                                               | FK  | → users.id (nullable)          |
| customer_name           | varchar(150)                                                      |     | Walk-in / guest name           |
| processed_by            | int                                                               | FK  | → users.id (staff/cashier)     |
| sales_source            | enum(online, pos, canvasing)                                      | IDX |                                |
| order_type              | enum(regular, customized)                                         |     |                                |
| status                  | enum(pending, approved, processing, ready_for_pickup, completed, cancelled) | IDX | |
| subtotal                | decimal(12,2)                                                     |     |                                |
| discount                | decimal(12,2)                                                     |     |                                |
| total_amount            | decimal(12,2)                                                     |     |                                |
| amount_paid             | decimal(12,2)                                                     |     | Actual collected amount        |
| balance                 | decimal(12,2)                                                     |     | total_amount - amount_paid     |
| payment_method          | enum(cash, gcash)                                                 |     |                                |
| payment_status          | enum(unpaid, partial, paid, refunded)                             | IDX |                                |
| gcash_proof_path        | varchar(500)                                                      |     |                                |
| gcash_proof_uploaded_at | datetime                                                          |     |                                |
| created_at              | timestamp                                                         | IDX |                                |
| deleted_at              | timestamp                                                         | IDX | Soft delete                    |

> **Note:** `payment_status` must always reflect `amount_paid` vs `total_amount`:
> - `amount_paid = 0` → `unpaid`
> - `0 < amount_paid < total_amount` → `partial`
> - `amount_paid >= total_amount` → `paid`

---

### `order_items`
Line items for each order.

| Column        | Type          | Key | Notes                        |
|---------------|---------------|-----|------------------------------|
| id            | int           | PK  |                              |
| order_id      | int           | FK  | → orders.id                  |
| product_id    | int           | FK  | → products.id                |
| variant_id    | int           | FK  | → product_variants.id (null) |
| selected_size | varchar(32)   |     |                              |
| quantity      | int           |     |                              |
| unit_price    | decimal(12,2) |     |                              |
| line_total    | decimal(12,2) |     | quantity × unit_price        |

---

### `payments`
Individual payment transactions per order (supports multiple payments / installments).

| Column         | Type                              | Key | Notes                    |
|----------------|-----------------------------------|-----|--------------------------|
| id             | int                               | PK  |                          |
| order_id       | int                               | FK  | → orders.id              |
| payment_method | enum(cash, gcash)                 |     |                          |
| amount         | decimal(12,2)                     |     |                          |
| reference_no   | varchar(100)                      |     | GCash ref number         |
| payment_status | enum(pending, paid, failed, refunded) | IDX |                     |
| received_by    | int                               | FK  | → users.id (cashier)     |
| paid_at        | timestamp                         |     |                          |

---

### `cart_items`
Shopping cart for online clients (pre-order).

| Column         | Type          | Key | Notes                    |
|----------------|---------------|-----|--------------------------|
| id             | bigint        | PK  |                          |
| user_id        | int           | FK  | → users.id               |
| product_id     | int           | FK  | → products.id            |
| quantity       | int           |     |                          |
| selected_size  | varchar(30)   |     |                          |
| selected_color | varchar(40)   |     |                          |
| unit_price     | decimal(12,2) |     |                          |
| created_at     | timestamp     |     |                          |
| updated_at     | timestamp     |     |                          |

---

## 3. Inventory & Products

### `categories`
Product categories.

| Column        | Type        | Key | Notes |
|---------------|-------------|-----|-------|
| id            | int         | PK  |       |
| category_name | varchar(80) | UNI |       |

---

### `products`
Master product catalog.

| Column           | Type          | Key | Notes                        |
|------------------|---------------|-----|------------------------------|
| id               | int           | PK  |                              |
| category_id      | int           | FK  | → categories.id              |
| sku              | varchar(60)   | UNI |                              |
| product_name     | varchar(150)  |     |                              |
| name             | varchar(150)  |     | Display name                 |
| description      | text          |     |                              |
| base_price       | decimal(12,2) |     |                              |
| price            | decimal(12,2) |     |                              |
| size             | varchar(30)   |     |                              |
| color            | varchar(30)   |     |                              |
| is_customizable  | tinyint(1)    |     | 1 = can be customized        |
| is_active        | tinyint(1)    | IDX | 1 = visible in shop          |
| image_url        | varchar(255)  |     |                              |
| created_at       | timestamp     |     |                              |
| deleted_at       | timestamp     | IDX | Soft delete                  |

---

### `product_variants`
Size/color variants per product with optional price adjustment.

| Column      | Type          | Key | Notes                    |
|-------------|---------------|-----|--------------------------|
| id          | int           | PK  |                          |
| product_id  | int           | FK  | → products.id            |
| size        | varchar(30)   |     |                          |
| color       | varchar(40)   |     |                          |
| extra_price | decimal(12,2) |     | Added on top of base_price |

---

### `inventory`
Stock levels per product/variant per branch.

| Column        | Type          | Key | Notes                        |
|---------------|---------------|-----|------------------------------|
| id            | int           | PK  |                              |
| branch_id     | int           | FK  | → branches.id                |
| product_id    | int           | FK  | → products.id                |
| variant_id    | int           | FK  | → product_variants.id (null) |
| supplier_id   | int           |     | → suppliers.id               |
| qty_on_hand   | int           |     |                              |
| unit          | varchar(20)   |     | e.g. "pcs"                   |
| cost_price    | decimal(12,2) |     |                              |
| reorder_level | int           |     | Low stock threshold          |
| updated_at    | timestamp     |     |                              |

---

### `stock_movements`
Audit trail for every inventory change.

| Column         | Type                                                              | Key | Notes                    |
|----------------|-------------------------------------------------------------------|-----|--------------------------|
| id             | int                                                               | PK  |                          |
| branch_id      | int                                                               | FK  | → branches.id            |
| variant_id     | int                                                               | FK  | → product_variants.id    |
| movement_type  | enum(in, out, adjustment, transfer_in, transfer_out, sale, restock) |   |                          |
| quantity       | int                                                               |     | Positive = in, negative = out |
| reference_type | varchar(50)                                                       |     | e.g. "order", "restock"  |
| reference_id   | int                                                               |     | ID of the related record |
| remarks        | text                                                              |     |                          |
| created_by     | int                                                               | FK  | → users.id               |
| created_at     | timestamp                                                         | IDX |                          |

---

### `suppliers`
Supplier directory for inventory sourcing.

| Column          | Type         | Key | Notes |
|-----------------|--------------|-----|-------|
| id              | int          | PK  |       |
| supplier_name   | varchar(150) | IDX |       |
| contact_person  | varchar(120) |     |       |
| contact_no      | varchar(40)  |     |       |
| address         | text         |     |       |
| created_at      | timestamp    |     |       |

---

### `product_change_requests`
Workflow for staff-requested product changes that need admin approval.

| Column             | Type                          | Key | Notes                    |
|--------------------|-------------------------------|-----|--------------------------|
| id                 | bigint                        | PK  |                          |
| product_id         | int                           | FK  | → products.id            |
| action             | varchar(60)                   |     | e.g. "update_price"      |
| payload            | json                          |     | Change details           |
| status             | enum(pending, approved, rejected) | IDX |                      |
| requested_by       | int                           | FK  | → users.id               |
| requested_by_role  | varchar(50)                   |     |                          |
| processed_by       | int                           | FK  | → users.id (admin)       |
| processed_at       | timestamp                     |     |                          |
| created_at         | timestamp                     | IDX |                          |

---

## 4. Customization

### `customization_requests`
Custom shirt orders linked to an order.

| Column              | Type                          | Key | Notes                    |
|---------------------|-------------------------------|-----|--------------------------|
| id                  | int                           | PK  |                          |
| order_id            | int                           | UNI | FK → orders.id (1-to-1)  |
| quantity            | int                           |     |                          |
| shirt_type          | varchar(80)                   |     |                          |
| shirt_color         | varchar(40)                   |     |                          |
| shirt_size          | varchar(20)                   |     |                          |
| fabric_type         | varchar(80)                   |     |                          |
| print_type          | varchar(80)                   |     |                          |
| print_placement     | varchar(100)                  |     |                          |
| image_url           | text                          |     | Main design image        |
| design_description  | text                          |     |                          |
| quoted_price        | decimal(12,2)                 |     | Set by admin             |
| payment_status      | enum(unpaid, partial, paid)   |     |                          |
| down_payment        | decimal(12,2)                 |     |                          |
| target_date         | date                          |     |                          |
| work_status         | enum(pending, in_progress, ready) |  |                          |
| created_at          | timestamp                     |     |                          |
| deleted_at          | timestamp                     |     | Soft delete              |

---

### `customization_images`
Additional reference images for a customization request.

| Column                   | Type         | Key | Notes                         |
|--------------------------|--------------|-----|-------------------------------|
| id                       | int          | PK  |                               |
| customization_request_id | int          | FK  | → customization_requests.id   |
| image_url                | text         |     |                               |
| notes                    | varchar(255) |     |                               |
| uploaded_at              | timestamp    |     |                               |

---

## 5. Logs & System

### `audit_logs`
Tracks all user actions in the system.

| Column      | Type         | Key | Notes                    |
|-------------|--------------|-----|--------------------------|
| id          | bigint       | PK  |                          |
| user_id     | int          | FK  | → users.id               |
| branch_id   | int          |     |                          |
| action      | varchar(120) |     | e.g. "UPDATE_ORDER_STATUS" |
| entity      | varchar(80)  |     | Table name               |
| entity_id   | int          |     | Record ID                |
| details     | text         |     | JSON payload             |
| ip_address  | varchar(45)  |     |                          |
| module      | varchar(80)  | IDX |                          |
| record_id   | bigint       |     |                          |
| description | text         |     |                          |
| created_at  | timestamp    | IDX |                          |

---

### `error_logs`
PHP/application error tracking.

| Column        | Type                                  | Key | Notes |
|---------------|---------------------------------------|-----|-------|
| id            | bigint                                | PK  |       |
| error_type    | varchar(100)                          |     |       |
| error_message | longtext                              |     |       |
| error_file    | varchar(255)                          |     |       |
| error_line    | int                                   |     |       |
| file_name     | varchar(255)                          |     |       |
| line_number   | int                                   |     |       |
| user_id       | int                                   | FK  | → users.id |
| ip_address    | varchar(45)                           |     |       |
| severity      | enum(info, warning, error, critical)  | IDX |       |
| resolved      | tinyint(1)                            | IDX |       |
| created_at    | timestamp                             | IDX |       |

---

### `login_attempts`
Brute-force protection — tracks login attempts per email/IP.

| Column       | Type        | Key | Notes |
|--------------|-------------|-----|-------|
| id           | bigint      | PK  |       |
| email        | varchar(120)| IDX |       |
| ip_address   | varchar(45) | IDX |       |
| is_success   | tinyint(1)  |     |       |
| attempted_at | timestamp   | IDX |       |

---

### `registration_attempts`
Rate-limiting for new account registrations per IP.

| Column       | Type        | Key | Notes |
|--------------|-------------|-----|-------|
| id           | bigint      | PK  |       |
| ip_address   | varchar(45) | IDX |       |
| attempted_at | timestamp   | IDX |       |

---

### `notifications`
In-app notifications per user.

| Column     | Type                  | Key | Notes |
|------------|-----------------------|-----|-------|
| id         | bigint                | PK  |       |
| user_id    | int                   | FK  | → users.id |
| message    | varchar(255)          |     |       |
| status     | enum(Unread, Read)    |     |       |
| created_at | timestamp             |     |       |

---

### `system_settings`
Key-value store for app-wide configuration.

| Column        | Type                                  | Key | Notes |
|---------------|---------------------------------------|-----|-------|
| setting_key   | varchar(100)                          | PK  |       |
| setting_value | longtext                              |     |       |
| setting_type  | enum(string, boolean, number, json)   |     |       |
| updated_at    | timestamp                             |     |       |

---

### `landing_page_content`
CMS for the public landing page sections.

| Column              | Type         | Key | Notes                    |
|---------------------|--------------|-----|--------------------------|
| id                  | int          | PK  |                          |
| section_key         | varchar(80)  | UNI |                          |
| section_title       | varchar(255) |     |                          |
| section_description | longtext     |     |                          |
| image_url           | varchar(255) |     |                          |
| button_text         | varchar(100) |     |                          |
| button_link         | varchar(255) |     |                          |
| display_order       | int          |     |                          |
| is_visible          | tinyint(1)   |     |                          |
| updated_by          | int          | FK  | → users.id               |
| updated_at          | timestamp    |     |                          |

---

## 6. Views

Read-only views for reporting — do not write to these.

| View                          | Description                                      |
|-------------------------------|--------------------------------------------------|
| `customer_order_summary_view` | Per-client order totals and counts               |
| `low_stock_view`              | Inventory items below reorder_level              |
| `monthly_branch_sales_view`   | Monthly paid sales grouped by branch             |
| `product_revenue_view`        | Revenue per product across all orders            |
| `sales_summary_view`          | Overall sales summary with payment breakdown     |

---

## 7. Entity Relationship Summary

```
branches ──────────────────────────────────────────────────────────┐
  │                                                                 │
  ├── users (branch_id)                                             │
  │     ├── clients (user_id) ──── client_addresses (user_id)      │
  │     ├── audit_logs (user_id)                                    │
  │     ├── error_logs (user_id)                                    │
  │     ├── notifications (user_id)                                 │
  │     ├── cart_items (user_id)                                    │
  │     └── landing_page_content (updated_by)                      │
  │                                                                 │
  ├── orders (branch_id) ─────────────────────────────────────────┘
  │     ├── order_items (order_id)
  │     │     ├── products (product_id)
  │     │     │     ├── categories (category_id)
  │     │     │     └── product_variants (product_id)
  │     │     └── product_variants (variant_id)
  │     ├── payments (order_id)
  │     └── customization_requests (order_id)
  │           └── customization_images (customization_request_id)
  │
  └── inventory (branch_id)
        ├── products (product_id)
        ├── product_variants (variant_id)
        └── stock_movements (branch_id)
              └── product_variants (variant_id)

products ──── product_change_requests (product_id)
suppliers ─── inventory (supplier_id)
```

---

> **Soft deletes** — `branches`, `users`, `products`, `customization_requests` use `deleted_at` instead of hard deletes. Always filter with `deleted_at IS NULL` in queries.
