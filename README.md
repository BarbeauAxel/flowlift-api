# Flowlift API

Back-end de Flowlift (suivi de musculation gamifié) : **Laravel 13, PHP 8.4, PostgreSQL 17**.

Cette branche (`laravel`) réécrit la version C# (ASP.NET Core 10), figée sous le tag **`csharp-v1`**. La
référence de la réécriture est le cahier des charges [docs/spec/](docs/spec/README.md) et le contrat
[docs/openapi.json](docs/openapi.json) : la version Laravel doit produire **exactement les mêmes réponses**. En
cas de doute, la spec fait foi ; si elle est muette, le code sous `csharp-v1` tranche.

| Phase | Contenu | État |
| --- | --- | --- |
| L1 | Socle : erreurs RFC 9457, validation, pagination, X-Request-Id, logs, `/health`, `/ping` | ✅ |
| L2 | Tables métier (schéma identique à la version C#), modèles, seed des données de référence | ✅ |
| L3 | Authentification : `/auth/*`, jetons Sanctum + refresh tokens, Google, permissions, rate limiting | ✅ |
| L4 | Profil `/me`, mesures, statistiques, avatar (traitement des images), suppression du compte | ✅ |
| L5 | Bibliothèque d'exercices (visibilité, likes, image), libellés `/tags`, métriques `/metrics` | ✅ |
| L6 | Programmes `/workouts` (lignes, durée estimée, fork, likes, `/workouts/next`), calendrier de l'utilisateur | ✅ |
| L7 | Séances : synchronisation hors ligne, lecture, photo, calendrier, semaine, `last-performance` | ✅ |
| L8a | Image de production (FrankenPHP), `docker-compose.prod.yml`, configuration de production, bout en bout en CI | ✅ |

**Bilan des tests de la version C#** (listes « Cas de test existants » de `docs/spec`) : 268 cas, dont **265
portés**, **3 abandonnés** (`R2FileStorageTests`, pas de R2) et **0 restant**. La suite Laravel compte 562 tests
(Feature et Concurrency), plus le scénario de bout en bout sur l'image de production (`scripts/e2e-compose.sh`).

## Prérequis

- **Docker Desktop** : PostgreSQL 17, et PHP 8.4 dans un conteneur (`docker/php`). Aucune installation locale
  de PHP n'est nécessaire.
- **Sinon** : PHP 8.4 avec `pdo_pgsql`, `intl`, `imagick`, et Composer 2.

## Premier lancement

```bash
docker compose up -d                                   # PostgreSQL (localhost:5433) + Adminer (localhost:8081)
docker compose run --rm php composer install
cp .env.example .env
docker compose run --rm php php artisan key:generate
docker compose run --rm php php artisan migrate         # sème aussi les données de référence (local)
```

- **Base de test** : `flowlift_test` est créée à la première initialisation du volume PostgreSQL. Sur un volume
  existant : `docker compose exec postgres createdb -U flowlift flowlift_test`.
- **Base de développement** : `flowlift` peut contenir les tables de la version C#. `php artisan db:wipe` puis
  `php artisan migrate` repartent d'une base vide.

## Au quotidien

Préfixe : `docker compose run --rm php …` (ou directement avec un PHP 8.4 local).

| Action | Commande |
| --- | --- |
| Lancer l'API | `docker compose --profile dev up -d api` → http://localhost:8000 |
| Tests (PostgreSQL réel) | `php artisan test` |
| Style (Pint) | `vendor/bin/pint` (vérification : `--test`) |
| Analyse statique (Larastan, niveau 9) | `vendor/bin/phpstan analyse` |
| Documentation (local uniquement) | http://localhost:8000/docs/api ; export : `php artisan scramble:export` |
| Santé | `GET /health` → `Healthy` |
| Adminer | http://localhost:8081 (serveur `postgres`, user/mdp/base `flowlift`) |
| Parité du schéma avec la version C# | `scripts/schema-diff.sh` (diff vide attendu) |
| Données de référence | automatiques après `migrate` en local et en test ; production : `php artisan db:seed --force` |

La CI (GitHub Actions) exécute Pint, Larastan et Pest sur PHP 8.4 avec PostgreSQL 17, ainsi que le contrôle de
parité du schéma, sur la branche `laravel` et les pull requests.

## Conventions

### Organisation du code

```
app/
  Actions/{Fonctionnalité}/   # une classe par cas d'usage (handle()), toute la logique métier
  Http/Controllers/           # contrôleurs fins et finaux : valider (Form Request) → Action → Resource
  Http/Requests/{Fonctionnalité}/  # Form Requests (étendent ApiRequest), champs en camelCase
  Http/Resources/             # API Resources : la forme exacte du JSON (camelCase)
  Http/Middleware/            # transverse : X-Request-Id, en-têtes de sécurité, JSON illisible, taille des corps
  Http/Problems/              # rendu RFC 9457 de toutes les erreurs
  Models/                     # Eloquent (snake_case en base)
  Policies/                   # droits (visibilité, modification)
  Services/                   # services techniques partagés (stockage, images…)
  Enums/                      # énumérations (sérialisées en texte)
  Exceptions/                 # exceptions métier (NotFound, Conflict, Forbidden, BadRequest, Unauthorized, PayloadTooLarge)
  Support/                    # utilitaires (Json, pagination)
```

### Règles

- **Contrôleur** : il ne contient aucune logique. Il valide avec une Form Request, appelle une Action et renvoie
  une Resource. Exemple : `PingController::echo`.
- **JSON en camelCase, en entrée comme en sortie** :
  - les Form Requests valident les clés camelCase du JSON ;
  - les Resources écrivent les clés camelCase explicitement ;
  - le snake_case n'existe qu'en base ;
  - aucune conversion automatique.
- **Routes** :
  - à la racine (`/health`, `/auth/…`), sans préfixe `/api` ;
  - **toute route exige `auth:sanctum`**, sauf celles du bloc « anonymes » de `routes/api.php`. Un test échoue
    sinon ;
  - une route inconnue répond 401 sans jeton, 404 avec.
- **Erreurs** :
  - lever une exception de `app/Exceptions` (`throw new ConflictException('Ce pseudo est déjà pris.',
    'username_taken')`), avec des données en plus au besoin : `->with('exercises', $liste)` ;
  - toutes les erreurs sortent en `application/problem+json` (`type`, `title`, `status`, `detail`, `instance`,
    `code`, `requestId`, `traceId`), mises en forme par `ProblemRenderer` ;
  - un 500 ne donne son détail qu'en local.
- **Validation** :
  - 400 (et non 422), `errors` aux chemins de la version C# (`exercises[0].sets[1].reps`) ;
  - messages en français (`lang/fr`) ;
  - aucune valeur n'est modifiée implicitement (pas de `TrimStrings`) : chaque requête normalise ce qu'elle
    doit ;
  - corps absent → clé `""` ; corps non JSON → 415.
- **Pagination** : règles `PageRequest::rules()` (`page` ≥ 1, `pageSize` de 1 à 100, défaut 20), puis
  `Paginator::paginate($query->orderBy(...), $page, $map)` → `{ items, page, pageSize, totalCount }`.
- **Temps** :
  - uniquement `now()` ou `Date` (immuables), jamais `new DateTime()`, `time()` ou `date()` (vérifié par un test
    d'architecture) ;
  - dates JSON en ISO 8601 UTC : `2026-01-15T10:30:00+00:00` ;
  - toute notion de jour ou de semaine passe par `UserClock::calendar($user)` : aujourd'hui, date locale d'un
    instant, bornes UTC d'un jour ou d'une semaine (lundi-dimanche), dans le fuseau `users.time_zone` ;
  - les tests figent l'horloge sur `TestCase::FIXED_NOW` (`travelTo`).
- **Logs** :
  - texte en local ; JSON sur stderr ailleurs (canal `stderr_json`) ;
  - chaque ligne porte `requestId` et `traceId`, l'identifiant étant aussi renvoyé dans l'en-tête `X-Request-Id`.
- **Sécurité HTTP** :
  - en-têtes de sécurité sur toute réponse, HSTS en production sur HTTPS ;
  - corps limités à 1 Mo (`LIMITS_MAX_REQUEST_BODY_BYTES`) ;
  - documentation (`/docs`) en local uniquement.

### Base de données

- **Schéma** : identique à `docs/sql/schema-csharp.sql` (noms des tables, colonnes, contraintes et index compris).
  `scripts/schema-diff.sh` le vérifie, en CI aussi.
  - Le Schema Builder pour les colonnes ; `DB::statement` pour ce qu'il ne sait pas nommer ou exprimer : clés
    primaires `pk_…`, index uniques `ix_…`, CHECK `ck_…`, `lower()`, `NULLS NOT DISTINCT`, index descendant.
  - Toute nouvelle migration doit garder ces conventions de nommage (`pk_`, `fk_`, `ix_`, `ck_`).
  - Tables propres à Laravel : `migrations`, `personal_access_tokens` (Sanctum), `cache` et `cache_locks` (rate
    limiting partagé).
- **Modèles** (`app/Models`) :
  - `Entity` : UUID v7 généré dès la construction (un identifiant fourni est conservé), `created_at` et
    `updated_at` imposés par l'horloge ;
  - toute date est écrite en UTC ; `DateOnly` pour les dates sans heure ;
  - enums en texte aux noms exacts de la version C# (`app/Enums`) ;
  - exercices et programmes en suppression logique ; les relations de l'historique les chargent quand même
    (`withTrashed()`).
- **Données de référence** : `database/seeders/ReferenceData.php`, identifiants fixes (jamais renumérotés).
  Le seed est idempotent : un deuxième passage n'écrit rien, et `deleted_at` n'est jamais modifié.

### Authentification

- **Jeton d'accès** : Sanctum, opaque, 15 min (`expires_at`), rôles en `abilities` (`role:admin`). Écart avec
  le JWT de la version C# : voir [docs/spec/01-auth.md](docs/spec/01-auth.md).
- **Refresh token** : table `refresh_tokens`, rotation sous verrou (`SELECT … FOR UPDATE`), détection de vol
  (`app/Actions/Auth`).
- **Permissions** : `->middleware('permission:exercises.manage_global')` après `auth:sanctum` ;
  `PermissionResolver::allows()` dans une Action (table rôle → permissions en cache 5 min).
- **Rate limiting** : `rate.limit:auth` (10/min par IP) et `rate.limit:username_availability` (60/min), compteurs
  en base. Derrière un reverse proxy : `TRUSTED_PROXIES`.
- **Mots de passe** : bcrypt ; les hashes ASP.NET Identity v2/v3 de la version C# sont vérifiés puis recalculés
  à la connexion.
- **Google** : `GOOGLE_CLIENT_IDS` (vide : tout refusé), vérification via `GoogleTokenVerifier`.
- **Planification** : purge des refresh tokens à 3 h UTC ; en production, lancer `php artisan schedule:work`.

### Visibilité et droits

- **Exercices et programmes** : `Exercise::query()->visibleTo($userId)`, `Workout::query()->visibleTo($userId)`
  (non supprimé ET global, public ou à moi). Invisible : **404**, jamais 403. La modification passe par
  `ExercisePolicy` et `WorkoutPolicy` (`EditableExercise::find`, `EditableWorkout::find` : 404, puis 403).
- **Libellés** : `TagVisibility` (globaux et les miens), partout où un contenu expose ses libellés, dans les
  filtres `tagIds`, et pour poser des libellés (`TagVisibility::resolve`, `invalid_tags`).
- **Projections sans N+1** : libellés, métriques, image et `likedByMe` sont des sous-requêtes `json_agg` de la
  même requête (`ExerciseProjection`).
- **Compteurs** : service `Likes`, jamais de lecture suivie d'une écriture (`INSERT … ON CONFLICT DO NOTHING`,
  puis `likes_count = likes_count ± 1` dans la même transaction).
- **Corps JSON** : une route qui attend un objet refuse un tableau, un texte ou un nombre (400, `ApiRequest`).

### Images et fichiers

- **Stockage local uniquement** (pas de Cloudflare R2) : disque `pictures`, dossier `FLOWLIFT_STORAGE_PATH`
  (défaut `storage/app/files`, à mettre sur un volume persistant), servi sans authentification sous `/files`.
- **Traitement** (`App\Services\Images`) : Intervention Image 3 + Imagick. JPEG, PNG, WebP par signature, 40 Mpx
  au plus, orientation EXIF appliquée, métadonnées supprimées, 512 px (avatar) ou 1024 px, WebP qualité 80.
- **Envoi** : `ImageUploads::save($file, ImageProcessor::AVATAR)` ; les fichiers remplacés ou supprimés partent
  après le commit (`DB::afterCommit`, échec journalisé).
- **Volume d'entraînement** : `App\Services\TrainingVolume`, toujours dans la requête SQL.
- **Décimaux** : lus en chaîne exacte, sortis en nombres JSON avec `Json::number()`.

### Tests

- **Base** : Pest sur PostgreSQL réel, base `flowlift_test` remise à zéro entre les tests, jamais SQLite.
- **Concurrence** (`tests/Concurrency`) :
  - pas de transaction de test : les données sont validées en base, puis supprimées par le test ;
  - les requêtes partent de processus PHP séparés (`tests/Support/http-worker.php`, vrai noyau HTTP), ensemble.
- **Helpers** (`tests/Pest.php`) :
  - `actingAsUser($user = null)` : client authentifié (jeton simulé, avec les rôles de l'utilisateur) ;
  - `newUser($admin = false)` : utilisateur avec un vrai jeton d'accès (`['id', 'username', 'token']`) ;
  - `postExercise()`, `createExercise()`, `getExercise()`, `listExercises()`, `createTag()` : appels de l'API des
    exercices et des libellés ;
  - `api($method, $uri, $data, $accessToken)`, `registerUser()`, `postLogin()`, `postRefresh()` : appels réels de
    l'API d'authentification ;
  - `fakeGoogle()` : vérificateur Google simulé (`->issue(new GoogleIdentity(...))`) ;
  - `countQueries(fn () => …)` : nombre de requêtes SQL, pour les tests anti-N+1 ;
  - `assertProblem($response, $status, $code)` : vérifie un ProblemDetails complet ;
  - `assertViolates(fn () => …, $sqlState, $contrainte)` : vérifie la contrainte PostgreSQL violée.
- **Correspondance avec la version C#** : chaque test porté indique en commentaire le nom de sa méthode C#
  (voir la liste en fin de chaque fichier de `docs/spec`).

## Configuration

- **Secrets** : aucun dans le dépôt. `.env.example` liste les variables. En production, les secrets
  (`APP_KEY`, mots de passe, clés) passent par des variables d'environnement.
- **Liste de référence** : la section « Configuration et secrets » de
  [docs/spec/00-conventions.md](docs/spec/00-conventions.md).

## Production

### Image (`docker/production/Dockerfile`)

- **FrankenPHP (Caddy + PHP 8.4) en mode CLASSIQUE, jamais en mode worker (Octane)** : chaque requête démarre une
  application Laravel neuve.
  - Le mode worker garde l'application en mémoire d'une requête à l'autre : tout état mis de côté (singleton,
    propriété statique, instance « scoped ») peut alors fuir vers la requête suivante, donc vers un autre
    utilisateur.
  - C'est exactement le bug du calendrier partagé trouvé en L7, où le fuseau d'un utilisateur servait au suivant.
  - Le gain de performance du worker ne vaut pas ce risque pour cette API.
- **PHP** : PHP 8.4 avec OPcache (fichiers jamais revérifiés : le code de l'image ne change pas), `pdo_pgsql`,
  `intl`, `imagick` avec **ImageMagick 7** (Alpine 3.24, comme la CI et l'image de développement). Envois limités
  à 6 Mo.
- **Build multi-étapes** : dépendances Composer sans dev, autoload optimisé, `route:cache` et `event:cache`.
- **`config:cache` au démarrage, pas au build** : au build, il figerait des variables d'environnement vides et
  ignorerait celles du serveur.
- **Entrypoint** (`flowlift-entrypoint`, pour toute commande, API comme `migrate`) :
  1. `php artisan flowlift:check-production` refuse de démarrer si une variable obligatoire manque, avec un
     message qui les liste toutes ;
  2. `php artisan config:cache` ;
  3. la commande demandée.
- **Exécution** : utilisateur non root (`flowlift`, uid 1000) ; HTTP sur le port 8080 du conteneur, sans en-tête
  `Server` ; healthcheck Docker sur `/health`. TLS et nom de domaine relèvent du reverse proxy placé devant.
- **Sécurité** : `APP_DEBUG` est forcé à `false` en production, et la documentation (`/docs`) n'existe pas hors
  local. Les en-têtes de sécurité et HSTS (HTTPS seulement) sont vérifiés sur l'image par le bout en bout.

### Déploiement (`docker-compose.prod.yml`)

| Service | Rôle |
| --- | --- |
| `api` | FrankenPHP ; port publié sur `127.0.0.1:8080` par défaut (`API_BIND`, `API_PORT`) |
| `scheduler` | même image, `php artisan schedule:work` : purge des refresh tokens (3 h UTC) et `sanctum:prune-expired` (3 h 30 UTC) |
| `postgres` | PostgreSQL 17, volume `flowlift-pgdata`, **aucun port publié** |

Les photos sont dans le volume persistant `flowlift-files` (`FLOWLIFT_STORAGE_PATH=/var/lib/flowlift/files`) :
à sauvegarder avec la base.

```bash
cp .env.production.example .env.production          # remplir APP_KEY, DB_PASSWORD… (jamais commité)
P="docker compose -f docker-compose.prod.yml --env-file .env.production"
$P build
$P up -d postgres
$P run --rm api php artisan migrate --force          # à chaque mise à jour : JAMAIS au démarrage
$P run --rm api php artisan db:seed --force          # données de référence (idempotent)
$P up -d
```

- **Variables** : toutes sont dans `.env.production.example`, sans valeur secrète.
  - Obligatoires : `APP_KEY`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `FLOWLIFT_STORAGE_PATH`.
  - `TRUSTED_PROXIES` devient obligatoire si `FORWARDED_HEADERS_ENABLED=true`.
- **Bout en bout** : `scripts/e2e-compose.sh` (local et CI) construit l'image, démarre le compose de production
  sur une base vide, migre, sème, puis joue `scripts/e2e.sh` en HTTP réel :
  - register, login ;
  - avatar en multipart puis fichier WebP sous `/files` ;
  - séance (création puis renvoi identique), liste, stats ;
  - `/health` et en-têtes de sécurité.
