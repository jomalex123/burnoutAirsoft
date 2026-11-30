ALTER TABLE hq_missions
  ADD COLUMN map_revealed TINYINT(1) NOT NULL DEFAULT 0 AFTER sort_order;
