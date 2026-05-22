-- Rollback SQL for updated products
START TRANSACTION;
UPDATE products SET sku = 'IMG-C0D629', product_name = 'IMG 20260430 091657 713', name = 'IMG 20260430 091657 713', price = '0.00', base_price = '0.00', description = NULL WHERE id = 50;
UPDATE products SET sku = 'IMG-CA79ED', product_name = 'IMG 20260430 091657 630', name = 'IMG 20260430 091657 630', price = '0.00', base_price = '0.00', description = NULL WHERE id = 49;
UPDATE products SET sku = 'IMG-9D04A9', product_name = 'IMG 20260430 091657 413', name = 'IMG 20260430 091657 413', price = '0.00', base_price = '0.00', description = NULL WHERE id = 48;
UPDATE products SET sku = 'IMG-141DBC', product_name = 'IMG 20260430 091657 222', name = 'IMG 20260430 091657 222', price = '0.00', base_price = '0.00', description = NULL WHERE id = 47;
UPDATE products SET sku = 'IMG-055C5A', product_name = 'IMG 20260430 091657 220', name = 'IMG 20260430 091657 220', price = '0.00', base_price = '0.00', description = NULL WHERE id = 46;
UPDATE products SET sku = 'IMG-AF5E06', product_name = 'IMG 20260430 091657 207', name = 'IMG 20260430 091657 207', price = '0.00', base_price = '0.00', description = NULL WHERE id = 45;
UPDATE products SET sku = 'IMG-E20B91', product_name = 'IMG 20260430 091657 171', name = 'IMG 20260430 091657 171', price = '0.00', base_price = '0.00', description = NULL WHERE id = 44;
UPDATE products SET sku = 'IMG-957158', product_name = 'IMG 20260430 091656 758', name = 'IMG 20260430 091656 758', price = '0.00', base_price = '0.00', description = NULL WHERE id = 43;
COMMIT;
