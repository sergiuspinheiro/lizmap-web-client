CREATE TABLE IF NOT EXISTS lizmap_alert_source(
  id serial PRIMARY KEY,
  repository text NOT NULL,
  project text NOT NULL,
  layer text NOT NULL,
  label text NOT NULL,
  last_run timestamp,
  last_result text
);

CREATE TABLE IF NOT EXISTS lizmap_alert_seen(
  source integer NOT NULL REFERENCES lizmap_alert_source (id) ON DELETE CASCADE,
  feature text NOT NULL,
  PRIMARY KEY (source, feature)
);

CREATE TABLE IF NOT EXISTS lizmap_alert_subscription(
  id serial PRIMARY KEY,
  email text NOT NULL,
  lon double precision NOT NULL,
  lat double precision NOT NULL,
  radius integer NOT NULL,
  sources text NOT NULL,
  locale text NOT NULL,
  token text NOT NULL UNIQUE,
  confirmed integer NOT NULL DEFAULT 0,
  created timestamp NOT NULL,
  expires timestamp NOT NULL,
  pending text,
  reminded integer
);

CREATE INDEX IF NOT EXISTS lizmap_alert_subscription_email_idx ON lizmap_alert_subscription( email );

CREATE TABLE IF NOT EXISTS lizmap_alert_setting(
  name text PRIMARY KEY,
  value text NOT NULL
);
