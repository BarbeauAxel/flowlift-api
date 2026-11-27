START TRANSACTION;
CREATE EXTENSION IF NOT EXISTS unaccent;

CREATE OR REPLACE FUNCTION f_unaccent(text) RETURNS text
LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$;

ALTER TABLE exercises ADD image_picture_id uuid;

CREATE UNIQUE INDEX ix_exercises_image_picture_id ON exercises (image_picture_id);

ALTER TABLE exercises ADD CONSTRAINT fk_exercises_pictures_image_picture_id FOREIGN KEY (image_picture_id) REFERENCES pictures (id) ON DELETE SET NULL;

INSERT INTO "__EFMigrationsHistory" (migration_id, product_version)
VALUES ('20261127210641_ExerciseSearchAndImage', '10.0.15');

COMMIT;

