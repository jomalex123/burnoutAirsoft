ALTER TABLE hq_player_stats
  ADD COLUMN corrected_document VARCHAR(40) DEFAULT NULL,
  ADD COLUMN name_edited TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN adjustments JSON DEFAULT NULL,
  ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN revision INT UNSIGNED NOT NULL DEFAULT 1,
  ADD UNIQUE KEY hq_player_stats_corrected_unique (corrected_document);
