DELETE FROM `ac_settings` WHERE `group`= 'klaviyo';
ALTER TABLE `ac_email_templates` DROP COLUMN `klaviyo_template_id`;

DROP TABLE IF EXISTS `ac_klaviyo_catalog_items`;
DROP TABLE IF EXISTS `ac_klaviyo_catalog_categories`;
