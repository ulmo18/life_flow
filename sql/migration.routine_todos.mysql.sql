CREATE TABLE IF NOT EXISTS routine_todo_templates (
  routine_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  effective_from DATE NOT NULL,
  is_indefinite TINYINT NOT NULL DEFAULT 0,
  importance CHAR(1) NOT NULL DEFAULT 'D',
  start_index SMALLINT NULL,
  end_index SMALLINT NULL,
  FOREIGN KEY (routine_id) REFERENCES routines(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS routine_todo_occurrences (
  routine_id BIGINT UNSIGNED NOT NULL,
  occurrence_date DATE NOT NULL,
  item_id BIGINT UNSIGNED NOT NULL UNIQUE,
  PRIMARY KEY (routine_id, occurrence_date),
  FOREIGN KEY (routine_id) REFERENCES routines(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES daily_plan_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;
