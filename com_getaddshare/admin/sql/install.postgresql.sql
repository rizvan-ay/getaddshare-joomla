CREATE TABLE IF NOT EXISTS "#__getaddshare_settings" (
  "id" integer NOT NULL,
  "settings" text NOT NULL,
  "created" timestamp without time zone NOT NULL,
  "modified" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);

CREATE TABLE IF NOT EXISTS "#__getaddshare_transients" (
  "item_key" varchar(100) NOT NULL,
  "item_value" varchar(255) NOT NULL,
  "expires" bigint NOT NULL,
  PRIMARY KEY ("item_key")
);

CREATE INDEX IF NOT EXISTS "#__getaddshare_transients_idx_expires" ON "#__getaddshare_transients" ("expires");
