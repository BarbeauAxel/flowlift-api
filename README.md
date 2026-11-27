# Flowlift API

Back-end de Flowlift (suivi de musculation gamifié) — ASP.NET Core 10 + PostgreSQL 17.

## Prérequis

- .NET SDK 10.0.4xx (voir `global.json`)
- Docker Desktop

## Premier lancement

```bash
dotnet tool restore
docker compose up -d
dotnet user-secrets set "ConnectionStrings:Flowlift" "Host=localhost;Port=5433;Database=flowlift;Username=flowlift;Password=flowlift" --project src/Flowlift.Api
dotnet user-secrets set "Jwt:Key" "<64 octets aléatoires en base64>" --project src/Flowlift.Api
```

Générer une clé (PowerShell) :

```powershell
$b = New-Object byte[] 64; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b); [Convert]::ToBase64String($b)
```

## Au quotidien

| Action | Commande |
| --- | --- |
| Démarrer la base | `docker compose up -d` |
| Arrêter la base | `docker compose down` (`-v` pour effacer les données) |
| Lancer l'API | `dotnet run --project src/Flowlift.Api` → http://localhost:5080/scalar |
| Santé | `GET http://localhost:5080/health` |
| Tests (Docker requis) | `dotnet test` |
| Nouvelle migration | `dotnet ef migrations add <Nom> --project src/Flowlift.Api --output-dir Data/Migrations` |
| Appliquer les migrations | `dotnet ef database update --project src/Flowlift.Api` |
| Script SQL de relecture | `dotnet ef migrations script --project src/Flowlift.Api -o docs/sql/initial.sql` |
| Seed (hors Development) | `dotnet run --project src/Flowlift.Api -- seed` |
| Adminer | http://localhost:8081 (serveur `postgres`, user/mdp/base `flowlift`) |

## Structure

```
src/Flowlift.Api/
  Features/   # une tranche verticale par fonctionnalité
  Data/       # FlowliftDbContext + configurations EF (snake_case en base)
  Common/     # transverse
tests/Flowlift.Tests/  # xUnit + WebApplicationFactory + Testcontainers
```

Les packages Microsoft / EF Core / Npgsql sont verrouillés en `10.*` : ne pas monter en 11.x tant que le projet cible net10.0.

## Base de données

- **Schéma** : relire [docs/sql/initial.sql](docs/sql/initial.sql). Tables et colonnes en snake_case.
- **Clés** : Guid v7 générés côté C# (`Entity.Id`), jamais par la base. L'appli mobile fournit les Id
  des séances créées hors ligne.
- **Audit** : `CreatedAt` / `UpdatedAt` sont remplis par `AuditInterceptor` (via `TimeProvider`) lors de
  `SaveChanges`. Ils ne le sont pas par `ExecuteUpdate`/`ExecuteDelete`.
- **Index ajoutés à la main** dans la migration `Initial` (EF ne sait pas les exprimer) :
  `ix_users_username_lower` (username unique sans tenir compte de la casse) et
  `ix_tags_created_by_user_id_label_lower` (`NULLS NOT DISTINCT`). Rechercher un pseudo avec
  `u.Username.ToLower() == x.ToLower()` pour utiliser l'index.
- **Suppression logique** de `Exercise` et `Workout` (`DeletedAt`, filtre nommé `QueryFilters.SoftDelete`).
  ⚠️ Pour charger l'historique (séances passées, lignes de programme), utiliser
  `IgnoreQueryFilters([QueryFilters.SoftDelete])`. Sinon, les exercices supprimés disparaissent de la séance
  et `WorkoutSession.Workout` vaut `null` (comportement verrouillé par `SoftDeleteTests`).
- **Seed** : données de référence dans `Data/Seed/SeedData.cs`, avec des Id fixes à ne jamais renuméroter. Il s'exécute
  au démarrage en Development et Testing ; il est idempotent (upsert par Id). Il échoue si des migrations
  sont en attente.

## Authentification

- **Par défaut, toute route exige un utilisateur connecté** (FallbackPolicy). Une route publique doit
  appeler `.AllowAnonymous()` (aujourd'hui : `/auth/*`, `/health`, `/ping`, et OpenAPI/Scalar en développement).
  Une route inconnue répond donc 401 sans jeton, 404 avec.
- **Jetons** : access token JWT HS256 de 15 min (claims `sub` et `role` uniquement), refresh token opaque
  de 30 jours. Seul son hash SHA-256 est stocké. Chaque refresh fait une rotation, et la réutilisation d'un
  token déjà remplacé révoque toutes les sessions de l'utilisateur (`token_reused`). Exception : un token
  remplacé il y a moins de `Jwt:RefreshReuseGraceSeconds` (30 s) répond 409 `refresh_in_progress`, sans rien
  révoquer (deux requêtes parallèles de l'appli). L'appli réessaie alors avec le nouveau token.
- **Dans un endpoint** : injecter `ICurrentUser` (`Id`, `IsAuthenticated`). Pour une action réservée,
  ajouter `.RequirePermission("exercises.manage_global")` (403 si aucun rôle ne l'accorde). Les permissions
  par rôle sont en cache 5 min. Un changement de rôle prend effet au jeton d'accès suivant.
- **Google** : renseigner les client IDs OAuth (Android, iOS, web) dans `Google:ClientIds`. Tant que la
  liste est vide, `/auth/google` refuse tout jeton (401 `invalid_google_token`).
- **Rate limiting** par IP et par minute : 10 requêtes sur `/auth/*`, 60 sur `/auth/username-available`
  (`RateLimiting:*`). Au-delà : 429 ProblemDetails `rate_limited`. Les tests relèvent ces limites, sauf
  `RateLimitingTests`.
- **Scalar** : appeler `/auth/register` ou `/auth/login`, copier `accessToken`, puis bouton *Authorize* (Bearer).

## Profil (`/me`)

- **Suppression du compte** (`DELETE /me`, exigée par les stores) : le mot de passe est obligatoire si le compte
  en a un. Pour un compte Google seul, il n'y a pas de mot de passe : l'appli doit **redemander une connexion
  Google juste avant** d'appeler la route. La suppression est logique pour mes exercices et programmes privés.
  Le contenu public reste, sans créateur. Le reste part en cascade. Les fichiers (avatar, photos de séance)
  sont supprimés après le commit.
- **Avatar** : `PUT /me/avatar` en multipart (champ `file`), 5 Mo maximum, JPEG, PNG ou WebP.
- **Dates en paramètre de requête** (`from`, `to`) : encoder le `+` du décalage en `%2B`.

## Exercices et libellés

- **Visibilité** : une seule règle, `ExerciseVisibility.VisibleTo(userId)`. Un exercice est visible s'il n'est
  pas supprimé et qu'il est global, public ou à moi. Un exercice invisible répond toujours 404, jamais 403.
  `CanEdit` : je peux modifier un exercice que j'ai créé, ou un exercice global si j'ai `exercises.manage_global`.
- **Recherche** : insensible à la casse et aux accents, via `FlowliftDbContext.Unaccent(...)`. Elle utilise la
  fonction SQL `f_unaccent` (enveloppe IMMUTABLE de l'extension unaccent, migration `ExerciseSearchAndImage`).
- **Likes** : `INSERT … ON CONFLICT DO NOTHING`, puis `likes_count ± 1` en `ExecuteUpdate` dans la même
  transaction. Ne jamais lire le compteur pour le réécrire.
- **Image principale** : `Exercise.ImagePictureId`. Les autres photos de l'exercice sont les `Picture` dont
  `ExerciseId` vaut son Id.
- **Libellés** : chacun est global ou personnel, unique sans tenir compte de la casse, avec `NULLS NOT DISTINCT`.
  La suppression est refusée (409 `tag_required_by_exercise`) si le libellé est le dernier d'un exercice.
  Le 409 liste les exercices que je vois ; pour les exercices privés des autres, il ne donne que leur nombre
  (`otherPrivateCount`).
- **Libellés exposés** : seulement ceux que le lecteur peut voir (globaux et les siens), via
  `TagVisibility.IsVisibleTo(me)`. Dans une projection : `content.Tags.AsQueryable().Where(visibleTag)`, avec
  l'expression calculée hors de la requête.
- **Volume soulevé** : un seul calcul, `TrainingVolume.Counted` et `TrainingVolume.Kilograms`
  (reps × poids, échauffements exclus).

## Programmes

- **Visibilité et droits** : `WorkoutVisibility`, même règle que les exercices. Les requêtes partent de
  `IgnoreQueryFilters` puis appliquent `VisibleTo`, qui teste `DeletedAt`. Ainsi, les lignes dont l'exercice a
  été supprimé restent comptées et chargées (`isDeleted: true`).
- **Contenu partagé** :
  - un programme public ne contient que des exercices publics ou globaux (409 `workout_has_private_exercises`) ;
  - un programme global ne contient que des exercices globaux (409 `workout_has_non_global_exercises`) et des
    libellés globaux.
- **PUT** : remplacement complet. Une ligne qui renvoie son `id` est conservée, même si son exercice a été
  supprimé depuis.
- **Durée estimée** : moyenne de mes 3 dernières séances terminées du programme (`history`). Sinon, Σ séries ×
  (reps × 4 s + repos) (`targets`), avec 3 séries, 10 reps et 90 s de repos par défaut. Arrondie à la minute.
- **`GET /workouts/next`** : « aujourd'hui » est calculé dans le fuseau de l'utilisateur (`IUserClock`).

## Séances

- **Synchronisation** : `PUT /sessions/{id}` crée (201) ou remplace entièrement (200) une séance. L'appli
  génère tous les id (séance, exercices de séance, séries). Les lignes gardent leur id ; les absentes sont
  supprimées.
- **Idempotence** : renvoyer le même corps n'écrit rien. Le service compare l'état demandé à l'état enregistré.
  Ne jamais réassigner une valeur « équivalente » sous une autre forme (ex. une date non UTC).
- **Règles** :
  - un id de ligne déjà utilisé par une autre séance répond 409 `id_conflict` ;
  - la séance d'un autre répond 404 ;
  - un exercice supprimé est refusé dans une nouvelle séance, mais conservé s'il était déjà dans la séance.
- **Bornes des valeurs** : poids 0 à 1000 kg, durée 0 à 86 400 s, distance 0 à 1 000 000 m.

## Fuseau horaire

`users.time_zone` contient un identifiant IANA (`Europe/Paris` par défaut), modifiable par `PATCH /me`.
Toute notion de jour passe par `IUserClock.GetCalendarAsync()` (aujourd'hui, semaine lundi-dimanche, date
locale d'un instant) : le calendrier, le résumé de la semaine et `/workouts/next`. Le serveur ne raisonne
jamais en jours UTC.

## Fichiers

`IFileStorage` (`Common/Storage`) : le métier ne manipule que le chemin relatif enregistré dans `Picture.Path`.
Toute image reçue passe par `ImageUploads` puis `IImageProcessor` (SkiaSharp) :
- décodage complet (400 `unsupported_image_type` sinon) ;
- rotation selon l'EXIF ;
- **suppression de toutes les métadonnées** (dont le GPS) ;
- 512 px max pour un avatar, 1024 px sinon ;
- réencodage en WebP qualité 80.

Sous Linux (CI, Docker), SkiaSharp utilise `SkiaSharp.NativeAssets.Linux.NoDependencies` : aucune
bibliothèque système n'est à installer.

En local, les fichiers vont dans `Storage:LocalPath` (`src/Flowlift.Api/storage/`, ignoré par git). En
Ils sont servis sous `/files/...` tant que le stockage est `Local`. En production, `R2FileStorage`
(`Storage:Provider=R2`) le remplace sans toucher au métier.

## Production

L'hébergeur n'est pas encore choisi, mais l'image, les migrations et la configuration sont prêtes.

### Image Docker

```bash
docker build -t flowlift-api .                        # API (port 8080, utilisateur non-root 1654)
docker build --target migrator -t flowlift-migrator . # migration bundle
docker compose --profile full up -d --build --wait    # test local : PostgreSQL, migrations, seed, API
curl http://localhost:8080/health
```

- **Base** : image `aspnet:10.0-noble-chiseled-extra` (sans shell, avec ICU et tzdata). Le `HEALTHCHECK`
  appelle `dotnet Flowlift.Api.dll healthcheck`.
- **Profil `full`** : il utilise des valeurs **locales et publiques** (clé JWT, mot de passe PostgreSQL), à ne
  jamais réutiliser.

### Migrations

L'API ne migre **jamais** seule. La CI produit un migration bundle autonome (artefact `efbundle-linux-x64`),
également disponible en image `migrator`. On l'applique avant chaque déploiement :

```bash
./efbundle --connection "Host=…;Port=5432;Database=flowlift;Username=…;Password=…;SSL Mode=Require"
# ou : docker run --rm flowlift-migrator --connection "…"
dotnet Flowlift.Api.dll seed   # données de référence (idempotent), après les migrations
```

Le bundle est idempotent : il n'applique que les migrations manquantes.

### Variables d'environnement

Aucun secret dans les fichiers `appsettings*.json`. En Production, l'API **refuse de démarrer** si une variable
obligatoire manque, et le message liste les variables concernées.

| Variable | Obligatoire | Rôle |
| --- | --- | --- |
| `ConnectionStrings__Flowlift` | oui | Connexion PostgreSQL |
| `Jwt__Key` | oui | Clé HS256 en base64 (64 octets aléatoires, 32 au minimum) |
| `Jwt__Issuer`, `Jwt__Audience` | non | Par défaut `flowlift-api` et `flowlift-mobile` |
| `Storage__Provider` | non | `R2` en Production (défaut de `appsettings.Production.json`), `Local` sinon |
| `Storage__R2__AccountId` | si R2 | Compte Cloudflare (API S3 : `https://<AccountId>.r2.cloudflarestorage.com`) |
| `Storage__R2__BucketName` | si R2 | Bucket des photos |
| `Storage__R2__AccessKeyId`, `Storage__R2__SecretAccessKey` | si R2 | Jeton d'API R2 (lecture/écriture sur le bucket) |
| `Storage__R2__PublicBaseUrl` | si R2 | URL publique du bucket (domaine personnalisé), préfixe des URL d'images |
| `Google__ClientIds__0`, `__1`, `__2` | non | Client IDs OAuth Android, iOS et web (sans eux, `/auth/google` refuse tout) |
| `ForwardedHeaders__Enabled` | non | `true` derrière un reverse proxy |
| `ForwardedHeaders__KnownProxies__0` ou `ForwardedHeaders__KnownNetworks__0` | si `Enabled` | Proxys de confiance (IP, ou réseau CIDR comme `10.0.0.0/8`) |
| `ForwardedHeaders__ForwardLimit` | non | Nombre de proxys traversés (1 par défaut) |
| `Limits__MaxRequestBodyBytes` | non | Taille maximale d'un corps de requête (1 Mo par défaut ; images : 5 Mo) |
| `RefreshTokenPurge__Enabled` | non | Purge nocturne (3 h UTC) des refresh tokens expirés ou révoqués depuis plus de 7 jours |

### Sécurité HTTP

- **En-têtes** sur toutes les réponses : `nosniff`, `X-Frame-Options: DENY`, CSP `default-src 'none'`,
  `Referrer-Policy: no-referrer`, et pas d'en-tête `Server`.
- **HSTS** en Production.
- **OpenAPI et Scalar** ne sont servis qu'en Development.
- **Proxy** : derrière un reverse proxy, activer `ForwardedHeaders`. Sinon, toutes les requêtes semblent venir
  du proxy et partagent la même limite de rate limiting.

### Contrat d'API

`docs/openapi.json` est régénéré à chaque build et versionné. La CI échoue s'il diffère du dépôt. Après une
modification volontaire de l'API, il faut lancer `dotnet build` et committer le fichier. C'est ce document
qui sert à générer le client TypeScript de l'appli.

## Conventions

- **Endpoints** : une classe par fonctionnalité qui implémente `IEndpointGroup`
  (`Features/<Nom>/<Nom>Endpoints.cs`), avec `app.MapGroup("/xxx").WithTags("Xxx")`.
  Elle est découverte automatiquement au démarrage, rien à enregistrer. Exemple : `Features/Ping`.
- **Validation** : un `AbstractValidator<TRequest>` à côté de la requête, et `.WithValidation<TRequest>()`
  sur l'endpoint → 400 ValidationProblem avec erreurs par champ (camelCase, messages en français).
- **Erreurs** : lever `NotFoundException`, `ConflictException` ou `ForbiddenException`
  (message renvoyé au client dans `detail`, `code` optionnel pour le front). Tout le reste devient un 500 sans détail hors développement.
  Toutes les réponses d'erreur sont des ProblemDetails avec `requestId`.
- **Temps** : injecter `TimeProvider`, jamais `DateTime.UtcNow` / `DateTimeOffset.UtcNow`. Les
  `DateTimeOffset` sont ramenées en UTC par `AuditInterceptor` à chaque `SaveChanges`. Ce n'est pas le cas
  dans un `Where` LINQ ni dans un `ExecuteUpdate` : y passer `value.ToUniversalTime()`.
  Les tests utilisent un `FakeTimeProvider` figé (`FlowliftApiFactory.FixedNow`).
- **Pagination** : `[AsParameters] PagedRequest` + `.WithValidation<PagedRequest>()`, puis
  `query.OrderBy(...).ToPagedResponseAsync(paging, ct)`.
- **JSON** : camelCase, enums en texte.
- **Logs** : console JSON hors développement ; chaque ligne d'une requête porte son `RequestId`,
  également renvoyé dans l'en-tête `X-Request-Id`.
- **Tests d'intégration** : `[Collection(IntegrationCollection.Name)]` et injection de `FlowliftApiFactory`
  (une API et un PostgreSQL partagés pour toute la suite). `factory.CreateAuthenticatedClientAsync()` donne
  un client connecté, `factory.WithClock(clock)` un hôte avec sa propre horloge (pour avancer le temps sans
  décaler les autres tests) et `factory.Google.Issue(...)` un faux idToken Google.
