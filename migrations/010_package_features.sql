-- What a package includes, written by the owner: one feature per line. Empty means "show the numbers from WHM".
ALTER TABLE packages
    ADD COLUMN features TEXT NULL AFTER domains;
