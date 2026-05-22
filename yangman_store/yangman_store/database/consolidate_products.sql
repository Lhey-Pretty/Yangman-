USE `yangmans_shirt`;

-- Consolidate duplicate products by merging variants and soft-deleting duplicates

-- Classic Tee: Keep 1, merge variants from 2,3,4,5
UPDATE product_variants SET product_id = 1 WHERE product_id IN (2,3,4,5);
UPDATE products SET deleted_at = NOW() WHERE id IN (2,3,4,5);

-- Graphic Tee: Keep 6, merge from 7,8
UPDATE product_variants SET product_id = 6 WHERE product_id IN (7,8);
UPDATE products SET deleted_at = NOW() WHERE id IN (7,8);

-- Oversized Tee: Keep 9, merge from 10,11
UPDATE product_variants SET product_id = 9 WHERE product_id IN (10,11);
UPDATE products SET deleted_at = NOW() WHERE id IN (10,11);

-- V-Neck Tee: Keep 12, merge from 13
UPDATE product_variants SET product_id = 12 WHERE product_id IN (13);
UPDATE products SET deleted_at = NOW() WHERE id IN (13);

-- Polo Shirt: Keep 14, merge from 15,16,17,18
UPDATE product_variants SET product_id = 14 WHERE product_id IN (15,16,17,18);
UPDATE products SET deleted_at = NOW() WHERE id IN (15,16,17,18);

-- Dry-Fit Polo: Keep 19, merge from 20,21,22,23
UPDATE product_variants SET product_id = 19 WHERE product_id IN (20,21,22,23);
UPDATE products SET deleted_at = NOW() WHERE id IN (20,21,22,23);

-- Pullover Hoodie: Keep 24, merge from 25,26
UPDATE product_variants SET product_id = 24 WHERE product_id IN (25,26);
UPDATE products SET deleted_at = NOW() WHERE id IN (25,26);

-- Zip-Up Hoodie: Keep 27, merge from 28,29
UPDATE product_variants SET product_id = 27 WHERE product_id IN (28,29);
UPDATE products SET deleted_at = NOW() WHERE id IN (28,29);

-- Crop Hoodie: Keep 30, merge from 31
UPDATE product_variants SET product_id = 30 WHERE product_id IN (31);
UPDATE products SET deleted_at = NOW() WHERE id IN (31);

-- Bomber Jacket: Keep 32, merge from 33
UPDATE product_variants SET product_id = 32 WHERE product_id IN (33);
UPDATE products SET deleted_at = NOW() WHERE id IN (33);

-- Windbreaker: Keep 34, merge from 35
UPDATE product_variants SET product_id = 34 WHERE product_id IN (35);
UPDATE products SET deleted_at = NOW() WHERE id IN (35);

-- Dad Cap: Keep 37, merge from 38
UPDATE product_variants SET product_id = 37 WHERE product_id IN (38);
UPDATE products SET deleted_at = NOW() WHERE id IN (38);
