-- =====================================================================
-- Kirb Gebeya: fix mismatched product & category images (2026-12-09)
-- =====================================================================
-- What it does
--   Points the wrong product/category pictures at matching (free-licence)
--   Unsplash photos by setting uploads.external_link, which get_image()
--   uses before any local file. Two "Tea" products with no picture get a
--   new upload row.
--
-- Safety
--   * Every change is keyed by product/category SLUG (or upload name), not by
--     id, so it is safe if live ids differ from local. Rows that don't exist
--     on live are simply not touched (0 rows affected).
--   * The Tea inserts only happen if that product currently has NO image.
--   * Step 1 snapshots the uploads table so you can roll back (see bottom).
--   * Re-running the file is harmless (it sets the same values again; the
--     backup table is only created once).
--
-- How to run (phpMyAdmin > your DB > Import, or the mysql CLI), then clear
-- the app cache so cached product/category lists pick up the new images:
--     php artisan cache:clear
-- =====================================================================

-- ---------------------------------------------------------------------
-- Step 0 (optional preview): see what will change BEFORE running.
-- ---------------------------------------------------------------------
-- SELECT p.slug, p.thumbnail_img, u.id AS upload_id, u.external_link
--   FROM products p LEFT JOIN uploads u ON u.id = p.thumbnail_img
--  WHERE p.slug IN ('fresh-halal-beef-prime-cuts-1kg','medina-ajwa-premium-dates-500g',
--                   'turkish-pistachio-baklava-box-750g','handwoven-velvet-prayer-rug-mat',
--                   'honton-smart-wifi-camera','smart-bulb-camera','cleaning-spray','spray',
--                   'nokia-6300-4g-dual-sim-wifi-hotspot-social-apps-google-maps-and-assistant',
--                   'tea','tea-2');
-- SELECT c.slug, c.banner, c.icon, c.cover_image FROM categories c
--  WHERE c.slug IN ('JEWELRY--WATCHES-W3qpu','home-improvement--tools-cwp9i','remedan-products');

-- ---------------------------------------------------------------------
-- Step 1: backup of the uploads table (created once).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `uploads_backup_20261209` AS SELECT * FROM `uploads`;

START TRANSACTION;

-- ---------------------------------------------------------------------
-- Step 2: product thumbnails (by product slug)
-- ---------------------------------------------------------------------
-- Fresh Halal Beef Prime Cuts: record player -> raw steaks
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1690983322025-aab4f95a0269?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'fresh-halal-beef-prime-cuts-1kg';

-- Medina Ajwa Premium Dates: rice cakes -> bowl of dates
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1648288725055-5ba4063355b9?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'medina-ajwa-premium-dates-500g';

-- Turkish Pistachio Baklava Box: cupcakes -> pistachio baklava
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1598110750624-207050c4f28c?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'turkish-pistachio-baklava-box-750g';

-- Handwoven Velvet Prayer Rug / Mat: wedding couple -> prayer mat with beads
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1589725617374-6d1cd65c8014?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'handwoven-velvet-prayer-rug-mat';

-- HONTON Smart WiFi Camera: bank vault door -> indoor WiFi camera with phone
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1713857297379-6fc26e70f581?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'honton-smart-wifi-camera';

-- Smart Bulb Camera: headphones/keyboard -> small indoor camera
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1716380703770-c3dd70781e82?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'smart-bulb-camera';

-- cleaning spray: rubber gloves -> spray bottle & paper towels
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1550963295-019d8a8a61c5?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'cleaning-spray';

-- Spray: rubber gloves -> yellow spray bottle
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1563453392212-326f5e854473?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'spray';

-- Nokia 6300 4G: iPhone -> Nokia keypad phone
UPDATE `uploads` u JOIN `products` p ON p.`thumbnail_img` = u.`id`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1559312379-6eff3ba65888?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE p.`slug` = 'nokia-6300-4g-dual-sim-wifi-hotspot-social-apps-google-maps-and-assistant';

-- ---------------------------------------------------------------------
-- Step 3: the two "Tea" products had no image -> add one (only if still empty)
-- ---------------------------------------------------------------------
SET @kg_admin := (SELECT `id` FROM `users` WHERE `user_type` = 'admin' ORDER BY `id` LIMIT 1);

-- Tea (slug 'tea'): glass of tea
INSERT INTO `uploads` (`file_original_name`, `file_name`, `user_id`, `file_size`, `extension`, `type`, `external_link`, `created_at`, `updated_at`)
SELECT 'prod_tea_glass', 'uploads/all/prod_tea_glass.jpg', @kg_admin, 95000, 'jpg', 'image',
       'https://images.unsplash.com/photo-1715017245474-5533582014a3?w=600&auto=format&fit=crop&q=80', NOW(), NOW()
  FROM `products` WHERE `slug` = 'tea' AND (`thumbnail_img` IS NULL OR `thumbnail_img` = '') LIMIT 1;
SET @kg_new := IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
UPDATE `products` SET `thumbnail_img` = @kg_new, `photos` = @kg_new
 WHERE @kg_new IS NOT NULL AND `slug` = 'tea' AND (`thumbnail_img` IS NULL OR `thumbnail_img` = '');

-- Tea (slug 'tea-2'): loose leaf tea
INSERT INTO `uploads` (`file_original_name`, `file_name`, `user_id`, `file_size`, `extension`, `type`, `external_link`, `created_at`, `updated_at`)
SELECT 'prod_tea_loose_leaf', 'uploads/all/prod_tea_loose_leaf.jpg', @kg_admin, 95000, 'jpg', 'image',
       'https://images.unsplash.com/photo-1563822249366-3efb23b8e0c9?w=600&auto=format&fit=crop&q=80', NOW(), NOW()
  FROM `products` WHERE `slug` = 'tea-2' AND (`thumbnail_img` IS NULL OR `thumbnail_img` = '') LIMIT 1;
SET @kg_new := IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
UPDATE `products` SET `thumbnail_img` = @kg_new, `photos` = @kg_new
 WHERE @kg_new IS NOT NULL AND `slug` = 'tea-2' AND (`thumbnail_img` IS NULL OR `thumbnail_img` = '');

-- ---------------------------------------------------------------------
-- Step 4: category images (by category slug)
-- ---------------------------------------------------------------------
-- JEWELRY & WATCHES: makeup palette -> wristwatches (banner, icon, cover)
UPDATE `uploads` u JOIN `categories` c ON u.`id` IN (c.`banner`, c.`icon`, c.`cover_image`)
   SET u.`external_link` = 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE c.`slug` = 'JEWELRY--WATCHES-W3qpu';

-- HOME IMPROVEMENT & TOOLS: vase -> hammer on a workbench (banner, icon, cover)
UPDATE `uploads` u JOIN `categories` c ON u.`id` IN (c.`banner`, c.`icon`, c.`cover_image`)
   SET u.`external_link` = 'https://images.unsplash.com/photo-1586864387967-d02ef85d93e8?w=600&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE c.`slug` = 'home-improvement--tools-cwp9i';

-- Remedan Products: paper bag -> dates beside a lantern (banner/cover wide, icon small)
UPDATE `uploads` u JOIN `categories` c ON u.`id` IN (c.`banner`, c.`cover_image`)
   SET u.`external_link` = 'https://images.unsplash.com/photo-1648288725063-6b1b7981fa97?w=1400&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE c.`slug` = 'remedan-products';
UPDATE `uploads` u JOIN `categories` c ON u.`id` = c.`icon`
   SET u.`external_link` = 'https://images.unsplash.com/photo-1648288725063-6b1b7981fa97?w=64&auto=format&fit=crop&q=80', u.`updated_at` = NOW()
 WHERE c.`slug` = 'remedan-products' AND c.`icon` NOT IN (c.`banner`, c.`cover_image`);

-- ---------------------------------------------------------------------
-- Step 5: unused halal sub-category uploads (by upload name)
-- ---------------------------------------------------------------------
UPDATE `uploads` SET `external_link` = 'https://images.unsplash.com/photo-1690983322025-aab4f95a0269?w=600&auto=format&fit=crop&q=80', `updated_at` = NOW()
 WHERE `file_original_name` = 'halal_sub_meat';       -- record player -> beef
UPDATE `uploads` SET `external_link` = 'https://images.unsplash.com/photo-1598110750624-207050c4f28c?w=600&auto=format&fit=crop&q=80', `updated_at` = NOW()
 WHERE `file_original_name` = 'halal_sub_sweets';     -- rice cakes -> baklava
UPDATE `uploads` SET `external_link` = 'https://images.unsplash.com/photo-1589725617374-6d1cd65c8014?w=600&auto=format&fit=crop&q=80', `updated_at` = NOW()
 WHERE `file_original_name` = 'halal_sub_lifestyle';  -- wedding -> prayer mat

COMMIT;

-- =====================================================================
-- ROLLBACK (only if needed): restore the old image links from the backup,
-- then remove the two Tea uploads added above.
-- =====================================================================
-- UPDATE `uploads` u JOIN `uploads_backup_20261209` b ON b.`id` = u.`id`
--    SET u.`external_link` = b.`external_link`, u.`updated_at` = b.`updated_at`;
-- UPDATE `products` SET `thumbnail_img` = NULL, `photos` = NULL
--  WHERE `thumbnail_img` IN (SELECT `id` FROM `uploads` WHERE `file_original_name` IN ('prod_tea_glass','prod_tea_loose_leaf'));
-- DELETE FROM `uploads` WHERE `file_original_name` IN ('prod_tea_glass','prod_tea_loose_leaf');
-- When you're happy with the result you can drop the backup:
-- DROP TABLE `uploads_backup_20261209`;
