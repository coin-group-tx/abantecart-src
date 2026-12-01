ALTER TABLE `ac_email_templates` ADD COLUMN `klaviyo_template_id` varchar(255) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `ac_klaviyo_catalog_items`
(
    `product_id` INT(11)    NOT NULL,
    `published`  TINYINT(1) NOT NULL DEFAULT 1,
    `synced_at`  DATETIME   NOT NULL,
    PRIMARY KEY (`product_id`)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ac_klaviyo_catalog_categories`
(
    `category_id` INT(11)  NOT NULL,
    `synced_at`   DATETIME NOT NULL,
    PRIMARY KEY (`category_id`)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;
