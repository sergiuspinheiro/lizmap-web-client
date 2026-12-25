CREATE TABLE IF NOT EXISTS lizmap_map_view_share(
  id serial PRIMARY KEY,
  view_id integer NOT NULL REFERENCES lizmap_map_view (id) ON DELETE CASCADE,
  target_type text NOT NULL,
  target text NOT NULL,
  UNIQUE (view_id, target_type, target)
);

CREATE INDEX IF NOT EXISTS lizmap_map_view_share_target_idx ON lizmap_map_view_share( target_type, target );
