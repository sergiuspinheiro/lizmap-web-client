CREATE TABLE IF NOT EXISTS lizmap_participation(
  id serial PRIMARY KEY,
  repository text NOT NULL,
  project text NOT NULL,
  title text NOT NULL,
  intro text NOT NULL,
  categories text NOT NULL,
  privacy text NOT NULL,
  opens date,
  closes date,
  published integer NOT NULL DEFAULT 0,
  created timestamp NOT NULL,
  retention integer,
  private_retention integer,
  notify text,
  notified timestamp
);

CREATE TABLE IF NOT EXISTS lizmap_contribution(
  id serial PRIMARY KEY,
  participation integer NOT NULL REFERENCES lizmap_participation (id) ON DELETE CASCADE,
  lon double precision NOT NULL,
  lat double precision NOT NULL,
  category text NOT NULL,
  text text NOT NULL,
  published_text text,
  answer text,
  status text NOT NULL,
  token text NOT NULL UNIQUE,
  created timestamp NOT NULL,
  moderator text,
  moderated timestamp
);

CREATE INDEX IF NOT EXISTS lizmap_contribution_status_idx ON lizmap_contribution( participation, status );
