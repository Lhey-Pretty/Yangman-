-- Sample data (password hash placeholder uses SHA2('admin123',256))

INSERT INTO branches (name) VALUES
('Gloria'), ('Socorro'), ('Bongabong'), ('Calapan'), ('Pinamalayan'),
('Mansalay'), ('Puerto Galera'), ('Bansud'), ('Bulalacao'), ('Romblon'), ('Roxas');

INSERT INTO users (branch_id, full_name, email, password_hash, role, status) VALUES
(NULL, 'System Admin', 'admin@yangman.local', SHA2('admin123',256), 'admin', 'active'),
(1, 'Staff One', 'staff@yangman.local', SHA2('admin123',256), 'staff', 'active'),
(1, 'Cashier One', 'cashier@yangman.local', SHA2('admin123',256), 'cashier', 'active'),
(NULL, 'Customer One', 'customer@yangman.local', SHA2('admin123',256), 'customer', 'active');

INSERT INTO products (sku, name, shirt_type, fabric_type, printing_method, size, color, price) VALUES
('TSH-001-S-BLK', 'Basic Tee', 'Regular Fit', 'Cotton', 'Screen Printing', 'S', 'Black', 350.00),
('TSH-001-M-WHT', 'Basic Tee', 'Oversized', 'Cotton Blend', 'Screen Printing', 'M', 'White', 350.00),
('POL-010-L-NVY', 'Polo Shirt', 'Regular Fit', 'Polyester', 'Sublimation', 'L', 'Navy', 520.00);

INSERT INTO inventory (branch_id, product_id, quantity, reorder_level) VALUES
(1, 1, 60, 10),
(1, 2, 50, 10),
(1, 3, 40, 8),
(2, 1, 25, 10);

INSERT INTO custom_orders (customer_id, branch_id, description, image_url, shirt_type, fabric_type, printing_method, status, quoted_price, target_date) VALUES
(4, 1, 'Family reunion shirt, maroon base, white print', 'uploads/sample-design-1.png', 'Oversized', 'Cotton Blend', 'Screen Printing', 'Pending', 1200.00, '2026-04-28'),
(4, 1, 'Basketball jersey set with numbers', 'uploads/sample-design-2.png', 'Regular Fit', 'Polyester', 'Sublimation', 'In Progress', 2800.00, '2026-05-03');

INSERT INTO restock_requests (branch_id, product_id, requested_by, requested_qty, status, admin_note) VALUES
(1, 1, 2, 20, 'Pending', 'Triggered by low stock alert'),
(1, 3, 2, 15, 'Approved', 'Approved for replenishment');

INSERT INTO audit_logs (user_id, action, entity, entity_id, details) VALUES
(1, 'CREATE_PRODUCT', 'products', 1, JSON_OBJECT('sku', 'TSH-001-S-BLK')),
(2, 'UPDATE_INVENTORY', 'inventory', 1, JSON_OBJECT('quantity', 60)),
(3, 'POS_SALE_CREATE', 'sales', NULL, JSON_OBJECT('note', 'seed sample action'));
