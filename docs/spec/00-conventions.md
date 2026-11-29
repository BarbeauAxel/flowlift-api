# 00 — Conventions transversales

## JSON

- **Noms** : champs en camelCase dans les requêtes et les réponses (`accessTokenExpiresAt`, `likedByMe`).
- **Énumérations** : sérialisées en texte, avec le nom C# en PascalCase : `"Weight"`, `"Muscle"`,
  `"Warmup"`, `"Monday"`. Dans un corps JSON, la lecture ne tient pas compte de la casse et accepte aussi
  l'entier.
- **Énumérations en query string** :
  - `scope`, `sort`, `status` sont des paramètres texte, insensibles à la casse (`scope=PUBLIC` accepté) ; une
    valeur inconnue ou numérique répond 400 de validation.
  - `type` de `/me/measurements` et de `/tags` est lié directement à l'énumération : le nom exact
    (`type=Weight`) ou l'entier ; une valeur inconnue (`type=Poids`) répond 400.
- **Dates et heures** (`DateTimeOffset`) : ISO 8601 avec décalage, par exemple `"2026-01-15T10:30:00+00:00"`.
  - **Réponses** : toujours en UTC (`+00:00`).
  - **Entrées** : tout décalage est accepté (`2026-11-27T18:00:00+01:00`) et ramené en UTC avant l'enregistrement.
  - **Query string** : encoder le `+` en `%2B`.
- **Dates seules** (`DateOnly`) : `"2026-01-15"`.
- **Décimaux** : nombres JSON. Ils peuvent porter les zéros de la précision SQL (`80.50`, `1640.000`) : le client
  compare des valeurs numériques.
- **Absence de valeur** : un champ facultatif vaut `null` ; il n'est jamais omis dans les réponses.
- **Champs inconnus** dans un corps : ignorés (ex. `score` dans une séance).

## Identifiants

- **UUID partout**. Les entités ont des Id UUID **v7 générés par l'application, jamais par la base**.
- **Séances** : l'appli fournit elle-même tous les Id (séance, exercices de séance, séries), pour la saisie hors
  ligne.
- **Seed** : les Id sont fixes, au format `00000000-0000-7000-8000-KKKKNNNNNNNN` (KKKK = catégorie).

## Format des erreurs (RFC 9457)

Toute réponse d'erreur (4xx, 5xx) est un `application/problem+json` :

```json
{
  "type": "https://tools.ietf.org/html/rfc9110#section-15.5.10",
  "title": "Conflict",
  "status": 409,
  "detail": "Ce pseudo est déjà pris.",
  "instance": "POST /auth/register",
  "code": "username_taken",
  "requestId": "0HNQCLNUN46UU:00000001",
  "traceId": "00-eb1668f0d97cd8699ccd4defe3107b75-7acca8f23af66243-00"
}
```

- **`type`, `title`** : valeurs standard du statut HTTP (lien RFC 9110, phrase du statut en anglais).
- **`instance`** : `"<MÉTHODE> <chemin>"`, sans la query string.
- **`requestId`** : identique à l'en-tête `X-Request-Id` de la réponse. **`traceId`** : trace W3C.
- **Erreurs métier** : `detail` est un message en français, affichable ; `code` est un identifiant stable en
  snake_case, destiné à l'appli. Certaines ajoutent des extensions (`exercises`, `otherPrivateCount`,
  `exerciseIds`, `sessionExerciseId`, `metricId`) : voir chaque fichier.
- **Erreurs sans corps** (404 de route inconnue, 405, 401 et 403 de l'authentification, 413 de Kestrel) : même
  enveloppe, sans `detail` ni `code`.
- **401 de l'authentification** : ajoute l'en-tête `WWW-Authenticate: Bearer` (avec `error="invalid_token"` si un
  jeton invalide a été fourni).
- **500** : `detail` n'est jamais exposé hors Development (pas de message ni de pile) ; l'exception est
  journalisée.
- **JSON illisible ou paramètre impossible à lier** (GUID invalide, date mal formée, énumération inconnue en
  query) : 400, sans `detail` hors Development.

### Validation (400)

Une requête invalide répond 400 `ValidationProblem` :

```json
{
  "type": "https://tools.ietf.org/html/rfc9110#section-15.5.1",
  "title": "One or more validation errors occurred.",
  "status": 400,
  "errors": {
    "username": ["Le pseudo ne peut contenir que des lettres, des chiffres, « . » et « _ », sans « . » ni « _ » au début ou à la fin."],
    "password": ["'Password' ne doit pas être vide."]
  },
  "instance": "POST /auth/register",
  "requestId": "…",
  "traceId": "…"
}
```

- **Clés de `errors`** : chemin camelCase de la propriété, avec les index (`exercises[2].sets[0].reps`).
- **Messages** : toujours en français, quelle que soit la culture du serveur. Ce sont les messages standard de
  FluentValidation en `fr` (dont le nom de la propriété C#, ex. `'Password'`), ou des messages personnalisés.
  Les tests vérifient la clé de champ, pas le texte exact, sauf « ne doit pas être vide ».
- **Plusieurs erreurs** : un champ peut en porter plusieurs ; tous les champs fautifs sont listés.
- **Corps absent ou `null`** : `errors: { "": ["Le corps de la requête est obligatoire."] }`.
- **Ordre des contrôles** : la validation de forme (400) passe **avant** toute règle métier. Exemple : un mot de
  passe trop court répond 400 même si l'e-mail est déjà pris.

## Pagination

Les listes paginées acceptent `page` (≥ 1, défaut 1) et `pageSize` (1 à 100, défaut 20) ; hors bornes : 400 de
validation. La réponse :

```json
{ "items": [ … ], "page": 1, "pageSize": 20, "totalCount": 57 }
```

- **Coût** : deux requêtes SQL, le total puis la page.
- **Tri** : toujours total, avec une clé de départage par Id, pour que les pages soient stables.
- **Page au-delà de la fin** : `items` vide et `totalCount` correct.

## Authentification et autorisation (résumé)

- **Par défaut, toute route exige un jeton** `Authorization: Bearer <accessToken>` (sinon 401). Routes
  anonymes : `/auth/*`, `/health`, `/ping`, `/ping/echo`, `/files/*` (stockage local) et, en Development
  seulement, `/openapi/v1.json` et `/scalar`.
- **Route inconnue** : 401 sans jeton, 404 avec un jeton valide.
- **Détails** dans [01-auth.md](01-auth.md).

## Rate limiting

- **Limites** : fenêtre fixe d'une minute **par adresse IP**, sans file d'attente :
  - `/auth/*` : 10 requêtes par minute (`RateLimiting:AuthPermitLimit`) ;
  - `/auth/username-available` : 60 par minute (`RateLimiting:UsernameAvailabilityPermitLimit`), avec un
    compteur distinct de celui de `/auth/*`.
- **Dépassement** : 429, ProblemDetails `code: "rate_limited"`, `detail: "Trop de requêtes : réessayez dans une
  minute."`, et en-tête `Retry-After` en secondes.
- **Adresse IP prise en compte** : l'adresse TCP. Derrière un reverse proxy, voir « Reverse proxy » plus bas.
- **Tests** : les limites sont relevées (100 000), sauf dans les tests qui les vérifient.

## `X-Request-Id`

Chaque réponse, y compris d'erreur, porte l'en-tête `X-Request-Id`. C'est l'identifiant de la requête, présent
aussi dans le scope de chaque ligne de log et dans `requestId` des ProblemDetails. L'appli peut le remonter pour
retrouver les logs. Le serveur ne lit jamais un `X-Request-Id` envoyé par le client.

## Logs

- **Hors Development** : console JSON (une ligne par événement, horodatage UTC), avec le `RequestId` dans le
  scope.
- **Development** : console texte.
- **SQL d'EF** : en Information seulement en Development.

## Dates, horloge, fuseau

- **Horloge** : le serveur raisonne en UTC et toute lecture de l'heure passe par une horloge injectable
  (`TimeProvider`), simulée dans les tests (`FixedNow = 2026-01-15T10:30:00Z`).
- **Notion de jour** : toute notion de « jour », « aujourd'hui » ou « semaine » passe par le fuseau IANA de
  l'utilisateur (`users.time_zone`, défaut `Europe/Paris`, voir 02-me.md). Les semaines vont du lundi au
  dimanche.
- **Pas de date locale stockée** : changer de fuseau modifie rétroactivement le calendrier.

## Horodatage d'audit

- **Champs** : chaque entité a `created_at` et `updated_at` (timestamptz), renseignés par l'application à
  l'enregistrement.
- **Création** : les deux reçoivent « maintenant ».
- **Modification** : seul `updated_at` change ; une tentative d'écraser `created_at` est ignorée.
- **Mises à jour en masse** et SQL brut : ils ne sont pas horodatés automatiquement. Les services le font
  explicitement (révocation de tokens, suppression logique en masse).
- **UTC** : toute date enregistrée est ramenée en UTC, champs nullables compris.

## Suppression logique

- **Entités concernées** : `exercises` et `workouts` (`deleted_at`).
- **Effet** : un élément supprimé est invisible partout, sauf dans l'historique qui le référence, où il apparaît
  avec `isDeleted: true` (lignes de programme, séances).
- **Suppression physique** : impossible pour un exercice utilisé (FK `Restrict` depuis les lignes de programme et
  de séance).

## Images (traitement commun)

Toute image envoyée (avatar, image d'exercice, photo de séance) suit la même chaîne :

1. **Envoi** : `multipart/form-data` avec un seul champ fichier, nommé `file`. Champ absent : 400 (liaison
   impossible).
2. **Taille** : au plus **5 Mo** (5 242 880 octets), sinon 413 `file_too_large`. La requête entière est limitée à
   5 Mo + 64 Ko. Au-delà, Kestrel répond 413 sans `code`.
3. **Format** : détecté par les **premiers octets**, jamais par le nom ni par le `Content-Type` annoncé. Seuls
   JPEG (`FF D8 FF`), PNG (`89 50 4E 47 0D 0A 1A 0A`) et WebP (`RIFF????WEBP`) sont acceptés. Sinon : 400
   `unsupported_image_type`, y compris pour un GIF valide ou un texte renommé `.png`.
4. **Décodage** :
   - complet ; un fichier tronqué ou corrompu répond 400 `unsupported_image_type` ;
   - au-delà de 40 000 000 pixels, refus avant décodage (même code).
5. **Orientation** : rotation ou miroir selon l'orientation EXIF (8 cas). L'image produite a l'orientation
   « normale ».
6. **Redimensionnement** : 512 px au plus sur le côté le plus long pour un avatar, 1024 px sinon, avec un
   ré-échantillonnage cubique (Mitchell). Jamais d'agrandissement.
7. **Réencodage** : **WebP qualité 80**, à partir des pixels. Aucune métadonnée du fichier d'origine n'est
   conservée : EXIF, GPS, XMP, profil.
8. **Stockage** : la clé est `aaaa/mm/<uuid v7 sans tirets>.webp` (année et mois UTC de l'envoi). La base
   n'enregistre que cette clé (`pictures.path`) ; l'URL publique est calculée à la lecture.
9. **Échec d'enregistrement en base** : le fichier qui vient d'être stocké est supprimé. Le fichier remplacé
   n'est supprimé qu'après l'enregistrement, et sans erreur pour le client en cas d'échec (l'échec est seulement
   journalisé).

Il n'y a pas d'antiforgery sur ces routes : l'authentification se fait par jeton Bearer, sans cookie.

## Stockage de fichiers

`Storage:Provider` choisit l'implémentation ; le métier ne voit qu'une interface `save` / `delete` / `publicUrl`.

- **`Local`** (défaut, développement, tests, docker compose) :
  - fichiers dans `Storage:LocalPath` (`storage/`, relatif à la racine du contenu) ;
  - un chemin qui sortirait du dossier (`../`) est refusé ;
  - servis en statique et sans authentification sous le chemin de `Storage:PublicBaseUrl` (défaut `/files`,
    l'URL peut être absolue) ;
  - URL publique : `PublicBaseUrl` + `/` + clé.
- **`R2`** (production, Cloudflare R2 via l'API S3) :
  - point d'accès `https://<Storage:R2:AccountId>.r2.cloudflarestorage.com` (ou `Storage:R2:ServiceUrl`) ;
  - adressage par chemin, région `auto`, sommes de contrôle seulement si elles sont exigées, pas d'envoi
    « chunked » ;
  - objets enregistrés avec leur `Content-Type` et `Cache-Control: public, max-age=31536000, immutable` (les
    clés sont uniques, les fichiers immuables) ;
  - URL publique : `Storage:R2:PublicBaseUrl` + `/` + clé ;
  - supprimer un objet absent n'est pas une erreur.

### Version Laravel : stockage local uniquement (écart assumé)

- **Pas de Cloudflare R2** : tout est hébergé sur notre serveur. Le fournisseur `R2` et sa configuration
  (`Storage__R2__*`) n'existent pas dans la version Laravel. Les **3 tests `R2FileStorageTests`** de la version C#
  sont **abandonnés volontairement** (voir la liste en fin de fichier).
- **Disque** : disque Laravel `pictures` (driver `local`), dossier `FLOWLIFT_STORAGE_PATH` (défaut
  `storage/app/files`). À placer sur un volume persistant et sauvegardé en production.
- **URL publique** : `FLOWLIFT_STORAGE_PUBLIC_BASE_URL` (défaut `/files`, relative ou absolue) + `/` + clé.
- **Service** : `GET /files/{clé}` sans authentification (`FileController`), `Content-Type: image/webp`,
  `Cache-Control: public, max-age=31536000, immutable`. Un chemin hors du dossier ou un fichier absent donne 404.
- **Chemins** : toute clé qui sortirait du dossier (chemin absolu, `..` remontant au-dessus de la racine,
  antislash, octet nul) est refusée (`FileStorage::checked`).
- **Images** : Intervention Image 3, pilote Imagick (au lieu de SkiaSharp), mêmes règles. ImageMagick complétant un
  JPEG tronqué au lieu de le refuser, un JPEG est en plus refusé si son marqueur de fin d'image (`FF D9`) ne suit
  pas son dernier segment de données (`FF DA`).
- **Envoi en `PUT`** : PHP ne lit le multipart que pour `POST` ; le corps des `PUT` multipart est lu avec
  `request_parse_body()` (PHP 8.4). `upload_max_filesize` et `post_max_size` sont à 6 Mo.

## Reverse proxy

- **Désactivé par défaut**. `ForwardedHeaders:Enabled=true` fait lire `X-Forwarded-For` et `X-Forwarded-Proto`,
  **uniquement si le pair TCP est un proxy de confiance** : `ForwardedHeaders:KnownProxies` (IP) ou
  `ForwardedHeaders:KnownNetworks` (CIDR). Aucun proxy implicite, pas même le loopback.
- **Nombre de proxys traversés** : `ForwardedHeaders:ForwardLimit`, 1 par défaut.
- **Effet** : le rate limiting et les logs voient la vraie IP du client, et HSTS le vrai schéma.
- **Pair non fiable** : un `X-Forwarded-For` venant d'un pair qui n'est pas un proxy de confiance est ignoré ; il
  ne permet pas de contourner la limite.

## Sécurité HTTP

- **En-têtes** sur toutes les réponses :
  - `X-Content-Type-Options: nosniff` ;
  - `X-Frame-Options: DENY` ;
  - `Referrer-Policy: no-referrer` ;
  - `Permissions-Policy: camera=(), microphone=(), geolocation=()` ;
  - `Cross-Origin-Opener-Policy: same-origin` ;
  - `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, sauf sous `/scalar`.
- **Pas d'en-tête `Server`**.
- **HSTS** en Production : 180 jours, `includeSubDomains`, hors `localhost`.
- **Taille des corps** : 1 Mo au plus (`Limits:MaxRequestBodyBytes`, 413 au-delà), sauf les routes d'image
  (5 Mo + 64 Ko). Formulaires multipart : 5 Mo + 64 Ko.
- **OpenAPI et Scalar** : exposés en Development seulement.

## Santé

- **`GET /health`** (anonyme) : 200 `Healthy` (texte) si la base répond, 503 `Unhealthy` sinon.
- **Docker** : `dotnet Flowlift.Api.dll healthcheck` interroge `http://127.0.0.1:<port>/health` et sort avec le
  code 0 si elle répond 200.

## Démonstration (à supprimer)

Ces routes anonymes servent d'exemple ; la réécriture doit les reproduire tant qu'elles existent.

- **`GET /ping`** → `{ "serverTime": "<maintenant>" }`.
- **`POST /ping/echo`** :
  - corps `{ message, repeat }`, avec `message` non vide (200 caractères au plus) et `repeat` de 1 à 10 ;
  - réponse `{ message, repeat, receivedAt }`.

## Configuration et secrets

- **Aucun secret dans les fichiers `appsettings*.json`** : en développement, `dotnet user-secrets` ; en
  production, des variables d'environnement. La liste complète est dans le README.
- **Production** : l'API **refuse de démarrer** si une variable obligatoire manque. Un seul message les liste
  toutes : « Configuration de production incomplète : l'API ne démarre pas. Variables d'environnement manquantes
  : … ». Sont exigées :
  - `ConnectionStrings__Flowlift` et `Jwt__Key` ;
  - si `Storage__Provider=R2` (défaut de production) : `Storage__R2__AccountId` (ou `ServiceUrl`),
    `BucketName`, `AccessKeyId`, `SecretAccessKey`, `PublicBaseUrl` ;
  - si `ForwardedHeaders__Enabled=true` : au moins un proxy ou un réseau de confiance.
- **Clé JWT** : `Jwt:Key` doit être du base64 valide d'au moins 32 octets (64 recommandés), sinon l'API refuse de
  démarrer, quel que soit l'environnement.
- **Chaîne de connexion facultative à la construction** : les outils qui construisent l'application sans la
  démarrer (migration bundle, génération d'OpenAPI au build) s'en passent.
- **Migrations** : l'API ne migre jamais seule. Un migration bundle (`efbundle --connection "…"`) les applique.
- **Seed** : idempotent, il refuse de tourner si des migrations sont en attente. Il est lancé au démarrage en
  Development et Testing, et par `dotnet Flowlift.Api.dll seed` ailleurs.

### Version Laravel : configuration de production

- **Variables exigées** (`App\Support\ProductionConfiguration`) : `APP_KEY`, `DB_HOST`, `DB_DATABASE`,
  `DB_USERNAME`, `DB_PASSWORD` et `FLOWLIFT_STORAGE_PATH`, qui remplace les réglages R2 (stockage local sur un volume
  persistant). Si `FORWARDED_HEADERS_ENABLED=true` (équivalent de `ForwardedHeaders__Enabled`), `TRUSTED_PROXIES`
  l'est aussi. Une valeur blanche compte comme absente.
- **Refus de démarrer** : même message qu'en C# (« Configuration de production incomplète : l'API ne démarre pas.
  Variables d'environnement manquantes : … »).
  - `php artisan flowlift:check-production`, lancé par l'entrypoint de l'image avant toute commande, sort avec le
    code 1 : le conteneur ne démarre pas.
  - En filet de sécurité, aucune requête HTTP n'est servie en production si la configuration est incomplète.
  - Les outils du build (`route:cache`, `event:cache`) n'en ont pas besoin, comme en C#.
- **`APP_DEBUG`** est ignoré en production (toujours `false`).
- **Migrations** : jamais au démarrage. `php artisan migrate --force`, puis `php artisan db:seed --force`, par une
  commande dédiée (README, section « Production »).
- **Planificateur** (`php artisan schedule:work`, service `scheduler`) : purge des refresh tokens et des jetons
  Sanctum expirés (`sanctum:prune-expired`), chaque jour.
- **Tests** : les 3 `ProductionConfigurationTests` sont portés (`tests/Feature/Hosting`).

## Base de données (référence)

- **Schéma exact** : [docs/sql/schema-csharp.sql](../sql/schema-csharp.sql), avec les tables en snake_case.
- **Points à reproduire** :
  - **Unicité insensible à la casse** :
    - `users.email`, stocké en minuscules, avec un CHECK `email = lower(email)` ;
    - index unique sur `lower(username)` ;
    - libellés : index unique `(created_by_user_id, lower(label)) NULLS NOT DISTINCT`, pour que deux libellés
      globaux ne puissent pas avoir le même nom.
  - **Contraintes CHECK** (non exhaustif) :
    - `weekly_goal` de 1 à 7, `friend_code` de 10 caractères exactement ;
    - un compte a un mot de passe ou un Google ID ;
    - `difficulty` de 1 à 5 ;
    - compteurs de likes positifs ou nuls, et « global ⇒ public » ;
    - un programme n'est pas sa propre copie ;
    - ordres, objectifs, repos et reps positifs ou nuls ;
    - une mesure est strictement positive ;
    - une séance se termine après son début ;
    - une photo appartient au plus à un exercice ou à une séance.
  - **Fonction `f_unaccent(text)`** : IMMUTABLE, enveloppe de `unaccent` (extension), pour la recherche sans
    accents.
  - **Suppression d'un utilisateur** :
    - cascade sur ses tokens, mesures, likes, séances (puis lignes, séries, valeurs, photos de séance) et
      libellés personnels ;
    - `SET NULL` sur le créateur des exercices et programmes, et sur l'auteur des photos.
  - **Suppression physique bloquée** pour un exercice utilisé (FK `Restrict`) et pour un programme référencé
    par une séance.

## Règles sans test

Ces règles transversales sont dans le code mais aucun test ne les vérifie.

- **Sécurité HTTP** :
  - en-têtes de sécurité, absence de l'en-tête `Server` et HSTS (seulement vérifiés à la main dans le conteneur) ;
  - limite de 1 Mo des corps de requête : Kestrel seulement, que le serveur de test n'applique pas (vérifiée à
    la main) ;
  - OpenAPI et Scalar indisponibles hors Development.
- **Configuration** :
  - `Jwt:Key` refusée si elle n'est pas en base64 ou si elle fait moins de 32 octets ;
  - `Storage:Provider=R2` incomplet hors Production : refus au démarrage par la validation des options ;
  - `ForwardedHeaders:ForwardLimit` et `KnownNetworks` (seul `KnownProxies` est testé).
- **Stockage local** :
  - refus d'un chemin qui sort du dossier de stockage ;
  - service statique de `/files` (vérifié à la main dans le conteneur).
- **Seed** : refus de démarrer avec des migrations en attente ; commande `seed`.
- **Images** :
  - limite de 40 mégapixels ;
  - orientations EXIF autres que 6 (90° horaire) ;
  - qualité WebP 80.
- **Divers** :
  - sonde `healthcheck` (couverte seulement indirectement, par le statut `healthy` du conteneur en CI) ;
  - 405 au format ProblemDetails.

## Cas de test existants

- Health returns healthy when database is reachable — `HealthCheckTests.Health_returns_healthy_when_database_is_reachable`
- ToPagedResponseAsync returns requested page and total (3 cas) — `PaginationTests.ToPagedResponseAsync_returns_requested_page_and_total`
  - `1, 20, 1, 20`
  - `3, 20, 41, 5`
  - `4, 20, 0, 0`
- PagedRequestValidator enforces bounds (5 cas) — `PaginationTests.PagedRequestValidator_enforces_bounds`
  - `1, 20, true`
  - `1, 100, true`
  - `0, 20, false`
  - `1, 0, false`
  - `1, 101, false`
- PagedRequest defaults to first page of 20 — `PaginationTests.PagedRequest_defaults_to_first_page_of_20`
- Unknown route returns 404 problem details — `ProblemDetailsTests.Unknown_route_returns_404_problem_details`
- Business exception is converted to problem details (3 cas) — `ProblemDetailsTests.Business_exception_is_converted_to_problem_details`
  - `"not-found", HttpStatusCode.NotFound, "Séance introuvable."`
  - `"conflict", HttpStatusCode.Conflict, "Ce pseudo est déjà pris."`
  - `"forbidden", HttpStatusCode.Forbidden, "Accès refusé à cette séance."`
- Business exception code is exposed as extension — `ProblemDetailsTests.Business_exception_code_is_exposed_as_extension`
- Unhandled exception returns 500 without internal details outside development — `ProblemDetailsTests.Unhandled_exception_returns_500_without_internal_details_outside_development`
- Malformed json returns 400 problem details — `ProblemDetailsTests.Malformed_json_returns_400_problem_details`
- Successful response carries request id header — `RequestIdTests.Successful_response_carries_request_id_header`
- Error response carries same request id in header and problem (2 cas) — `RequestIdTests.Error_response_carries_same_request_id_in_header_and_problem`
  - `"/does-not-exist"`
  - `ThrowingEndpointsStartupFilter.Prefix + "boom"`
- Gps metadata is removed orientation applied and output is webp — `ImageProcessingTests.Gps_metadata_is_removed_orientation_applied_and_output_is_webp`
- Avatar is resized to 512 px on its longest side — `ImageProcessingTests.Avatar_is_resized_to_512_px_on_its_longest_side`
- Small image is not enlarged — `ImageProcessingTests.Small_image_is_not_enlarged`
- Corrupted file with valid signature returns 400 — `ImageProcessingTests.Corrupted_file_with_valid_signature_returns_400`
- Truncated image returns 400 — `ImageProcessingTests.Truncated_image_returns_400`
- Gif is refused even though it decodes — `ImageProcessingTests.Gif_is_refused_even_though_it_decodes`
- CreatedAt and UpdatedAt come from TimeProvider and CreatedAt never changes — `AuditInterceptorTests.CreatedAt_and_UpdatedAt_come_from_TimeProvider_and_CreatedAt_never_changes`
- DateTimeOffset with offset is normalized to utc on insert and update — `AuditInterceptorTests.DateTimeOffset_with_offset_is_normalized_to_utc_on_insert_and_update`
- New entities get a version 7 guid generated client side — `AuditInterceptorTests.New_entities_get_a_version_7_guid_generated_client_side`
- Email is stored lowercase and unique regardless of case — `ConstraintTests.Email_is_stored_lowercase_and_unique_regardless_of_case`
- Email check rejects uppercase written outside the entity — `ConstraintTests.Email_check_rejects_uppercase_written_outside_the_entity`
- Username is unique regardless of case — `ConstraintTests.Username_is_unique_regardless_of_case`
- Picture cannot belong to both an exercise and a session — `ConstraintTests.Picture_cannot_belong_to_both_an_exercise_and_a_session`
- Picture may belong to neither for an avatar — `ConstraintTests.Picture_may_belong_to_neither_for_an_avatar`
- Session cannot end before it started — `ConstraintTests.Session_cannot_end_before_it_started`
- Global tag labels are unique regardless of case including nulls — `ConstraintTests.Global_tag_labels_are_unique_regardless_of_case_including_nulls`
- Different users may reuse the same tag label — `ConstraintTests.Different_users_may_reuse_the_same_tag_label`
- Model has no changes missing from migrations — `ConstraintTests.Model_has_no_changes_missing_from_migrations`
- Seed runs at startup in Testing environment — `SeedTests.Seed_runs_at_startup_in_Testing_environment`
- Seed is idempotent second run changes nothing — `SeedTests.Seed_is_idempotent_second_run_changes_nothing`
- Seeded exercises have expected metrics — `SeedTests.Seeded_exercises_have_expected_metrics`
- Soft deleted exercise and workout are hidden by default but reachable when filter is ignored — `SoftDeleteTests.Soft_deleted_exercise_and_workout_are_hidden_by_default_but_reachable_when_filter_is_ignored`
- Past session loads its deleted exercise and workout when filter is ignored — `SoftDeleteTests.Past_session_loads_its_deleted_exercise_and_workout_when_filter_is_ignored`
- Past session silently loses deleted exercise and workout without ignoring filter — `SoftDeleteTests.Past_session_silently_loses_deleted_exercise_and_workout_without_ignoring_filter`
- Used exercise cannot be physically deleted — `SoftDeleteTests.Used_exercise_cannot_be_physically_deleted`
- Deleting a user cascades to personal data and keeps public content — `UserDeletionTests.Deleting_a_user_cascades_to_personal_data_and_keeps_public_content`
- Valid request is echoed — `EchoValidationTests.Valid_request_is_echoed`
- Invalid request returns validation problem with camel case fields — `EchoValidationTests.Invalid_request_returns_validation_problem_with_camel_case_fields`
- Get ping returns server time from TimeProvider — `PingTests.Get_ping_returns_server_time_from_TimeProvider`
- Rate limiting uses the client ip forwarded by a trusted proxy — `ForwardedHeadersTests.Rate_limiting_uses_the_client_ip_forwarded_by_a_trusted_proxy`
- Forwarded for from an untrusted peer is ignored — `ForwardedHeadersTests.Forwarded_for_from_an_untrusted_peer_is_ignored`
- Production startup is refused with a clear message when secrets are missing — `ProductionConfigurationTests.Production_startup_is_refused_with_a_clear_message_when_secrets_are_missing`
- Complete configuration has nothing missing — `ProductionConfigurationTests.Complete_configuration_has_nothing_missing`
- Enabling forwarded headers without trusted proxies is reported — `ProductionConfigurationTests.Enabling_forwarded_headers_without_trusted_proxies_is_reported`
- Save stores the object with its type and cache headers then delete removes it — `R2FileStorageTests.Save_stores_the_object_with_its_type_and_cache_headers_then_delete_removes_it` — **abandonné en Laravel (pas de R2)**
- Deleting a missing object is silent — `R2FileStorageTests.Deleting_a_missing_object_is_silent` — **abandonné en Laravel (pas de R2)**
- Api with provider r2 stores avatars in the bucket without changing business code — `R2FileStorageTests.Api_with_provider_r2_stores_avatars_in_the_bucket_without_changing_business_code` — **abandonné en Laravel (pas de R2)**
