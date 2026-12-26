CREATE TABLE IF NOT EXISTS lizmap_story(
  id integer PRIMARY KEY AUTOINCREMENT,
  title text NOT NULL,
  author text,
  published integer NOT NULL DEFAULT 0,
  content text NOT NULL,
  version integer NOT NULL DEFAULT 1,
  updated text NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (author) REFERENCES jlx_user (usr_login)
);

CREATE TABLE IF NOT EXISTS lizmap_story_image(
  id text PRIMARY KEY,
  story integer NOT NULL,
  mime text NOT NULL,
  content text NOT NULL,
  created text NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (story) REFERENCES lizmap_story (id)
);

CREATE INDEX IF NOT EXISTS idx_lizmap_story_image_story ON lizmap_story_image( story );
