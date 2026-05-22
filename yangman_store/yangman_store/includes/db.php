<?php
// ============================================================
//  db.php – Database bootstrap
//  REQ #1  : Secure SSL-capable MySQLi connection
//  REQ #5  : All helper functions use parameterized queries
//  REQ #8  : soft_delete / restore helpers
//  REQ #10 : log_error() with parameterized insert
//  REQ #12 : check_login_rate_limit / record_login_attempt
//  REQ #15 : FK-enforcing schema creation
//  REQ #16 : Composite indexes on all hot columns
//  REQ #18 : CREATE OR REPLACE VIEW helpers
//  REQ #19 : Stored procedures + triggers created at boot
// ============================================================

require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Manila');

// ── REQ #1 : Secure connection ────────────────────────────────
$conn = new mysqli();

// SSL – only enable when cert paths are configured
if (DB_SSL_CA !== '' || DB_SSL_CERT !== '') {
    $conn->ssl_set(DB_SSL_KEY, DB_SSL_CERT, DB_SSL_CA, '', '');
}

$conn->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

if ($conn->connect_error) {
    http_response_code(503);
    // Never expose raw MySQLi errors in production
    $msg = (APP_ENV === 'production')
        ? 'Service temporarily unavailable. Please try again later.'
        : 'Database connection failed: ' . $conn->connect_error;
    die($msg);
}

$conn->set_charset('utf8mb4');

// Enforce FK checks (important for referential integrity – REQ #15)
$conn->query("SET FOREIGN_KEY_CHECKS = 1");

// ── Utility: column/index existence ──────────────────────────
function column_exists(mysqli $conn, string $table, string $column): bool {
    $t = $conn->real_escape_string($table);
    $c = $conn->real_escape_string($column);
    $r = $conn->query("SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
    return (bool)($r && $r->num_rows > 0);
}

function ensure_column_exists(mysqli $conn, string $table, string $column, string $alterSql): void {
    if (!column_exists($conn, $table, $column)) {
        $conn->query($alterSql);
    }
}

function index_exists(mysqli $conn, string $table, string $indexName): bool {
    $t = $conn->real_escape_string($table);
    $i = $conn->real_escape_string($indexName);
    $r = $conn->query("SHOW INDEX FROM `{$t}` WHERE Key_name = '{$i}'");
    return (bool)($r && $r->num_rows > 0);
}

// ── Schema migration helpers ──────────────────────────────────
function ensure_users_full_name_column(mysqli $conn): void {
    if (column_exists($conn, 'users', 'full_name')) return;
    $hasLegacy = column_exists($conn, 'users', 'name');
    $conn->query("ALTER TABLE `users` ADD COLUMN `full_name` VARCHAR(150) NOT NULL DEFAULT '' AFTER `branch_id`");
    if ($hasLegacy) {
        $conn->query("UPDATE `users` SET `full_name` = `name` WHERE `full_name` = '' OR `full_name` IS NULL");
    }
}

function ensure_customer_settings_schema(mysqli $conn): void {
    ensure_column_exists($conn, 'users', 'phone',
        "ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(30) NULL AFTER `email`");
    ensure_column_exists($conn, 'users', 'avatar_url',
        "ALTER TABLE `users` ADD COLUMN `avatar_url` VARCHAR(255) NULL AFTER `phone`");
    ensure_column_exists($conn, 'clients', 'preferred_payment',
        "ALTER TABLE `clients` ADD COLUMN `preferred_payment` ENUM('cash','gcash') NULL AFTER `notes`");
    ensure_column_exists($conn, 'clients', 'default_address_id',
        "ALTER TABLE `clients` ADD COLUMN `default_address_id` INT NULL AFTER `preferred_payment`");

    $conn->query("CREATE TABLE IF NOT EXISTS client_addresses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        label VARCHAR(80) NULL,
        address_line TEXT NOT NULL,
        is_default TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_client_addresses_user (user_id),
        INDEX idx_client_addresses_default (user_id, is_default)
    )");
}

function ensure_soft_delete_columns(mysqli $conn): void {
    foreach (['products', 'orders', 'customization_requests', 'branches', 'users'] as $tbl) {
        ensure_column_exists($conn, $tbl, 'deleted_at',
            "ALTER TABLE `{$tbl}` ADD COLUMN `deleted_at` TIMESTAMP NULL DEFAULT NULL");
    }
    ensure_column_exists($conn, 'orders', 'customer_name',
        "ALTER TABLE `orders` ADD COLUMN `customer_name` VARCHAR(150) NULL AFTER `client_user_id`");
}

function ensure_login_tracking_columns(mysqli $conn): void {
    ensure_column_exists($conn, 'users', 'last_login_at',
        "ALTER TABLE `users` ADD COLUMN `last_login_at` TIMESTAMP NULL AFTER `created_at`");
    ensure_column_exists($conn, 'users', 'last_login_ip',
        "ALTER TABLE `users` ADD COLUMN `last_login_ip` VARCHAR(45) NULL AFTER `last_login_at`");
    // REQ #9 : ensure bcrypt column is wide enough
    ensure_column_exists($conn, 'users', 'password_hash',
        "ALTER TABLE `users` ADD COLUMN `password_hash` VARCHAR(255) NOT NULL DEFAULT ''");
    // Widen if it is still the old 64-char SHA-256 column
    $conn->query("ALTER TABLE `users` MODIFY COLUMN `password_hash` VARCHAR(255) NOT NULL");
}

function ensure_login_attempts_table(mysqli $conn): void {
    // REQ #12 : login-attempt tracking for brute-force prevention
    $conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(120) NOT NULL,
        ip_address VARCHAR(45) NOT NULL,
        attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        is_success TINYINT(1) NOT NULL DEFAULT 0,
        INDEX idx_login_attempts_email (email),
        INDEX idx_login_attempts_ip (ip_address),
        INDEX idx_login_attempts_email_ip (email, ip_address),
        INDEX idx_login_attempts_created_at (attempted_at)
    )");
    // Backward-compat: rename `successful` → `is_success`
    if (column_exists($conn, 'login_attempts', 'successful') &&
        !column_exists($conn, 'login_attempts', 'is_success')) {
        $conn->query("ALTER TABLE `login_attempts` ADD COLUMN `is_success` TINYINT(1) NOT NULL DEFAULT 0 AFTER `ip_address`");
        $conn->query("UPDATE `login_attempts` SET `is_success` = `successful`");
    }
    ensure_column_exists($conn, 'login_attempts', 'is_success',
        "ALTER TABLE `login_attempts` ADD COLUMN `is_success` TINYINT(1) NOT NULL DEFAULT 0 AFTER `ip_address`");
}

function ensure_error_logs_table(mysqli $conn): void {
    // REQ #10 : Error logging
    $conn->query("CREATE TABLE IF NOT EXISTS error_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        error_type VARCHAR(120) NOT NULL,
        error_message TEXT NOT NULL,
        error_file VARCHAR(255) NULL,
        error_line INT NULL,
        user_id INT NULL,
        ip_address VARCHAR(45) NULL,
        severity ENUM('info','warning','error','critical') NOT NULL DEFAULT 'error',
        resolved TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_error_logs_type (error_type),
        INDEX idx_error_logs_severity (severity),
        INDEX idx_error_logs_created_at (created_at),
        INDEX idx_error_logs_user (user_id),
        INDEX idx_error_logs_resolved (resolved)
    )");
    // Backward-compat column renames
    if (column_exists($conn, 'error_logs', 'file_name') &&
        !column_exists($conn, 'error_logs', 'error_file')) {
        $conn->query("ALTER TABLE `error_logs` ADD COLUMN `error_file` VARCHAR(255) NULL AFTER `error_message`");
        $conn->query("UPDATE `error_logs` SET `error_file` = `file_name` WHERE `error_file` IS NULL");
    }
    if (column_exists($conn, 'error_logs', 'line_number') &&
        !column_exists($conn, 'error_logs', 'error_line')) {
        $conn->query("ALTER TABLE `error_logs` ADD COLUMN `error_line` INT NULL AFTER `error_file`");
        $conn->query("UPDATE `error_logs` SET `error_line` = `line_number` WHERE `error_line` IS NULL");
    }
    ensure_column_exists($conn, 'error_logs', 'error_file',
        "ALTER TABLE `error_logs` ADD COLUMN `error_file` VARCHAR(255) NULL AFTER `error_message`");
    ensure_column_exists($conn, 'error_logs', 'error_line',
        "ALTER TABLE `error_logs` ADD COLUMN `error_line` INT NULL AFTER `error_file`");
}

function ensure_cart_schema(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS cart_items (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        product_id INT NOT NULL,
        variant_id INT NULL,
        quantity INT NOT NULL DEFAULT 1,
        selected_size VARCHAR(30) NULL,
        selected_color VARCHAR(40) NULL,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
        UNIQUE KEY uq_cart_user_product_variant (user_id, product_id, variant_id),
        INDEX idx_cart_user (user_id)
    )");
}

function ensure_suppliers_schema(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS suppliers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        supplier_name VARCHAR(150) NOT NULL,
        contact_person VARCHAR(120) NULL,
        contact_no VARCHAR(40) NULL,
        address TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        deleted_at TIMESTAMP NULL DEFAULT NULL,
        INDEX idx_suppliers_name (supplier_name)
    )");
    ensure_column_exists($conn, 'inventory', 'supplier_id',
        "ALTER TABLE `inventory` ADD COLUMN `supplier_id` INT NULL AFTER `variant_id`");
    ensure_column_exists($conn, 'inventory', 'unit',
        "ALTER TABLE `inventory` ADD COLUMN `unit` VARCHAR(20) NULL AFTER `qty_on_hand`");
    ensure_column_exists($conn, 'inventory', 'cost_price',
        "ALTER TABLE `inventory` ADD COLUMN `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER `unit`");
}

function ensure_stock_movements_schema(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS stock_movements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NOT NULL,
        variant_id INT NULL,
        movement_type ENUM('in','out','adjustment','transfer_in','transfer_out','sale','restock') NOT NULL,
        quantity INT NOT NULL,
        reference_type VARCHAR(50) NULL,
        reference_id INT NULL,
        remarks TEXT NULL,
        created_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
        FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_stock_movements_branch (branch_id),
        INDEX idx_stock_movements_variant (variant_id),
        INDEX idx_stock_movements_created_at (created_at),
        INDEX idx_stock_movements_type (movement_type)
    )");
}

// ── REQ #18 : Views ───────────────────────────────────────────
function ensure_views(mysqli $conn): void {
    // Sales summary view
    $conn->query("CREATE OR REPLACE VIEW sales_summary_view AS
        SELECT
            DATE(o.created_at) AS sale_date,
            o.branch_id,
            b.name AS branch_name,
            COUNT(o.id) AS total_orders,
            SUM(o.total_amount) AS total_sales,
            SUM(o.discount) AS total_discount,
            AVG(o.total_amount) AS avg_order_value
        FROM orders o
        LEFT JOIN branches b ON o.branch_id = b.id
        WHERE o.deleted_at IS NULL AND o.status IN ('completed','paid')
        GROUP BY DATE(o.created_at), o.branch_id, b.name
        ORDER BY sale_date DESC, branch_id ASC");

    // Low stock view
    $conn->query("CREATE OR REPLACE VIEW low_stock_view AS
        SELECT
            p.id,
            p.sku,
            p.product_name,
            i.branch_id,
            b.name AS branch_name,
            i.qty_on_hand,
            i.reorder_level,
            (i.reorder_level - i.qty_on_hand) AS shortage_qty
        FROM inventory i
        JOIN products p ON i.product_id = p.id
        JOIN branches b ON i.branch_id = b.id
        WHERE p.deleted_at IS NULL AND i.qty_on_hand <= i.reorder_level
        ORDER BY i.branch_id, shortage_qty DESC");

    // Customer order summary view
    $conn->query("CREATE OR REPLACE VIEW customer_order_summary_view AS
        SELECT
            u.id AS customer_id,
            u.full_name,
            u.email,
            COUNT(o.id) AS total_orders,
            COALESCE(SUM(o.total_amount), 0) AS total_spent,
            MAX(o.created_at) AS last_order_date,
            COALESCE(AVG(o.total_amount), 0) AS avg_order_value
        FROM users u
        LEFT JOIN orders o ON u.id = o.client_user_id AND o.deleted_at IS NULL
        WHERE u.role = 'client'
        GROUP BY u.id, u.full_name, u.email
        ORDER BY total_spent DESC");

    // REQ #17 : Product revenue view (aggregate + join)
    $conn->query("CREATE OR REPLACE VIEW product_revenue_view AS
        SELECT
            p.id AS product_id,
            p.sku,
            p.product_name,
            cat.category_name,
            COUNT(oi.id) AS times_sold,
            COALESCE(SUM(oi.quantity), 0) AS units_sold,
            COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS gross_revenue
        FROM products p
        LEFT JOIN categories cat ON cat.id = p.category_id
        LEFT JOIN order_items oi ON oi.product_id = p.id
        LEFT JOIN orders o ON o.id = oi.order_id
            AND o.deleted_at IS NULL
            AND o.status IN ('completed','paid')
        WHERE p.deleted_at IS NULL
        GROUP BY p.id, p.sku, p.product_name, cat.category_name
        ORDER BY gross_revenue DESC");

    // REQ #17 : Monthly branch performance view
    $conn->query("CREATE OR REPLACE VIEW monthly_branch_sales_view AS
        SELECT
            DATE_FORMAT(o.created_at, '%Y-%m') AS month_year,
            o.branch_id,
            b.name AS branch_name,
            COUNT(o.id) AS order_count,
            COALESCE(SUM(o.total_amount), 0) AS total_sales,
            COALESCE(SUM(o.discount), 0) AS total_discounts,
            COALESCE(SUM(o.total_amount) - SUM(o.discount), 0) AS net_sales
        FROM orders o
        JOIN branches b ON b.id = o.branch_id
        WHERE o.deleted_at IS NULL AND o.status IN ('completed','paid')
        GROUP BY DATE_FORMAT(o.created_at, '%Y-%m'), o.branch_id, b.name
        ORDER BY month_year DESC, total_sales DESC");
}

// ── REQ #19 : Stored Procedures & Triggers ────────────────────
function ensure_stored_procedures(mysqli $conn): void {
    // SP: sp_get_branch_sales_summary
    $conn->query("DROP PROCEDURE IF EXISTS `sp_get_branch_sales_summary`");
    $conn->query("
    CREATE PROCEDURE `sp_get_branch_sales_summary`(
        IN p_branch_id INT,
        IN p_date_from DATE,
        IN p_date_to   DATE
    )
    BEGIN
        SELECT
            b.name AS branch_name,
            COUNT(o.id) AS total_orders,
            COALESCE(SUM(o.total_amount), 0) AS total_sales,
            COALESCE(AVG(o.total_amount), 0) AS avg_order,
            COALESCE(SUM(o.discount), 0) AS total_discounts,
            COALESCE(SUM(o.total_amount) - SUM(o.discount), 0) AS net_sales
        FROM orders o
        JOIN branches b ON b.id = o.branch_id
        WHERE o.deleted_at IS NULL
          AND o.status IN ('completed','paid')
          AND (p_branch_id = 0 OR o.branch_id = p_branch_id)
          AND DATE(o.created_at) BETWEEN p_date_from AND p_date_to
        GROUP BY b.id, b.name
        ORDER BY total_sales DESC;
    END");

    // SP: sp_get_top_products
    $conn->query("DROP PROCEDURE IF EXISTS `sp_get_top_products`");
    $conn->query("
    CREATE PROCEDURE `sp_get_top_products`(
        IN p_limit INT,
        IN p_date_from DATE,
        IN p_date_to   DATE
    )
    BEGIN
        SELECT
            p.sku,
            p.product_name,
            cat.category_name,
            COALESCE(SUM(oi.quantity), 0) AS units_sold,
            COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS revenue
        FROM order_items oi
        JOIN orders o  ON o.id  = oi.order_id
        JOIN products p ON p.id = oi.product_id
        LEFT JOIN categories cat ON cat.id = p.category_id
        WHERE o.deleted_at IS NULL
          AND o.status IN ('completed','paid')
          AND DATE(o.created_at) BETWEEN p_date_from AND p_date_to
        GROUP BY p.id, p.sku, p.product_name, cat.category_name
        ORDER BY units_sold DESC
        LIMIT p_limit;
    END");

    // SP: sp_low_stock_alert
    $conn->query("DROP PROCEDURE IF EXISTS `sp_low_stock_alert`");
    $conn->query("
    CREATE PROCEDURE `sp_low_stock_alert`(IN p_branch_id INT)
    BEGIN
        SELECT
            b.name AS branch_name,
            p.sku,
            p.product_name,
            i.qty_on_hand,
            i.reorder_level,
            (i.reorder_level - i.qty_on_hand) AS shortage
        FROM inventory i
        JOIN products p ON p.id = i.product_id
        JOIN branches b ON b.id = i.branch_id
        WHERE p.deleted_at IS NULL
          AND i.qty_on_hand <= i.reorder_level
          AND (p_branch_id = 0 OR i.branch_id = p_branch_id)
        ORDER BY shortage DESC;
    END");
}

function ensure_triggers(mysqli $conn): void {
    // Trigger: auto-set full_name on INSERT into users
    $conn->query("DROP TRIGGER IF EXISTS `trg_users_before_insert`");
    $conn->query("
    CREATE TRIGGER `trg_users_before_insert`
    BEFORE INSERT ON `users`
    FOR EACH ROW
    BEGIN
        IF NEW.full_name = '' OR NEW.full_name IS NULL THEN
            SET NEW.full_name = CONCAT(NEW.first_name, ' ', NEW.last_name);
        END IF;
    END");

    // Trigger: keep full_name in sync on UPDATE
    $conn->query("DROP TRIGGER IF EXISTS `trg_users_before_update`");
    $conn->query("
    CREATE TRIGGER `trg_users_before_update`
    BEFORE UPDATE ON `users`
    FOR EACH ROW
    BEGIN
        IF (NEW.first_name <> OLD.first_name OR NEW.last_name <> OLD.last_name)
           AND (NEW.full_name = OLD.full_name OR NEW.full_name = '') THEN
            SET NEW.full_name = CONCAT(NEW.first_name, ' ', NEW.last_name);
        END IF;
    END");

    // Trigger: auto-log stock movement when inventory qty drops (sale deduction)
    $conn->query("DROP TRIGGER IF EXISTS `trg_inventory_after_update`");
    $conn->query("
    CREATE TRIGGER `trg_inventory_after_update`
    AFTER UPDATE ON `inventory`
    FOR EACH ROW
    BEGIN
        DECLARE diff INT;
        SET diff = NEW.qty_on_hand - OLD.qty_on_hand;
        IF diff <> 0 THEN
            INSERT INTO stock_movements
                (branch_id, variant_id, movement_type, quantity, reference_type, remarks)
            VALUES (
                NEW.branch_id,
                NEW.variant_id,
                IF(diff < 0, 'out', 'in'),
                ABS(diff),
                'trigger',
                IF(diff < 0, 'Auto: stock deducted', 'Auto: stock added')
            );
        END IF;
    END");

    // Trigger: prevent negative stock
    $conn->query("DROP TRIGGER IF EXISTS `trg_inventory_before_update`");
    $conn->query("
    CREATE TRIGGER `trg_inventory_before_update`
    BEFORE UPDATE ON `inventory`
    FOR EACH ROW
    BEGIN
        IF NEW.qty_on_hand < 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Stock cannot go below zero.';
        END IF;
    END");
}

// ── Full schema migration entry point ────────────────────────
// Uses a system_settings flag so heavy migrations only run once per day,
// not on every single page request.
function ensure_schema_migrations(mysqli $conn): void {
    // Check if migrations already ran today
    $flagKey = 'schema_migration_date';
    $today   = date('Y-m-d');

    // system_settings may not exist yet on first boot — use a raw query
    $flagRow = @$conn->query(
        "SELECT setting_value FROM system_settings WHERE setting_key = '{$flagKey}' LIMIT 1"
    );
    if ($flagRow && ($row = $flagRow->fetch_assoc()) && $row['setting_value'] === $today) {
        // Already ran today — skip all migrations
        return;
    }

    // Run all migrations
    ensure_users_full_name_column($conn);
    ensure_customer_settings_schema($conn);
    ensure_soft_delete_columns($conn);
    ensure_login_tracking_columns($conn);
    ensure_login_attempts_table($conn);
    ensure_registration_attempts_table($conn);
    ensure_error_logs_table($conn);
    ensure_cart_schema($conn);
    ensure_suppliers_schema($conn);
    ensure_stock_movements_schema($conn);
    // Product change requests table for admin->super_admin approval workflow
    $conn->query("CREATE TABLE IF NOT EXISTS product_change_requests (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NULL,
        action VARCHAR(60) NOT NULL,
        payload JSON NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        requested_by INT NULL,
        requested_by_role VARCHAR(50) NULL,
        processed_by INT NULL,
        processed_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
        FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_pcr_status (status),
        INDEX idx_pcr_requested_by (requested_by),
        INDEX idx_pcr_created_at (created_at)
    )");

    ensure_column_exists($conn, 'orders', 'sales_source',
        "ALTER TABLE `orders` ADD COLUMN `sales_source` ENUM('online','pos','canvasing') NOT NULL DEFAULT 'online' AFTER `branch_id`");
    ensure_column_exists($conn, 'customization_requests', 'quantity',
        "ALTER TABLE `customization_requests` ADD COLUMN `quantity` INT NOT NULL DEFAULT 1 AFTER `order_id`");
    ensure_column_exists($conn, 'customization_requests', 'image_url',
        "ALTER TABLE `customization_requests` ADD COLUMN `image_url` TEXT NULL AFTER `print_placement`");
    ensure_column_exists($conn, 'customization_requests', 'fabric_type',
        "ALTER TABLE `customization_requests` ADD COLUMN `fabric_type` VARCHAR(80) NULL AFTER `shirt_color`");
    ensure_column_exists($conn, 'customization_requests', 'print_type',
        "ALTER TABLE `customization_requests` ADD COLUMN `print_type` VARCHAR(80) NULL AFTER `fabric_type`");
    ensure_column_exists($conn, 'customization_requests', 'payment_status',
        "ALTER TABLE `customization_requests` ADD COLUMN `payment_status` ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid' AFTER `quoted_price`");
    ensure_column_exists($conn, 'customization_requests', 'down_payment',
        "ALTER TABLE `customization_requests` ADD COLUMN `down_payment` DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER `payment_status`");
    ensure_column_exists($conn, 'customization_requests', 'work_status',
        "ALTER TABLE `customization_requests` ADD COLUMN `work_status` ENUM('pending','in_progress','ready') NOT NULL DEFAULT 'pending' AFTER `target_date`");
    ensure_column_exists($conn, 'order_items', 'selected_size',
        "ALTER TABLE `order_items` ADD COLUMN `selected_size` VARCHAR(32) NULL AFTER `variant_id`");

    // REQ #13 : Audit logs table
    $conn->query("CREATE TABLE IF NOT EXISTS audit_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        branch_id INT NULL,
        action VARCHAR(120) NOT NULL,
        entity VARCHAR(80) NOT NULL DEFAULT 'system',
        entity_id INT NULL,
        details TEXT NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_audit_created_at (created_at),
        INDEX idx_audit_user (user_id),
        INDEX idx_audit_branch (branch_id),
        INDEX idx_audit_action (action),
        INDEX idx_audit_entity (entity),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
    )");

    if (!column_exists($conn, 'audit_logs', 'details')) {
        $after = column_exists($conn, 'audit_logs', 'entity_id') ? 'entity_id'
            : (column_exists($conn, 'audit_logs', 'entity') ? 'entity' : 'action');
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `details` TEXT NULL AFTER `{$after}`");
    }

    if (!column_exists($conn, 'audit_logs', 'ip_address')) {
        $after = column_exists($conn, 'audit_logs', 'details') ? 'details'
            : (column_exists($conn, 'audit_logs', 'entity_id') ? 'entity_id'
            : (column_exists($conn, 'audit_logs', 'entity') ? 'entity' : 'action'));
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `ip_address` VARCHAR(45) NULL AFTER `{$after}`");
    }

    // REQ #18 : Views
    ensure_views($conn);

    // REQ #16 : Performance indexes on hot query columns
    $indexDefs = [
        // orders — most-queried table
        ['orders',       'idx_orders_branch_id',        'ALTER TABLE `orders` ADD INDEX `idx_orders_branch_id` (branch_id)'],
        ['orders',       'idx_orders_client_user_id',   'ALTER TABLE `orders` ADD INDEX `idx_orders_client_user_id` (client_user_id)'],
        ['orders',       'idx_orders_status',           'ALTER TABLE `orders` ADD INDEX `idx_orders_status` (status)'],
        ['orders',       'idx_orders_payment_status',   'ALTER TABLE `orders` ADD INDEX `idx_orders_payment_status` (payment_status)'],
        ['orders',       'idx_orders_created_at',       'ALTER TABLE `orders` ADD INDEX `idx_orders_created_at` (created_at)'],
        ['orders',       'idx_orders_deleted_at',       'ALTER TABLE `orders` ADD INDEX `idx_orders_deleted_at` (deleted_at)'],
        // order_items — joined on every order list
        ['order_items',  'idx_oi_order_id',             'ALTER TABLE `order_items` ADD INDEX `idx_oi_order_id` (order_id)'],
        ['order_items',  'idx_oi_product_id',           'ALTER TABLE `order_items` ADD INDEX `idx_oi_product_id` (product_id)'],
        // products
        ['products',     'idx_products_deleted_at',     'ALTER TABLE `products` ADD INDEX `idx_products_deleted_at` (deleted_at)'],
        ['products',     'idx_products_is_active',      'ALTER TABLE `products` ADD INDEX `idx_products_is_active` (is_active)'],
        // users
        ['users',        'idx_users_role',              'ALTER TABLE `users` ADD INDEX `idx_users_role` (role)'],
        ['users',        'idx_users_email',             'ALTER TABLE `users` ADD INDEX `idx_users_email` (email)'],
        ['users',        'idx_users_deleted_at',        'ALTER TABLE `users` ADD INDEX `idx_users_deleted_at` (deleted_at)'],
        // inventory
        ['inventory',    'idx_inv_branch_product',      'ALTER TABLE `inventory` ADD INDEX `idx_inv_branch_product` (branch_id, product_id)'],
    ];
    foreach ($indexDefs as [$table, $indexName, $alterSql]) {
        if (!index_exists($conn, $table, $indexName)) {
            $conn->query($alterSql);
        }
    }

    // REQ #19 : Stored procedures + triggers
    ensure_stored_procedures($conn);
    ensure_triggers($conn);

    // Stamp today's date so we skip migrations for the rest of the day
    $todaySafe = $conn->real_escape_string($today);
    $conn->query(
        "INSERT INTO system_settings (setting_key, setting_value)
         VALUES ('{$flagKey}', '{$todaySafe}')
         ON DUPLICATE KEY UPDATE setting_value = '{$todaySafe}'"
    );
}

// ── REQ #10 : Error logging (parameterized) ───────────────────
function log_error(
    mysqli $conn,
    string $type,
    string $message,
    ?string $file = null,
    ?int $line = null,
    ?int $userId = null,
    string $severity = 'error'
): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $stmt = $conn->prepare(
        "INSERT INTO error_logs
            (error_type, error_message, error_file, error_line, user_id, ip_address, severity)
         VALUES (?,?,?,?,?,?,?)"
    );
    if (!$stmt) return;
    $stmt->bind_param('sssiiss', $type, $message, $file, $line, $userId, $ip, $severity);
    $stmt->execute();
    $stmt->close();
}

// ── REQ #12 : Login rate-limit (parameterized) ────────────────
function check_login_rate_limit(mysqli $conn, string $email, string $ip): array {
    $maxAttempts  = defined('LOGIN_MAX_ATTEMPTS') ? LOGIN_MAX_ATTEMPTS : 3;
    $windowSec    = defined('LOGIN_WINDOW_SEC')   ? LOGIN_WINDOW_SEC   : 300;
    $lockoutSec   = defined('LOGIN_LOCKOUT_SEC')  ? LOGIN_LOCKOUT_SEC  : 300;

    // Check by IP only so all failed attempts from same device are counted
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM login_attempts
         WHERE ip_address = ?
           AND attempted_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
           AND is_success = 0"
    );
    if (!$stmt) return ['allowed' => true, 'message' => ''];
    $stmt->bind_param('si', $ip, $windowSec);
    $stmt->execute();
    $failCount = (int)$stmt->get_result()->fetch_assoc()['cnt'];
    $stmt->close();

    if ($failCount >= $maxAttempts) {
        $stmt2 = $conn->prepare(
            "SELECT GREATEST(0, ? - TIMESTAMPDIFF(SECOND, attempted_at, NOW())) AS remaining_sec
             FROM login_attempts
             WHERE ip_address = ? AND is_success = 0
             ORDER BY attempted_at DESC LIMIT 1"
        );
        $stmt2->bind_param('is', $lockoutSec, $ip);
        $stmt2->execute();
        $row = $stmt2->get_result()->fetch_assoc();
        $stmt2->close();
        if ($row && (int)$row['remaining_sec'] > 0) {
            $remaining = (int)$row['remaining_sec'];
            return ['allowed' => false, 'remaining' => $remaining,
                'message' => "Too many attempts. Please try again in {$remaining} second(s)."];
        }
    }
    return ['allowed' => true, 'message' => ''];
}

// ── Registration rate-limit (separate from login) ─────────────
// Uses a dedicated table so registration spam doesn't interfere with login lockouts.
function ensure_registration_attempts_table(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS registration_attempts (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        ip_address VARCHAR(45) NOT NULL,
        attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_reg_attempts_ip (ip_address),
        INDEX idx_reg_attempts_created_at (attempted_at)
    )");
}

function check_registration_rate_limit(mysqli $conn, string $ip): array {
    // Allow max 5 registration attempts per IP per 10 minutes
    $maxAttempts = 5;
    $windowSec   = 600;
    $lockoutSec  = 600;

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM registration_attempts
         WHERE ip_address = ?
           AND attempted_at > DATE_SUB(NOW(), INTERVAL ? SECOND)"
    );
    if (!$stmt) return ['allowed' => true, 'message' => ''];
    $stmt->bind_param('si', $ip, $windowSec);
    $stmt->execute();
    $count = (int)$stmt->get_result()->fetch_assoc()['cnt'];
    $stmt->close();

    if ($count >= $maxAttempts) {
        $stmt2 = $conn->prepare(
            "SELECT GREATEST(0, ? - TIMESTAMPDIFF(SECOND, attempted_at, NOW())) AS remaining_sec
             FROM registration_attempts
             WHERE ip_address = ?
             ORDER BY attempted_at DESC LIMIT 1"
        );
        $stmt2->bind_param('is', $lockoutSec, $ip);
        $stmt2->execute();
        $row = $stmt2->get_result()->fetch_assoc();
        $stmt2->close();
        $remaining = $row ? (int)$row['remaining_sec'] : $lockoutSec;
        if ($remaining > 0) {
            return ['allowed' => false, 'remaining' => $remaining,
                'message' => "Too many registration attempts. Please try again in {$remaining} second(s)."];
        }
    }
    return ['allowed' => true, 'message' => ''];
}

function record_registration_attempt(mysqli $conn, string $ip): void {
    $stmt = $conn->prepare("INSERT INTO registration_attempts (ip_address) VALUES (?)");
    if ($stmt) {
        $stmt->bind_param('s', $ip);
        $stmt->execute();
        $stmt->close();
    }
}

function record_login_attempt(mysqli $conn, string $email, string $ip, bool $success): void {
    $stmt = $conn->prepare(
        "INSERT INTO login_attempts (email, ip_address, is_success) VALUES (?,?,?)"
    );
    if ($stmt) {
        $s = $success ? 1 : 0;
        $stmt->bind_param('ssi', $email, $ip, $s);
        $stmt->execute();
        $stmt->close();
    }
}

// ── REQ #8 : Soft delete helpers ─────────────────────────────
function soft_delete(mysqli $conn, string $table, int $id): bool {
    $tbl = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $stmt = $conn->prepare("UPDATE `{$tbl}` SET `deleted_at`=NOW() WHERE id=? LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function restore_soft_delete(mysqli $conn, string $table, int $id): bool {
    $tbl = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $stmt = $conn->prepare("UPDATE `{$tbl}` SET `deleted_at`=NULL WHERE id=? LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

// ── Inventory helpers (parameterized – REQ #5) ────────────────
function deduct_inventory_safely(mysqli $conn, int $branchId, int $productId, int $qty): bool {
    if ($branchId <= 0 || $productId <= 0 || $qty <= 0) return false;
    $stmt = $conn->prepare(
        "UPDATE inventory
         SET qty_on_hand = qty_on_hand - ?
         WHERE branch_id = ? AND product_id = ? AND qty_on_hand >= ?"
    );
    if (!$stmt) return false;
    $stmt->bind_param('iiii', $qty, $branchId, $productId, $qty);
    $stmt->execute();
    $ok = $stmt->affected_rows > 0;
    $stmt->close();
    return $ok;
}

function write_stock_movement(
    mysqli $conn,
    int    $branchId,
    int    $productId,
    string $movementType,
    int    $quantity,
    ?string $referenceType = null,
    ?int    $referenceId   = null,
    ?string $remarks       = null,
    ?int    $createdBy     = null
): void {
    if ($branchId <= 0 || $productId <= 0 || $quantity <= 0) return;

    $allowed = ['in','out','adjustment','transfer_in','transfer_out','sale','restock'];
    if (!in_array($movementType, $allowed, true)) $movementType = 'adjustment';

    $variantId = null;
    $vs = $conn->prepare("SELECT variant_id FROM inventory WHERE branch_id=? AND product_id=? LIMIT 1");
    if ($vs) {
        $vs->bind_param('ii', $branchId, $productId);
        $vs->execute();
        $vr = $vs->get_result()->fetch_assoc();
        $variantId = isset($vr['variant_id']) && (int)$vr['variant_id'] > 0 ? (int)$vr['variant_id'] : null;
        $vs->close();
    }

    $stmt = $conn->prepare(
        "INSERT INTO stock_movements
            (branch_id, variant_id, movement_type, quantity, reference_type, reference_id, remarks, created_by)
         VALUES (?,?,?,?,?,?,?,?)"
    );
    if (!$stmt) return;
    $stmt->bind_param('iisisssi', $branchId, $variantId, $movementType, $quantity,
        $referenceType, $referenceId, $remarks, $createdBy);
    $stmt->execute();
    $stmt->close();
}

// ── Run all migrations on every request ──────────────────────
ensure_schema_migrations($conn);
