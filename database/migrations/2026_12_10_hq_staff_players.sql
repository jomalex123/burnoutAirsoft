CREATE TABLE IF NOT EXISTS hq_staff_players (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id INT UNSIGNED NOT NULL,
  full_name VARCHAR(180) NOT NULL,
  weapon_role ENUM('Fusilero', 'Tirador Selecto', 'Apoyo', 'Francotirador', 'Escudo') NOT NULL,
  team ENUM('alpha', 'bravo') NOT NULL,
  PRIMARY KEY (id),
  KEY hq_staff_players_event_index (event_id),
  CONSTRAINT fk_hq_staff_players_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
