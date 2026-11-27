START TRANSACTION;
ALTER TABLE users ADD time_zone character varying(64) NOT NULL DEFAULT 'Europe/Paris';

INSERT INTO "__EFMigrationsHistory" (migration_id, product_version)
VALUES ('20261127220446_UserTimeZone', '10.0.15');

COMMIT;

