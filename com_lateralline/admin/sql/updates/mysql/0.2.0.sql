CREATE TABLE IF NOT EXISTS `#__lateralline_layouts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `aquarium_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `layout` text NOT NULL,
  `modified` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_aquarium_user` (`aquarium_id`,`user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
