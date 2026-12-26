CREATE TABLE IF NOT EXISTS lizmap_story(
  id serial PRIMARY KEY,
  title text NOT NULL,
  author text REFERENCES jlx_user (usr_login) ON UPDATE CASCADE ON DELETE SET NULL,
  published integer NOT NULL DEFAULT 0,
  content text NOT NULL,
  version integer NOT NULL DEFAULT 1,
  updated timestamp NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS lizmap_story_image(
  id text PRIMARY KEY,
  story integer NOT NULL REFERENCES lizmap_story (id) ON DELETE CASCADE,
  mime text NOT NULL,
  content text NOT NULL,
  created timestamp NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS lizmap_story_image_story_idx ON lizmap_story_image( story );
