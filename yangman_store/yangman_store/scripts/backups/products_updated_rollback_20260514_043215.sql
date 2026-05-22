-- Rollback SQL for updated products
START TRANSACTION;
UPDATE products SET sku = 'IMG-CD9BCA', product_name = 'IMG 20260430 091726 137', name = 'IMG 20260430 091726 137', price = '0.00', base_price = '0.00', description = NULL WHERE id = 72;
UPDATE products SET sku = 'IMG-209814', product_name = 'IMG 20260430 091726 095', name = 'IMG 20260430 091726 095', price = '0.00', base_price = '0.00', description = NULL WHERE id = 71;
UPDATE products SET sku = 'IMG-29675A', product_name = 'IMG 20260430 091726 042', name = 'IMG 20260430 091726 042', price = '0.00', base_price = '0.00', description = NULL WHERE id = 70;
UPDATE products SET sku = 'IMG-E026DF', product_name = 'IMG 20260430 091725 885', name = 'IMG 20260430 091725 885', price = '0.00', base_price = '0.00', description = NULL WHERE id = 69;
UPDATE products SET sku = 'IMG-154510', product_name = 'IMG 20260430 091725 760', name = 'IMG 20260430 091725 760', price = '0.00', base_price = '0.00', description = NULL WHERE id = 68;
UPDATE products SET sku = 'IMG-6AD591', product_name = 'IMG 20260430 091725 716', name = 'IMG 20260430 091725 716', price = '0.00', base_price = '0.00', description = NULL WHERE id = 67;
UPDATE products SET sku = 'IMG-38DD46', product_name = 'IMG 20260430 091725 692', name = 'IMG 20260430 091725 692', price = '0.00', base_price = '0.00', description = NULL WHERE id = 66;
UPDATE products SET sku = 'IMG-40BCC1', product_name = 'IMG 20260430 091725 675', name = 'IMG 20260430 091725 675', price = '0.00', base_price = '0.00', description = NULL WHERE id = 65;
UPDATE products SET sku = 'IMG-0679A2', product_name = 'IMG 20260430 091725 578', name = 'IMG 20260430 091725 578', price = '0.00', base_price = '0.00', description = NULL WHERE id = 64;
UPDATE products SET sku = 'IMG-24522B', product_name = 'IMG 20260430 091725 327', name = 'IMG 20260430 091725 327', price = '0.00', base_price = '0.00', description = NULL WHERE id = 63;
COMMIT;
