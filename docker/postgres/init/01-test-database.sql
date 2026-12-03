-- Runs once, when the postgres volume is first created.
-- `make test` runs the suite against this database, never against `jale`.
CREATE DATABASE jale_test OWNER jale;
