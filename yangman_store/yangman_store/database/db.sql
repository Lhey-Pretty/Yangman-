CREATE DATABASE IF NOT EXISTS `yangmans_shirt`;
USE `yangmans_shirt`;

CREATE TABLE IF NOT EXISTS branches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_code VARCHAR(20) NOT NULL UNIQUE,
  branch_name VARCHAR(120) NOT NULL,
  name VARCHAR(120) NOT NULL,
  address TEXT NULL,
  contact_no VARCHAR(30) NULL,
  deleted_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_branches_code (branch_code),
  INDEX idx_branches_name (name),
  INDEX idx_branches_deleted_at (deleted_at)
);

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NULL,
  role ENUM('super_admin','admin','staff','cashier','client') NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  avatar_url VARCHAR(255) NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('pending','active','inactive') NOT NULL DEFAULT 'active',
  deleted_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL,
  INDEX idx_users_branch (branch_id),
  INDEX idx_users_role (role),
  INDEX idx_users_status (status)
);

CREATE TABLE IF NOT EXISTS clients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  address TEXT NULL,
  notes TEXT NULL,
  preferred_payment ENUM('cash','gcash') NULL,
  default_address_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS client_addresses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  label VARCHAR(80) NULL,
  address_line TEXT NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_client_addresses_user (user_id),
  INDEX idx_client_addresses_default (user_id, is_default)
);

CREATE TABLE IF NOT EXISTS categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(80) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NULL,
  sku VARCHAR(60) NOT NULL UNIQUE,
  product_name VARCHAR(150) NOT NULL,
  description TEXT NULL,
  base_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  is_customizable TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  image_url VARCHAR(255) NOT NULL,
  name VARCHAR(150) NOT NULL,
  size VARCHAR(30) NOT NULL,
  color VARCHAR(30) NOT NULL,
  price DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL DEFAULT NULL,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  INDEX idx_products_category (category_id),
  INDEX idx_products_active (is_active),
  INDEX idx_products_deleted_at (deleted_at)
);

CREATE TABLE IF NOT EXISTS product_variants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  size VARCHAR(30) NOT NULL,
  color VARCHAR(40) NOT NULL,
  extra_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  UNIQUE KEY uq_product_variant (product_id, size, color)
);

CREATE TABLE IF NOT EXISTS inventory (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  qty_on_hand INT NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 10,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_inventory_product (branch_id, product_id),
  UNIQUE KEY uniq_inventory_variant (branch_id, variant_id),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS stock_movements (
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
  INDEX idx_stock_movements_created_at (created_at)
);

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  message VARCHAR(255) NOT NULL,
  status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(40) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  client_id INT NULL,
  client_user_id INT NULL,
  processed_by INT NULL,
  sales_source ENUM('online','pos','canvasing') NOT NULL DEFAULT 'online',
  order_type ENUM('regular','customized') NOT NULL DEFAULT 'regular',
  status ENUM('pending','approved','processing','ready_for_pickup','completed','cancelled') NOT NULL DEFAULT 'pending',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  payment_method ENUM('cash','gcash') NULL,
  payment_status ENUM('unpaid','partial','paid','refunded') NOT NULL DEFAULT 'unpaid',
  gcash_proof_path VARCHAR(500) NULL,
  gcash_proof_uploaded_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL DEFAULT NULL,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT,
  FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
  FOREIGN KEY (client_user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_orders_branch (branch_id),
  INDEX idx_orders_client_user (client_user_id),
  INDEX idx_orders_sales_source (sales_source),
  INDEX idx_orders_status (status)
);

CREATE TABLE IF NOT EXISTS order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  selected_size VARCHAR(32) NULL,
  quantity INT NOT NULL,
  unit_price DECIMAL(12,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
  INDEX idx_order_items_order (order_id)
);

CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  payment_method ENUM('cash','gcash') NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  reference_no VARCHAR(100) NULL,
  payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'paid',
  received_by INT NULL,
  paid_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_payments_order (order_id),
  INDEX idx_payments_status (payment_status)
);

CREATE TABLE IF NOT EXISTS customization_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL UNIQUE,
  quantity INT NOT NULL DEFAULT 1,
  shirt_type VARCHAR(80) NULL,
  shirt_color VARCHAR(40) NULL,
  shirt_size VARCHAR(20) NULL,
  fabric_type VARCHAR(80) NULL,
  print_type VARCHAR(80) NULL,
  print_placement VARCHAR(100) NULL,
  image_url TEXT NULL,
  design_description TEXT NOT NULL,
  quoted_price DECIMAL(12,2) DEFAULT 0,
  payment_status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  down_payment DECIMAL(12,2) NOT NULL DEFAULT 0,
  target_date DATE NULL,
  work_status ENUM('pending','in_progress','ready') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL DEFAULT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS customization_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customization_request_id INT NOT NULL,
  image_url TEXT NOT NULL,
  notes VARCHAR(255) NULL,
  uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (customization_request_id) REFERENCES customization_requests(id) ON DELETE CASCADE,
  INDEX idx_customization_images_request (customization_request_id)
);

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(120) NOT NULL,
  module VARCHAR(80) NOT NULL,
  record_id BIGINT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_created_at (created_at),
  INDEX idx_audit_user (user_id),
  INDEX idx_audit_module (module)
);

CREATE TABLE IF NOT EXISTS landing_page_content (
  id INT AUTO_INCREMENT PRIMARY KEY,
  section_key VARCHAR(80) NOT NULL UNIQUE,
  section_title VARCHAR(255) NOT NULL,
  section_description LONGTEXT NULL,
  image_url VARCHAR(255) NULL,
  button_text VARCHAR(100) NULL,
  button_link VARCHAR(255) NULL,
  display_order INT NOT NULL DEFAULT 0,
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  updated_by INT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(120) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  is_success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts_email (email),
  INDEX idx_login_attempts_ip (ip_address),
  INDEX idx_login_attempts_email_ip (email, ip_address),
  INDEX idx_login_attempts_created_at (attempted_at)
);

CREATE TABLE IF NOT EXISTS error_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  error_type VARCHAR(100) NOT NULL,
  error_message LONGTEXT NOT NULL,
  file_name VARCHAR(255) NULL,
  line_number INT NULL,
  user_id INT NULL,
  ip_address VARCHAR(45) NOT NULL,
  severity ENUM('info','warning','error','critical') NOT NULL DEFAULT 'error',
  resolved TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_error_logs_severity (severity),
  INDEX idx_error_logs_created_at (created_at),
  INDEX idx_error_logs_user (user_id),
  INDEX idx_error_logs_resolved (resolved)
);

CREATE TABLE IF NOT EXISTS system_settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value LONGTEXT NOT NULL,
  setting_type ENUM('string','boolean','number','json') NOT NULL DEFAULT 'string',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- SQL Views for analytics and reporting
CREATE OR REPLACE VIEW sales_summary_view AS
SELECT 
  DATE(o.created_at) as sale_date,
  b.name as branch_name,
  COUNT(DISTINCT o.id) as total_orders,
  COUNT(oi.id) as total_items,
  SUM(o.total_amount) as total_revenue,
  AVG(o.total_amount) as avg_order_value
FROM orders o
JOIN branches b ON o.branch_id = b.id
LEFT JOIN order_items oi ON o.id = oi.order_id
WHERE o.deleted_at IS NULL
GROUP BY DATE(o.created_at), b.id, b.name;

CREATE OR REPLACE VIEW low_stock_view AS
SELECT 
  b.name as branch_name,
  p.sku,
  p.product_name,
  i.qty_on_hand,
  i.reorder_level,
  (i.reorder_level - i.qty_on_hand) as shortage
FROM inventory i
JOIN branches b ON i.branch_id = b.id
JOIN products p ON i.product_id = p.id
WHERE i.qty_on_hand < i.reorder_level
  AND p.deleted_at IS NULL
ORDER BY shortage DESC;

CREATE OR REPLACE VIEW customer_order_summary_view AS
SELECT 
  u.id,
  u.full_name,
  u.email,
  COUNT(DISTINCT o.id) as total_orders,
  SUM(o.total_amount) as total_spent,
  AVG(o.total_amount) as avg_order_value,
  MAX(o.created_at) as last_order_date
FROM users u
LEFT JOIN orders o ON u.id = o.client_user_id AND o.deleted_at IS NULL
WHERE u.role = 'client'
GROUP BY u.id, u.full_name, u.email;

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'GLR-001', 'Gloria', 'Gloria', 'Gloria, Oriental Mindoro', '09170000001'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='GLR-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'SCR-001', 'Socorro', 'Socorro', 'Socorro, Oriental Mindoro', '09170000005'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='SCR-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'BNG-001', 'Bongabong', 'Bongabong', 'Bongabong, Oriental Mindoro', '09170000003'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='BNG-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'CLP-001', 'Calapan', 'Calapan', 'Calapan, Oriental Mindoro', '09170000006'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='CLP-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'PNL-001', 'Pinamalayan', 'Pinamalayan', 'Pinamalayan, Oriental Mindoro', '09170000002'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='PNL-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'MSL-001', 'Mansalay', 'Mansalay', 'Mansalay, Oriental Mindoro', '09170000012'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='MSL-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'PGL-001', 'Puerto Galera', 'Puerto Galera', 'Puerto Galera, Oriental Mindoro', '09170000013'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='PGL-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'BNS-001', 'Bansud', 'Bansud', 'Bansud, Oriental Mindoro', '09170000007'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='BNS-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'BLL-001', 'Bulalacao', 'Bulalacao', 'Bulalacao, Oriental Mindoro', '09170000008'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='BLL-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'RBL-001', 'Romblon', 'Romblon', 'Romblon, Romblon', '09170000014'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='RBL-001');

INSERT INTO branches (branch_code, branch_name, name, address, contact_no)
SELECT 'RXS-001', 'Roxas', 'Roxas', 'Roxas, Oriental Mindoro', '09170000011'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM branches WHERE branch_code='RXS-001');

-- Default admin account for initial login.
INSERT INTO users (branch_id, role, first_name, last_name, full_name, email, password_hash, status)
SELECT NULL, 'super_admin', 'Lhey Ann', 'Pedernal', 'Lhey Ann Pedernal', 'lheyannpedernal@gmail.com', SHA2('@lhey_ann', 256), 'active'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'lheyannpedernal@gmail.com');

-- Create your own admin/staff/cashier/client accounts after setup.

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'system_name', 'Yangman Shirt System', 'string'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='system_name');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'system_logo_url', '', 'string'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='system_logo_url');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'system_address', '', 'string'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='system_address');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'low_stock_threshold', '10', 'number'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='low_stock_threshold');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'enable_cash_payment', 'true', 'boolean'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='enable_cash_payment');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'enable_gcash_payment', 'true', 'boolean'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='enable_gcash_payment');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'gcash_qr_image', 'assets/gcash_qr.jpg', 'string'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='gcash_qr_image');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'gcash_account_name', 'LH*Y A** P.', 'string'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='gcash_account_name');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'gcash_number', '+63 967 935 ••••', 'string'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='gcash_number');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'allow_custom_orders', 'true', 'boolean'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='allow_custom_orders');

INSERT INTO system_settings (setting_key, setting_value, setting_type)
SELECT 'auto_order_status', 'pending', 'string'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM system_settings WHERE setting_key='auto_order_status');

INSERT INTO categories (category_name)
SELECT 'Shirts'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Shirts');

INSERT INTO categories (category_name)
SELECT 'Polo'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Polo');

INSERT INTO categories (category_name)
SELECT 'Hoodies'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Hoodies');

INSERT INTO categories (category_name)
SELECT 'Jackets'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Jackets');

INSERT INTO categories (category_name)
SELECT 'Caps'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE category_name='Caps');

-- ============================================================
--  PRODUCTS (all 39 items using local uploaded images)
-- ============================================================

-- SHIRTS (13 items)
INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-001-BLK-S', 'Classic Tee', 'Classic round-neck tee, soft cotton blend', 350.00, 1, 1, 'uploads/IMG_20260430_091656_758.jpg', 'Classic Tee', 'S', 'Black', 350.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-001-BLK-S');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-002-WHT-M', 'Classic Tee', 'Classic round-neck tee, soft cotton blend', 350.00, 1, 1, 'uploads/IMG_20260430_091657_171.jpg', 'Classic Tee', 'M', 'White', 350.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-002-WHT-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-003-GRY-L', 'Classic Tee', 'Classic round-neck tee, soft cotton blend', 350.00, 1, 1, 'uploads/IMG_20260430_091657_207.jpg', 'Classic Tee', 'L', 'Gray', 350.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-003-GRY-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-004-NVY-XL', 'Classic Tee', 'Classic round-neck tee, soft cotton blend', 350.00, 1, 1, 'uploads/IMG_20260430_091657_220.jpg', 'Classic Tee', 'XL', 'Navy', 350.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-004-NVY-XL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-005-RED-M', 'Classic Tee', 'Classic round-neck tee, soft cotton blend', 350.00, 1, 1, 'uploads/IMG_20260430_091657_222.jpg', 'Classic Tee', 'M', 'Red', 350.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-005-RED-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-006-GRN-L', 'Graphic Tee', 'Printed graphic tee, pre-shrunk fabric', 380.00, 1, 1, 'uploads/IMG_20260430_091657_413.jpg', 'Graphic Tee', 'L', 'Green', 380.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-006-GRN-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-007-BLU-M', 'Graphic Tee', 'Printed graphic tee, pre-shrunk fabric', 380.00, 1, 1, 'uploads/IMG_20260430_091657_630.jpg', 'Graphic Tee', 'M', 'Blue', 380.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-007-BLU-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-008-ORG-S', 'Graphic Tee', 'Printed graphic tee, pre-shrunk fabric', 380.00, 1, 1, 'uploads/IMG_20260430_091657_713.jpg', 'Graphic Tee', 'S', 'Orange', 380.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-008-ORG-S');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-009-YLW-XL', 'Oversized Tee', 'Relaxed oversized fit, drop shoulders', 420.00, 1, 1, 'uploads/IMG_20260430_091657_725.jpg', 'Oversized Tee', 'XL', 'Yellow', 420.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-009-YLW-XL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-010-PNK-L', 'Oversized Tee', 'Relaxed oversized fit, drop shoulders', 420.00, 1, 1, 'uploads/IMG_20260430_091704_868.jpg', 'Oversized Tee', 'L', 'Pink', 420.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-010-PNK-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-011-BLK-XXL', 'Oversized Tee', 'Relaxed oversized fit, drop shoulders', 420.00, 1, 1, 'uploads/IMG_20260430_091709_346.jpg', 'Oversized Tee', 'XXL', 'Black', 420.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-011-BLK-XXL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-012-WHT-S', 'V-Neck Tee', 'Lightweight V-neck, breathable cotton', 360.00, 1, 1, 'uploads/IMG_20260430_091709_377.jpg', 'V-Neck Tee', 'S', 'White', 360.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-012-WHT-S');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'TSH-013-BRN-M', 'V-Neck Tee', 'Lightweight V-neck, breathable cotton', 360.00, 1, 1, 'uploads/IMG_20260430_091709_378.jpg', 'V-Neck Tee', 'M', 'Brown', 360.00
FROM categories c WHERE c.category_name='Shirts' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='TSH-013-BRN-M');

-- POLO (10 items)
INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-001-NVY-S', 'Polo Shirt', 'Classic pique polo, 3-button placket', 520.00, 1, 1, 'uploads/IMG_20260430_091709_490.jpg', 'Polo Shirt', 'S', 'Navy', 520.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-001-NVY-S');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-002-WHT-M', 'Polo Shirt', 'Classic pique polo, 3-button placket', 520.00, 1, 1, 'uploads/IMG_20260430_091709_717.jpg', 'Polo Shirt', 'M', 'White', 520.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-002-WHT-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-003-BLK-L', 'Polo Shirt', 'Classic pique polo, 3-button placket', 520.00, 1, 1, 'uploads/IMG_20260430_091709_793.jpg', 'Polo Shirt', 'L', 'Black', 520.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-003-BLK-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-004-GRY-XL', 'Polo Shirt', 'Classic pique polo, 3-button placket', 520.00, 1, 1, 'uploads/IMG_20260430_091709_916.jpg', 'Polo Shirt', 'XL', 'Gray', 520.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-004-GRY-XL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-005-RED-M', 'Polo Shirt', 'Classic pique polo, 3-button placket', 520.00, 1, 1, 'uploads/IMG_20260430_091710_043.jpg', 'Polo Shirt', 'M', 'Red', 520.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-005-RED-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-006-BLU-S', 'Dry-Fit Polo', 'Moisture-wicking performance polo', 580.00, 1, 1, 'uploads/IMG_20260430_091710_186.jpg', 'Dry-Fit Polo', 'S', 'Blue', 580.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-006-BLU-S');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-007-GRN-L', 'Dry-Fit Polo', 'Moisture-wicking performance polo', 580.00, 1, 1, 'uploads/IMG_20260430_091710_280.jpg', 'Dry-Fit Polo', 'L', 'Green', 580.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-007-GRN-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-008-ORG-M', 'Dry-Fit Polo', 'Moisture-wicking performance polo', 580.00, 1, 1, 'uploads/IMG_20260430_091725_327.jpg', 'Dry-Fit Polo', 'M', 'Orange', 580.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-008-ORG-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-009-YLW-XL', 'Dry-Fit Polo', 'Moisture-wicking performance polo', 580.00, 1, 1, 'uploads/IMG_20260430_091725_578.jpg', 'Dry-Fit Polo', 'XL', 'Yellow', 580.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-009-YLW-XL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'POL-010-BRN-L', 'Dry-Fit Polo', 'Moisture-wicking performance polo', 580.00, 1, 1, 'uploads/IMG_20260430_091725_675.jpg', 'Dry-Fit Polo', 'L', 'Brown', 580.00
FROM categories c WHERE c.category_name='Polo' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='POL-010-BRN-L');

-- HOODIES (8 items)
INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-001-GRY-M', 'Pullover Hoodie', 'Fleece-lined pullover, kangaroo pocket', 780.00, 1, 1, 'uploads/IMG_20260430_091725_692.jpg', 'Pullover Hoodie', 'M', 'Gray', 780.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-001-GRY-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-002-BLK-L', 'Pullover Hoodie', 'Fleece-lined pullover, kangaroo pocket', 780.00, 1, 1, 'uploads/IMG_20260430_091725_716.jpg', 'Pullover Hoodie', 'L', 'Black', 780.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-002-BLK-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-003-NVY-XL', 'Pullover Hoodie', 'Fleece-lined pullover, kangaroo pocket', 780.00, 1, 1, 'uploads/IMG_20260430_091725_760.jpg', 'Pullover Hoodie', 'XL', 'Navy', 780.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-003-NVY-XL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-004-RED-M', 'Zip-Up Hoodie', 'Full-zip hoodie with ribbed cuffs', 850.00, 1, 1, 'uploads/IMG_20260430_091725_885.jpg', 'Zip-Up Hoodie', 'M', 'Red', 850.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-004-RED-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-005-GRN-L', 'Zip-Up Hoodie', 'Full-zip hoodie with ribbed cuffs', 850.00, 1, 1, 'uploads/IMG_20260430_091726_042.jpg', 'Zip-Up Hoodie', 'L', 'Green', 850.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-005-GRN-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-006-WHT-S', 'Zip-Up Hoodie', 'Full-zip hoodie with ribbed cuffs', 850.00, 1, 1, 'uploads/IMG_20260430_091726_095.jpg', 'Zip-Up Hoodie', 'S', 'White', 850.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-006-WHT-S');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-007-BLU-XL', 'Crop Hoodie', 'Cropped fit, perfect for layering', 820.00, 1, 1, 'uploads/IMG_20260430_091726_137.jpg', 'Crop Hoodie', 'XL', 'Blue', 820.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-007-BLU-XL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'HOD-008-PNK-M', 'Crop Hoodie', 'Cropped fit, perfect for layering', 820.00, 1, 1, 'uploads/IMG_20260430_091730_709.jpg', 'Crop Hoodie', 'M', 'Pink', 820.00
FROM categories c WHERE c.category_name='Hoodies' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='HOD-008-PNK-M');

-- JACKETS (5 items)
INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'JKT-001-BLK-M', 'Bomber Jacket', 'Classic bomber, satin lining, ribbed collar', 1200.00, 1, 1, 'uploads/IMG_20260430_091730_722.jpg', 'Bomber Jacket', 'M', 'Black', 1200.00
FROM categories c WHERE c.category_name='Jackets' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='JKT-001-BLK-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'JKT-002-OLV-L', 'Bomber Jacket', 'Classic bomber, satin lining, ribbed collar', 1200.00, 1, 1, 'uploads/IMG_20260430_091730_831.jpg', 'Bomber Jacket', 'L', 'Olive', 1200.00
FROM categories c WHERE c.category_name='Jackets' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='JKT-002-OLV-L');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'JKT-003-NVY-XL', 'Windbreaker', 'Lightweight water-resistant windbreaker', 980.00, 1, 1, 'uploads/IMG_20260430_091730_953.jpg', 'Windbreaker', 'XL', 'Navy', 980.00
FROM categories c WHERE c.category_name='Jackets' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='JKT-003-NVY-XL');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'JKT-004-RED-M', 'Windbreaker', 'Lightweight water-resistant windbreaker', 980.00, 1, 1, 'uploads/IMG_20260430_091730_955.jpg', 'Windbreaker', 'M', 'Red', 980.00
FROM categories c WHERE c.category_name='Jackets' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='JKT-004-RED-M');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'JKT-005-GRY-L', 'Fleece Jacket', 'Anti-pill fleece, full-zip with pockets', 1100.00, 1, 1, 'uploads/IMG_20260430_091731_033.jpg', 'Fleece Jacket', 'L', 'Gray', 1100.00
FROM categories c WHERE c.category_name='Jackets' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='JKT-005-GRY-L');

-- CAPS (3 items)
INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'CAP-001-BLK-OS', 'Dad Cap', '6-panel unstructured cap, adjustable strap', 250.00, 1, 1, 'uploads/IMG_20260430_091731_385.jpg', 'Dad Cap', 'One Size', 'Black', 250.00
FROM categories c WHERE c.category_name='Caps' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='CAP-001-BLK-OS');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'CAP-002-WHT-OS', 'Dad Cap', '6-panel unstructured cap, adjustable strap', 250.00, 1, 1, 'uploads/IMG_20260430_091731_412.jpg', 'Dad Cap', 'One Size', 'White', 250.00
FROM categories c WHERE c.category_name='Caps' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='CAP-002-WHT-OS');

INSERT INTO products (category_id, sku, product_name, description, base_price, is_customizable, is_active, image_url, name, size, color, price)
SELECT c.id, 'CAP-003-NVY-OS', 'Snapback Cap', 'Flat-brim snapback, structured front', 280.00, 1, 1, 'uploads/IMG_20260430_091731_583.jpg', 'Snapback Cap', 'One Size', 'Navy', 280.00
FROM categories c WHERE c.category_name='Caps' AND NOT EXISTS (SELECT 1 FROM products WHERE sku='CAP-003-NVY-OS');

-- ============================================================
--  PRODUCT VARIANTS (one per product)
-- ============================================================
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-001-BLK-S'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-002-WHT-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-003-GRY-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-004-NVY-XL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-005-RED-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-006-GRN-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-007-BLU-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-008-ORG-S'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-009-YLW-XL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-010-PNK-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-011-BLK-XXL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-012-WHT-S'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='TSH-013-BRN-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-001-NVY-S'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-002-WHT-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-003-BLK-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-004-GRY-XL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-005-RED-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-006-BLU-S'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-007-GRN-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-008-ORG-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-009-YLW-XL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='POL-010-BRN-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-001-GRY-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-002-BLK-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-003-NVY-XL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-004-RED-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-005-GRN-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-006-WHT-S'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-007-BLU-XL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='HOD-008-PNK-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='JKT-001-BLK-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='JKT-002-OLV-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='JKT-003-NVY-XL'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='JKT-004-RED-M'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='JKT-005-GRY-L'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='CAP-001-BLK-OS'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='CAP-002-WHT-OS'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);
INSERT INTO product_variants (product_id, size, color, extra_price)
SELECT p.id, p.size, p.color, 0.00 FROM products p WHERE p.sku='CAP-003-NVY-OS'
  AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = p.size AND v.color = p.color);

-- ============================================================
--  INVENTORY — all 39 products seeded for Gloria branch
-- ============================================================
INSERT INTO inventory (branch_id, product_id, variant_id, qty_on_hand, reorder_level)
SELECT b.id, p.id, v.id, FLOOR(20 + RAND()*100), 10
FROM branches b, products p
JOIN product_variants v ON v.product_id = p.id AND v.size = p.size AND v.color = p.color
WHERE b.name = 'Gloria'
  AND NOT EXISTS (SELECT 1 FROM inventory i WHERE i.branch_id = b.id AND i.product_id = p.id);

-- Pinamalayan branch inventory (subset)
INSERT INTO inventory (branch_id, product_id, variant_id, qty_on_hand, reorder_level)
SELECT b.id, p.id, v.id, FLOOR(10 + RAND()*60), 10
FROM branches b, products p
JOIN product_variants v ON v.product_id = p.id AND v.size = p.size AND v.color = p.color
WHERE b.name = 'Pinamalayan'
  AND p.sku IN ('TSH-001-BLK-S','TSH-002-WHT-M','TSH-003-GRY-L','POL-001-NVY-S','POL-002-WHT-M','POL-003-BLK-L','HOD-001-GRY-M','HOD-002-BLK-L','JKT-001-BLK-M','CAP-001-BLK-OS')
  AND NOT EXISTS (SELECT 1 FROM inventory i WHERE i.branch_id = b.id AND i.product_id = p.id);

-- Landing page default content
INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'hero_title', 'Manage sales, stock, and canvasing in one system.', 'This platform supports branch-level inventory, role-based user access, POS-style sales entries, order management, and activity audit logs.', NULL, 'Get Started', 'index.php?force_login=1', 0, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='hero_title');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'features', 'Included Features', 'Dashboard with sales charts|Point of Sale (POS)|Products and inventory|Online/customized orders|Shirt canvasing workflow|Audit trail monitoring', NULL, NULL, NULL, 1, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='features');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'tagline', 'Built for multi-branch operations', '11-branch shirt customization and inventory system', NULL, NULL, NULL, 2, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='tagline');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'stats_branches', '11 Branches', 'Serving all major areas in Oriental Mindoro', NULL, '🏪', NULL, 3, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='stats_branches');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'stats_inventory', 'Live Inventory', 'Check stock levels before you order', NULL, '📦', NULL, 4, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='stats_inventory');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'stats_custom', 'Custom Shirts', 'Submit your design, get a quote fast', NULL, '🎨', NULL, 5, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='stats_custom');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'products', 'Featured Products', 'Explore our available shirt designs and styles.', NULL, 'Browse All Products →', 'shop.php', 6, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='products');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'custom_order', 'Design Your Own Shirt', 'Upload your design, pick colors & sizes, and submit a canvasing request in minutes. We''ll quote you fast.', NULL, 'Start Custom Order →', 'customer_canvasing.php', 7, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='custom_order');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'how_it_works', 'How It Works', 'Simple, fast, and transparent — from selection to delivery.', NULL, NULL, NULL, 8, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='how_it_works');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'how_steps', 'Steps', 'Choose a Shirt::Browse ready-made items or pick a base for your custom design.|Place Your Order::Submit details, preferred size and color, and payment method.|Track & Receive::Get real-time status updates until your order is ready.', NULL, NULL, NULL, 9, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='how_steps');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'branches', 'Our Branches', 'Find us across Oriental Mindoro.', NULL, NULL, NULL, 10, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='branches');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'branch_list', 'Branch List', 'Gloria|Pinamalayan|Bongabong|Naujan|Socorro|Calapan|Bansud|Bulalacao|Baco|Victoria|Roxas', NULL, NULL, NULL, 11, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='branch_list');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'support', 'Need Help?', 'We''re here to assist with orders, customization, and branch inquiries.', NULL, NULL, NULL, 12, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='support');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'support_hours', '⏰ Business Hours', 'Monday to Saturday · 8:00 AM – 6:00 PM', NULL, NULL, NULL, 13, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='support_hours');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'support_contact', '📞 Contact Us', 'Email: support.yangman@gmail.com|Phone: 0917-000-0000', NULL, NULL, NULL, 14, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='support_contact');

INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible)
SELECT 'support_bulk', '🎓 Bulk Orders', 'Schools and events? We offer custom packages. Get in touch!', NULL, NULL, NULL, 15, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM landing_page_content WHERE section_key='support_bulk');

-- ============================================================
--  CUSTOMER SALES DATA (for dashboard testing)
-- ============================================================

INSERT INTO users (branch_id, role, first_name, last_name, full_name, email, password_hash, status)
SELECT NULL, 'client', 'Maria', 'Cruz', 'Maria Cruz', 'maria.cruz@gmail.com', SHA2('maria123', 256), 'active'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'maria.cruz@gmail.com');

INSERT INTO clients (user_id, address, notes, preferred_payment)
SELECT u.id, 'Poblacion, Gloria, Oriental Mindoro', 'Prefers GCash for quick checkout', 'gcash'
FROM users u
WHERE u.email = 'maria.cruz@gmail.com'
  AND NOT EXISTS (SELECT 1 FROM clients c WHERE c.user_id = u.id);

INSERT INTO users (branch_id, role, first_name, last_name, full_name, email, password_hash, status)
SELECT NULL, 'client', 'Jose', 'Reyes', 'Jose Reyes', 'jose.reyes@gmail.com', SHA2('jose123', 256), 'active'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'jose.reyes@gmail.com');

INSERT INTO clients (user_id, address, notes, preferred_payment)
SELECT u.id, 'San Vicente, Pinamalayan, Oriental Mindoro', 'Usually pays in cash on pickup', 'cash'
FROM users u
WHERE u.email = 'jose.reyes@gmail.com'
  AND NOT EXISTS (SELECT 1 FROM clients c WHERE c.user_id = u.id);

INSERT INTO users (branch_id, role, first_name, last_name, full_name, email, password_hash, status)
SELECT NULL, 'client', 'Anna', 'Santos', 'Anna Santos', 'anna.santos@gmail.com', SHA2('anna123', 256), 'active'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'anna.santos@gmail.com');

INSERT INTO clients (user_id, address, notes, preferred_payment)
SELECT u.id, 'Buhisan, Calapan City, Oriental Mindoro', 'Ordered customized shirts before', 'gcash'
FROM users u
WHERE u.email = 'anna.santos@gmail.com'
  AND NOT EXISTS (SELECT 1 FROM clients c WHERE c.user_id = u.id);

INSERT INTO users (branch_id, role, first_name, last_name, full_name, email, password_hash, status)
SELECT NULL, 'client', 'Ruben', 'Mendoza', 'Ruben Mendoza', 'ruben.mendoza@gmail.com', SHA2('ruben123', 256), 'active'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'ruben.mendoza@gmail.com');

INSERT INTO clients (user_id, address, notes, preferred_payment)
SELECT u.id, 'Centro, Bongabong, Oriental Mindoro', 'Prefers branch pickup after work', 'cash'
FROM users u
WHERE u.email = 'ruben.mendoza@gmail.com'
  AND NOT EXISTS (SELECT 1 FROM clients c WHERE c.user_id = u.id);

INSERT INTO orders (order_no, branch_id, client_id, client_user_id, processed_by, sales_source, order_type, status, subtotal, discount, total_amount, payment_method, payment_status, gcash_proof_path, gcash_proof_uploaded_at, created_at)
SELECT 'ORD-20260508-001', b.id, c.id, u.id, NULL, 'online', 'regular', 'completed', 700.00, 0.00, 700.00, 'gcash', 'paid', NULL, NULL, '2026-05-08 09:15:00'
FROM branches b
JOIN users u ON u.email = 'maria.cruz@gmail.com'
JOIN clients c ON c.user_id = u.id
WHERE b.branch_code = 'GLR-001'
  AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.order_no = 'ORD-20260508-001');

INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total)
SELECT o.id, p.id, NULL, NULL, 2, 350.00, 700.00
FROM orders o
JOIN products p ON p.sku = 'TSH-001-BLK-S'
WHERE o.order_no = 'ORD-20260508-001'
  AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id);

INSERT INTO payments (order_id, payment_method, amount, reference_no, payment_status, received_by, paid_at)
SELECT o.id, 'gcash', 700.00, 'GC-20260508-001', 'paid', NULL, '2026-05-08 09:20:00'
FROM orders o
WHERE o.order_no = 'ORD-20260508-001'
  AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id);

INSERT INTO orders (order_no, branch_id, client_id, client_user_id, processed_by, sales_source, order_type, status, subtotal, discount, total_amount, payment_method, payment_status, gcash_proof_path, gcash_proof_uploaded_at, created_at)
SELECT 'ORD-20260507-002', b.id, c.id, u.id, NULL, 'pos', 'regular', 'completed', 870.00, 0.00, 870.00, 'cash', 'paid', NULL, NULL, '2026-05-07 14:20:00'
FROM branches b
JOIN users u ON u.email = 'jose.reyes@gmail.com'
JOIN clients c ON c.user_id = u.id
WHERE b.branch_code = 'PNL-001'
  AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.order_no = 'ORD-20260507-002');

INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total)
SELECT o.id, p.id, NULL, NULL, 1, 520.00, 520.00
FROM orders o
JOIN products p ON p.sku = 'POL-002-WHT-M'
WHERE o.order_no = 'ORD-20260507-002'
  AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id);

INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total)
SELECT o.id, p.id, NULL, NULL, 1, 350.00, 350.00
FROM orders o
JOIN products p ON p.sku = 'TSH-005-RED-M'
WHERE o.order_no = 'ORD-20260507-002'
  AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.product_id = p.id);

INSERT INTO payments (order_id, payment_method, amount, reference_no, payment_status, received_by, paid_at)
SELECT o.id, 'cash', 870.00, 'CASH-20260507-002', 'paid', NULL, '2026-05-07 14:25:00'
FROM orders o
WHERE o.order_no = 'ORD-20260507-002'
  AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id);

INSERT INTO orders (order_no, branch_id, client_id, client_user_id, processed_by, sales_source, order_type, status, subtotal, discount, total_amount, payment_method, payment_status, gcash_proof_path, gcash_proof_uploaded_at, created_at)
SELECT 'ORD-20260505-003', b.id, c.id, u.id, NULL, 'canvasing', 'customized', 'completed', 1140.00, 0.00, 1140.00, 'gcash', 'paid', NULL, NULL, '2026-05-05 11:05:00'
FROM branches b
JOIN users u ON u.email = 'anna.santos@gmail.com'
JOIN clients c ON c.user_id = u.id
WHERE b.branch_code = 'CLP-001'
  AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.order_no = 'ORD-20260505-003');

INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total)
SELECT o.id, p.id, NULL, NULL, 3, 380.00, 1140.00
FROM orders o
JOIN products p ON p.sku = 'TSH-006-GRN-L'
WHERE o.order_no = 'ORD-20260505-003'
  AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id);

INSERT INTO payments (order_id, payment_method, amount, reference_no, payment_status, received_by, paid_at)
SELECT o.id, 'gcash', 1140.00, 'GC-20260505-003', 'paid', NULL, '2026-05-05 11:10:00'
FROM orders o
WHERE o.order_no = 'ORD-20260505-003'
  AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id);

INSERT INTO orders (order_no, branch_id, client_id, client_user_id, processed_by, sales_source, order_type, status, subtotal, discount, total_amount, payment_method, payment_status, gcash_proof_path, gcash_proof_uploaded_at, created_at)
SELECT 'ORD-20260428-004', b.id, c.id, u.id, NULL, 'online', 'regular', 'completed', 1460.00, 0.00, 1460.00, 'cash', 'paid', NULL, NULL, '2026-04-28 16:40:00'
FROM branches b
JOIN users u ON u.email = 'ruben.mendoza@gmail.com'
JOIN clients c ON c.user_id = u.id
WHERE b.branch_code = 'BNG-001'
  AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.order_no = 'ORD-20260428-004');

INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total)
SELECT o.id, p.id, NULL, NULL, 2, 520.00, 1040.00
FROM orders o
JOIN products p ON p.sku = 'POL-004-GRY-XL'
WHERE o.order_no = 'ORD-20260428-004'
  AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.product_id = p.id);

INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total)
SELECT o.id, p.id, NULL, NULL, 1, 420.00, 420.00
FROM orders o
JOIN products p ON p.sku = 'TSH-010-PNK-L'
WHERE o.order_no = 'ORD-20260428-004'
  AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.product_id = p.id);

INSERT INTO payments (order_id, payment_method, amount, reference_no, payment_status, received_by, paid_at)
SELECT o.id, 'cash', 1460.00, 'CASH-20260428-004', 'paid', NULL, '2026-04-28 16:45:00'
FROM orders o
WHERE o.order_no = 'ORD-20260428-004'
  AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id);