CREATE TABLE IF NOT EXISTS todo_reminder_defaults (
  item_id BIGINT NOT NULL,
  minutes_before INTEGER NOT NULL,
  PRIMARY KEY (item_id)
);

CREATE TABLE IF NOT EXISTS todo_template_snapshots (
  template_id BIGINT NOT NULL,
  source_item_id BIGINT NOT NULL,
  minutes_before INTEGER NULL,
  location_json TEXT NULL,
  PRIMARY KEY (template_id)
);
