CREATE TABLE IF NOT EXISTS lizmap_participation(
  id integer PRIMARY KEY AUTOINCREMENT,
  repository text NOT NULL,
  project text NOT NULL,
  title text NOT NULL,
  intro text NOT NULL,
  categories text NOT NULL,
  privacy text NOT NULL,
  opens text,
  closes text,
  published integer NOT NULL DEFAULT 0,
  created text NOT NULL,
  retention integer,
  private_retention integer,
  notify text,
  notified text
);

CREATE TABLE IF NOT EXISTS lizmap_contribution(
  id integer PRIMARY KEY AUTOINCREMENT,
  participation integer NOT NULL,
  lon double precision NOT NULL,
  lat double precision NOT NULL,
  category text NOT NULL,
  text text NOT NULL,
  published_text text,
  answer text,
  status text NOT NULL,
  token text NOT NULL UNIQUE,
  created text NOT NULL,
  moderator text,
  moderated text
);

CREATE INDEX IF NOT EXISTS lizmap_contribution_status_idx ON lizmap_contribution( participation, status );
