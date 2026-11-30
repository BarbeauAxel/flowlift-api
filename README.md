# Flowlift API

Spécifications techniques du back-end de Flowlift. Le comportement fonctionnel est décrit dans
[docs/spec/](docs/spec/README.md), et le contrat HTTP dans [docs/openapi.json](docs/openapi.json), généré depuis le
code.

## Stack

| Élément | Choix |
| --- | --- |
| Langage | PHP 8.4 |
| Framework | Laravel 13 |
| Base de données | PostgreSQL 17 |
| Authentification | Laravel Sanctum (jetons opaques) + refresh tokens maison |
| Images | Intervention Image 3, pilote Imagick (ImageMagick 7) |
| Contrat d'API | OpenAPI 3.1 généré par Scramble (`docs/openapi.json`) ; interface `/docs/api` en local uniquement |
| Tests | Pest, sur PostgreSQL réel ; réponses validées contre le contrat (opis/json-schema) |
| Qualité | Pint, Larastan niveau 9 |
| Serveur de production | FrankenPHP (Caddy + PHP 8.4), mode classique |
| CI | GitHub Actions |

Extensions PHP requises : `pdo_pgsql`, `intl`, `imagick` (avec WebP, JPEG et PNG), `opcache` en production.

## Architecture

```
app/
  Actions/{Fonctionnalité}/        # une classe par cas d'usage (handle()), toute la logique métier
  Http/Controllers/                # contrôleurs fins et finaux : Form Request → Action → Resource
  Http/Requests/{Fonctionnalité}/  # Form Requests (étendent ApiRequest), champs en camelCase
  Http/Resources/                  # forme exacte du JSON (camelCase)
  Http/Middleware/                 # X-Request-Id, en-têtes de sécurité, JSON illisible, taille des corps
  Http/Problems/                   # rendu RFC 9457 de toutes les erreurs
  Models/                          # Eloquent (snake_case en base)
  Policies/                        # droits (visibilité, modification)
  Services/                        # services techniques partagés (stockage, images, likes, volume…)
  Enums/                           # énumérations sérialisées en texte
  Exceptions/                      # NotFound, Conflict, Forbidden, BadRequest, Unauthorized, PayloadTooLarge
  Support/                         # utilitaires (Json, pagination, configuration de production)
```

- **Contrôleur** : aucune logique. Il valide avec une Form Request, appelle une Action et renvoie une Resource.
- **Routes** : à la racine (`/health`, `/auth/…`), sans préfixe `/api`. Toute route exige `auth:sanctum`, sauf
  celles du bloc « anonymes » de `routes/api.php` (vérifié par un test). Une route inconnue répond 401 sans
  jeton, 404 avec.

## API HTTP

- **JSON** : clés en camelCase en entrée comme en sortie, écrites explicitement (aucune conversion
  automatique). Une route qui attend un objet refuse un tableau, un texte ou un nombre (400).
- **Erreurs** : `application/problem+json` (RFC 9457) avec `type`, `title`, `status`, `detail`, `instance`,
  `code`, `requestId`, `traceId`. Un 500 ne donne son détail qu'en local.
- **Validation** : 400 (et non 422), `errors` indexé par chemin (`exercises[0].sets[1].reps`), messages en
  français. Aucune valeur n'est modifiée implicitement (pas de `TrimStrings`). Corps absent → clé `""` ;
  corps non JSON → 415.
- **Pagination** : `page` ≥ 1, `pageSize` de 1 à 100 (défaut 20) → `{ items, page, pageSize, totalCount }`.
- **Dates** : ISO 8601 UTC (`2026-01-15T10:30:00+00:00`). Les notions de jour et de semaine (lundi-dimanche)
  sont calculées dans le fuseau `users.time_zone` via `UserClock::calendar($user)`. Seuls `now()` et `Date`
  (immuables) sont autorisés (test d'architecture).
- **Décimaux** : lus en chaîne exacte, écrits en nombres JSON sous leur forme la plus courte (`80.5`, `1640`).
- **Logs** : texte en local, JSON sur stderr ailleurs. Chaque ligne porte `requestId` et `traceId` ;
  l'identifiant est renvoyé dans l'en-tête `X-Request-Id`.
- **Sécurité** : en-têtes de sécurité sur toute réponse, HSTS en production sur HTTPS, corps limités à 1 Mo
  (`LIMITS_MAX_REQUEST_BODY_BYTES`), envois de fichiers limités à 6 Mo, `/docs` en local uniquement.

## Base de données

- **Schéma** : figé par `docs/sql/schema-csharp.sql` (tables, colonnes, contraintes et index compris), contrôlé
  par `scripts/schema-diff.sh` en CI. Nommage obligatoire : `pk_`, `fk_`, `ix_`, `ck_`.
- **Migrations** : Schema Builder pour les colonnes, `DB::statement` pour ce qu'il ne sait pas exprimer
  (`lower()`, `NULLS NOT DISTINCT`, index descendants, CHECK nommés).
- **Tables propres à Laravel** : `migrations`, `personal_access_tokens`, `cache` et `cache_locks`.
- **Modèles** : UUID v7 générés à la construction, dates en UTC, `DateOnly` pour les dates sans heure, enums en
  texte. Exercices et programmes en suppression logique.
- **Données de référence** : `database/seeders/ReferenceData.php`, identifiants fixes, seed idempotent.
- **Requêtes** : projections sans N+1 (sous-requêtes `json_agg`), compteurs atomiques (`INSERT … ON CONFLICT DO
  NOTHING` puis `± 1` dans la même transaction), volume d'entraînement calculé en SQL.
- **Synchronisation des séances** : écritures limitées au diff, verrou `pg_advisory_xact_lock` pour les envois
  simultanés d'une même nouvelle séance.

## Authentification et droits

- **Jeton d'accès** : Sanctum, opaque, 15 min, rôles en `abilities` (`role:admin`).
- **Refresh token** : table `refresh_tokens`, rotation sous verrou (`SELECT … FOR UPDATE`), détection de vol.
- **Mots de passe** : bcrypt ; les hashes ASP.NET Identity v2/v3 sont vérifiés puis recalculés à la connexion.
- **Google** : `GOOGLE_CLIENT_IDS` (vide : tout refusé).
- **Permissions** : middleware `permission:…` après `auth:sanctum` ; table rôle → permissions en cache 5 min.
- **Rate limiting** : `auth` (10/min par IP) et `username_availability` (60/min), compteurs en base.
- **Visibilité** : un exercice ou un programme invisible répond **404**, jamais 403 (scopes `visibleTo`). La
  modification passe par `ExercisePolicy` et `WorkoutPolicy` (404, puis 403). Libellés : globaux et ceux de
  l'utilisateur (`TagVisibility`).

## Fichiers et images

- **Stockage local** : disque `pictures`, dossier `FLOWLIFT_STORAGE_PATH`, servi sans authentification sous
  `/files` (`Cache-Control: immutable`).
- **Traitement** : JPEG, PNG ou WebP reconnus par signature, 40 Mpx au plus, orientation EXIF appliquée,
  métadonnées supprimées, redimensionnement à 512 px (avatar) ou 1024 px, sortie WebP qualité 80.
- **Suppression** : les fichiers remplacés ou supprimés partent après le commit (`DB::afterCommit`).

## Tâches planifiées

| Tâche | Horaire (UTC) |
| --- | --- |
| Purge des refresh tokens expirés | 03:00 |
| `sanctum:prune-expired --hours=24` | 03:30 |

Exécutées par `php artisan schedule:work`.

## Tests

- **Pest** sur PostgreSQL réel (base `flowlift_test`, remise à zéro entre les tests), jamais SQLite.
- **Concurrence** (`tests/Concurrency`) : processus PHP séparés (`tests/Support/http-worker.php`), données
  validées en base puis supprimées.
- **Bout en bout** : `scripts/e2e-compose.sh` construit l'image de production, démarre
  `docker-compose.prod.yml` sur une base vide et joue `scripts/e2e.sh` en HTTP réel.
- **Contrat** : chaque requête des tests qui passe par une route documentée est vérifiée contre
  `docs/openapi.json` (`tests/Support/Contract.php`) : statut documenté, réponse conforme au schéma en mode strict
  (un champ non déclaré échoue), et pour une requête réussie, paramètres et corps conformes. Un test de tolérance
  (énumération sans tenir compte de la casse) s'en dispense avec `withoutContractRequestChecks()`.
- **CI** : Pint, Larastan, Pest, contrat, parité du schéma et bout en bout, sur `main` et les pull requests.

## Contrat d'API

[docs/openapi.json](docs/openapi.json) (OpenAPI 3.1) décrit l'API réelle ; le front en génère son client.

- **Généré depuis le code** : `php artisan scramble:export`, sans base ni serveur. Scramble découvre les routes ;
  l'attribut `#[ApiOperation]` de chaque méthode de contrôleur et `app/OpenApi/Schemas.php` donnent les formes
  exactes (Scramble ne sait pas inférer les projections SQL). Une route sans attribut fait échouer l'export.
- **Réponses communes** déduites des middlewares (`app/OpenApi/ContractTransformer.php`) : 401 et Bearer
  (`auth:sanctum`), 400, 413 et 415 (corps JSON), 429 (`rate.limit`).
- **CI (job `contract`)** : échoue si l'export ne correspond plus au fichier commité, puis lance les tests de
  contrat (`tests/Feature/Contract`) : chaque paramètre de requête est envoyé sous le nom écrit dans le contrat et
  son effet est vérifié.
- **Après un changement de route, de règle ou de réponse** : mettre à jour l'attribut ou le schéma, relancer
  l'export, commiter `docs/openapi.json`.
- **Historique** : le contrat de la version C# (paramètres en PascalCase) est dans
  [docs/reference/openapi-csharp.json](docs/reference/openapi-csharp.json).

## Développement

Docker Desktop suffit : PostgreSQL 17 et PHP 8.4 (Alpine 3.24, ImageMagick 7) tournent en conteneur. **Toutes les
commandes PHP et Composer passent par le conteneur `php`** (`docker compose run --rm php …`), y compris sous
Windows : aucune installation locale de PHP n'est utilisée.

Nouveau poste, de bout en bout :

```bash
git clone https://github.com/BarbeauAxel/flowlift-api.git
cd flowlift-api
cp .env.example .env
docker compose up -d --wait                           # PostgreSQL (localhost:5433) + Adminer (localhost:8081)
docker compose run --rm php composer install
docker compose run --rm php php artisan key:generate
docker compose run --rm php php artisan migrate       # en local, sème aussi les données de référence
docker compose run --rm php php artisan db:seed       # facultatif : relance le seed (idempotent)
docker compose --profile dev up -d --wait api         # API : http://localhost:8000
curl http://localhost:8000/health                     # Healthy
docker compose run --rm php php artisan test
```

- **Base de test** : `flowlift_test`, créée à la première initialisation du volume PostgreSQL. Sur un volume plus
  ancien : `docker compose exec postgres createdb -U flowlift flowlift_test`.
- **API de développement** : serveur intégré de PHP lancé directement (pas `php artisan serve`, qui ne transmet
  pas les variables d'environnement du conteneur à son processus : `DB_HOST=127.0.0.1` du `.env` reprenait le
  dessus). Les variables `DB_HOST` et `DB_PORT` du compose l'emportent sur le `.env`.
- **Ports de l'hôte** : `FLOWLIFT_DB_PORT`, `FLOWLIFT_ADMINER_PORT`, `FLOWLIFT_API_PORT` (5433, 8081, 8000 par
  défaut), par exemple pour faire tourner deux copies du dépôt.
- **Google** : seul `google/apiclient` est installé (vérification des idTokens), sans `google/apiclient-services`
  (`replace` dans `composer.json`) : plus de script de nettoyage de 38 000 fichiers à l'installation.

| Action | Commande (préfixe `docker compose run --rm php`) |
| --- | --- |
| Tests | `php artisan test` |
| Contrat d'API | `php artisan scramble:export` |
| Style | `vendor/bin/pint --test` |
| Analyse statique | `vendor/bin/phpstan analyse` |
| Parité du schéma | `scripts/schema-diff.sh` |

## Production

### Image (`docker/production/Dockerfile`)

- **FrankenPHP en mode classique**, jamais en mode worker : chaque requête démarre une application neuve, aucun
  état ne passe d'une requête à l'autre.
- **Build multi-étapes** : Composer sans dev, autoload optimisé, `route:cache` et `event:cache`. Le build échoue
  si Imagick n'est pas sur ImageMagick 7 avec WebP, JPEG et PNG.
- **PHP** : OPcache (sans revalidation des fichiers), envois limités à 6 Mo.
- **Entrypoint** : `flowlift:check-production` (refus de démarrer si une variable obligatoire manque), puis
  `config:cache` (au démarrage, pour lire l'environnement du serveur), puis la commande demandée.
- **Exécution** : utilisateur non root (`flowlift`, uid 1000), port 8080, sans en-tête `Server`, healthcheck sur
  `/health`. TLS et nom de domaine relèvent du reverse proxy.
- **Sécurité** : `APP_DEBUG` forcé à `false`, Scramble désactivé.

### Services (`docker-compose.prod.yml`)

| Service | Rôle |
| --- | --- |
| `api` | FrankenPHP, publié sur `127.0.0.1:8080` par défaut (`API_BIND`, `API_PORT`) |
| `scheduler` | même image, `php artisan schedule:work` |
| `postgres` | PostgreSQL 17, volume `flowlift-pgdata`, aucun port publié |

Photos dans le volume `flowlift-files` (`/var/lib/flowlift/files`).

```bash
cp .env.production.example .env.production          # à remplir, jamais commité
P="docker compose -f docker-compose.prod.yml --env-file .env.production"
$P build
$P up -d postgres
$P run --rm api php artisan migrate --force          # jamais au démarrage
$P run --rm api php artisan db:seed --force          # idempotent
$P up -d
```

### Configuration

- Aucun secret dans le dépôt : `.env.example` et `.env.production.example` listent toutes les variables, sans
  valeur secrète.
- **Obligatoires en production** : `APP_KEY`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`,
  `FLOWLIFT_STORAGE_PATH`, et `TRUSTED_PROXIES` si `FORWARDED_HEADERS_ENABLED=true`.
- Liste de référence : section « Configuration et secrets » de
  [docs/spec/00-conventions.md](docs/spec/00-conventions.md).
