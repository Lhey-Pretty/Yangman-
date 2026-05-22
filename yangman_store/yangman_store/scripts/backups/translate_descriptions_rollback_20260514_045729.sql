-- Rollback translations to Tagalog
START TRANSACTION;
UPDATE products SET description = 'Yellow, black, at white na polo para sa College of Computer Studies (BSIT) na may circuit board design.' WHERE id = 63;
UPDATE products SET description = 'Teal at white na volleyball jersey set na may \"Site Flying Titans\" na logo at mga wave patterns.' WHERE id = 64;
UPDATE products SET description = 'Basketball jersey na may kulay ng bandila (red, white, blue) at custom name/number printing para sa \"Sang Ete\".' WHERE id = 65;
UPDATE products SET description = 'Professional na polo sa kulay navy, white, at gold para sa mga miyembro ng Sangguniang Bayan.' WHERE id = 66;
UPDATE products SET description = 'Purple at white gradient na polo para sa SK Chairman na may modernong dot at line patterns.' WHERE id = 67;
UPDATE products SET description = 'Dark green na polo para sa SK Chairman ng Barangay Maligaya na may ethnic patterns at SK logo.' WHERE id = 68;
UPDATE products SET description = 'Full sublimation shirt sa kulay red at black para sa 4th anniversary ng Alpha Kappa Rho Bongabong Council.' WHERE id = 69;
UPDATE products SET description = 'Black at white na shirt na tampok ang Triskelion logo at Gloria Municipal Council branding na may geometric patterns.' WHERE id = 70;
UPDATE products SET description = 'White at green gradient na sports jersey na may \"Tag-Ani Cluster 3\" branding at \"You may see me struggle but you will never see me stop\" na quote sa likod.' WHERE id = 71;
UPDATE products SET description = 'Isang black at green na sublimation shirt na may disenyo ng dragon at logo ng Alpha Kappa Rho para sa Labasan Chapter.' WHERE id = 72;
COMMIT;
