-- Rollback SQL for updated products
START TRANSACTION;
UPDATE products SET sku = 'IMG-2A04D4', product_name = 'IMG 20260430 091710 186', name = 'IMG 20260430 091710 186', price = '0.00', base_price = '0.00', description = NULL WHERE id = 61;
UPDATE products SET sku = 'IMG-4420A3', product_name = 'IMG 20260430 091710 043', name = 'IMG 20260430 091710 043', price = '0.00', base_price = '0.00', description = NULL WHERE id = 60;
UPDATE products SET sku = 'IMG-E03799', product_name = 'IMG 20260430 091709 793', name = 'IMG 20260430 091709 793', price = '0.00', base_price = '0.00', description = NULL WHERE id = 58;
UPDATE products SET sku = 'IMG-C3497F', product_name = 'IMG 20260430 091709 717', name = 'IMG 20260430 091709 717', price = '0.00', base_price = '0.00', description = NULL WHERE id = 57;
UPDATE products SET sku = 'IMG-510395', product_name = 'IMG 20260430 091709 490', name = 'IMG 20260430 091709 490', price = '0.00', base_price = '0.00', description = NULL WHERE id = 56;
UPDATE products SET sku = 'IMG-052EF8', product_name = 'IMG 20260430 091709 378', name = 'IMG 20260430 091709 378', price = '0.00', base_price = '0.00', description = NULL WHERE id = 55;
UPDATE products SET sku = 'IMG-445000', product_name = 'IMG 20260430 091709 377', name = 'IMG 20260430 091709 377', price = '0.00', base_price = '0.00', description = NULL WHERE id = 54;
UPDATE products SET sku = 'IMG-AB5E50', product_name = 'IMG 20260430 091709 346', name = 'IMG 20260430 091709 346', price = '0.00', base_price = '0.00', description = NULL WHERE id = 53;
UPDATE products SET sku = 'IMG-010391', product_name = 'IMG 20260430 091704 868', name = 'IMG 20260430 091704 868', price = '0.00', base_price = '0.00', description = NULL WHERE id = 52;
UPDATE products SET sku = 'IMG-922D45', product_name = 'IMG 20260430 091657 725', name = 'IMG 20260430 091657 725', price = '0.00', base_price = '0.00', description = NULL WHERE id = 51;
COMMIT;
