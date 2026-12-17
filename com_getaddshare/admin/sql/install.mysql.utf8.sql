CREATE TABLE IF NOT EXISTS `#__getaddshare_settings` (
  `id` int unsigned NOT NULL,
  `settings` mediumtext NOT NULL,
  `created` datetime NOT NULL,
  `modified` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__getaddshare_transients` (
  `item_key` varchar(100) NOT NULL,
  `item_value` varchar(255) NOT NULL,
  `expires` bigint unsigned NOT NULL,
  PRIMARY KEY (`item_key`),
  KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
