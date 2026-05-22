-- Rollback SQL for updated products
START TRANSACTION;
UPDATE products SET sku = 'IMG-96FEBD', product_name = 'IMG 20260430 091730 722', name = 'IMG 20260430 091730 722', price = '0.00', base_price = '0.00', description = NULL WHERE id = 74;
UPDATE products SET sku = 'IMG-2E9299', product_name = 'IMG 20260430 091730 955', name = 'IMG 20260430 091730 955', price = '0.00', base_price = '0.00', description = NULL WHERE id = 77;
UPDATE products SET sku = 'IMG-05EF6A', product_name = 'IMG 20260430 091730 831', name = 'IMG 20260430 091730 831', price = '0.00', base_price = '0.00', description = NULL WHERE id = 75;
UPDATE products SET sku = 'IMG-3F5CB9', product_name = 'IMG 20260430 091731 412', name = 'IMG 20260430 091731 412', price = '0.00', base_price = '0.00', description = NULL WHERE id = 80;
UPDATE products SET sku = 'IMG-A2D2C9', product_name = 'IMG 20260430 091730 953', name = 'IMG 20260430 091730 953', price = '0.00', base_price = '0.00', description = NULL WHERE id = 76;
UPDATE products SET sku = 'IMG-BBBFF5', product_name = 'IMG 20260430 091730 709', name = 'IMG 20260430 091730 709', price = '0.00', base_price = '0.00', description = NULL WHERE id = 73;
UPDATE products SET sku = 'IMG-7AB5CF', product_name = 'IMG 20260430 091731 033', name = 'IMG 20260430 091731 033', price = '0.00', base_price = '0.00', description = NULL WHERE id = 78;
UPDATE products SET sku = 'IMG-375AAD', product_name = 'IMG 20260430 091731 385', name = 'IMG 20260430 091731 385', price = '0.00', base_price = '0.00', description = NULL WHERE id = 79;
UPDATE products SET sku = 'IMG-ABB3BF', product_name = 'IMG 20260430 091731 583', name = 'IMG 20260430 091731 583', price = '0.00', base_price = '0.00', description = NULL WHERE id = 81;
COMMIT;
