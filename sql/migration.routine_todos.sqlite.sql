CREATE TABLE IF NOT EXISTS routine_todo_templates (
  routine_id INTEGER PRIMARY KEY REFERENCES routines(id) ON DELETE CASCADE,
  effective_from TEXT NOT NULL,
  is_indefinite INTEGER NOT NULL DEFAULT 0,
  importance TEXT NOT NULL DEFAULT 'D',
  start_index INTEGER NULL,
  end_index INTEGER NULL
);

CREATE TABLE IF NOT EXISTS routine_todo_occurrences (
  routine_id INTEGER NOT NULL REFERENCES routines(id) ON DELETE CASCADE,
  occurrence_date TEXT NOT NULL,
  item_id INTEGER NOT NULL UNIQUE REFERENCES daily_plan_items(id) ON DELETE CASCADE,
  PRIMARY KEY (routine_id, occurrence_date)
);
