START TRANSACTION;
INSERT INTO products (`id`,`category_id`,`sku`,`product_name`,`description`,`base_price`,`is_customizable`,`is_active`,`image_url`,`name`,`size`,`color`,`price`,`created_at`,`deleted_at`) VALUES ('41',NULL,'TSH-005-RED-M','Tee Red Medium',NULL,'0.00','0','1','../uploads/sample-red.png','Red Tee','M','Red','350.00','2026-05-13 15:43:08',NULL);
INSERT INTO products (`id`,`category_id`,`sku`,`product_name`,`description`,`base_price`,`is_customizable`,`is_active`,`image_url`,`name`,`size`,`color`,`price`,`created_at`,`deleted_at`) VALUES ('42',NULL,'POL-004-GRY-XL','Polo Gray XL',NULL,'0.00','0','1','../uploads/sample-polo-gray.png','Polo Shirt','XL','Gray','520.00','2026-05-13 15:43:08',NULL);
ALTER TABLE products AUTO_INCREMENT = 43;
COMMIT;
