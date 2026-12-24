CREATE TABLE IF NOT EXISTS lizmap_map_view_share(
  id integer PRIMARY KEY AUTOINCREMENT,
  view_id integer NOT NULL,
  target_type text NOT NULL,
  target text NOT NULL,
  UNIQUE (view_id, target_type, target),
  FOREIGN KEY (view_id) REFERENCES lizmap_map_view (id)
);

CREATE INDEX IF NOT EXISTS idx_lizmap_map_view_share_target ON lizmap_map_view_share( target_type, target );
