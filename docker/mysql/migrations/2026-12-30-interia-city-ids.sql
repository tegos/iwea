-- Interia served Mainvilliers (France), Had Kourt (Morocco) and Djibo (Burkina Faso)
-- as Odesa, Kharkiv and Dnipro: the city ids in the seed data were wrong.
--
-- For a database created before 2026-12-30. Moves the wrong rows out of `weather`
-- into `weather_interia_wrong_city`, then fixes the ids and names. The rows are
-- picked by the old ids, so running the file again changes nothing.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `weather_interia_wrong_city` LIKE `weather`;

START TRANSACTION;

INSERT INTO `weather_interia_wrong_city`
SELECT w.*
FROM `weather` w
JOIN `site` s ON s.`id` = w.`site_id` AND s.`name` = 'Interia'
JOIN `city` c ON c.`id` = w.`city_id` AND c.`cid_pl` IN (63090, 55837, 51882);

DELETE w
FROM `weather` w
JOIN `site` s ON s.`id` = w.`site_id` AND s.`name` = 'Interia'
JOIN `city` c ON c.`id` = w.`city_id` AND c.`cid_pl` IN (63090, 55837, 51882);

UPDATE `city` SET `cid_pl` = 67579, `name_pl` = 'odesa'   WHERE `cid_pl` = 63090;
UPDATE `city` SET `cid_pl` = 59619, `name_pl` = 'charkow' WHERE `cid_pl` = 55837;
UPDATE `city` SET `cid_pl` = 51893, `name_pl` = 'dniepr'  WHERE `cid_pl` = 51882;

-- Right id, but the site calls the city "lviv" now and the adapter compares names.
UPDATE `city` SET `name_pl` = 'lviv' WHERE `cid_pl` = 60701;

COMMIT;

SELECT `id`, `name`, `name_pl`, `cid_pl` FROM `city` ORDER BY `id`;
SELECT COUNT(*) AS `rows_moved_out` FROM `weather_interia_wrong_city`;
