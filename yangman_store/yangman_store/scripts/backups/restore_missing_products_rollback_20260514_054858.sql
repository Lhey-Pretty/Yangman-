-- Rollback SQL for restored missing products
START TRANSACTION;
DELETE FROM products WHERE id = 1;
DELETE FROM products WHERE id = 41;
DELETE FROM products WHERE id = 42;
COMMIT;
