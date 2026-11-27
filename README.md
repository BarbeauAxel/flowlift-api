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

## Conventions

- **Endpoints** : une classe par fonctionnalité qui implémente `IEndpointGroup`
  (`Features/<Nom>/<Nom>Endpoints.cs`), avec `app.MapGroup("/xxx").WithTags("Xxx")`.
  Elle est découverte automatiquement au démarrage, rien à enregistrer. Exemple : `Features/Ping`.
- **Validation** : un `AbstractValidator<TRequest>` à côté de la requête, et `.WithValidation<TRequest>()`
  sur l'endpoint → 400 ValidationProblem avec erreurs par champ (camelCase, messages en français).
- **Erreurs** : lever `NotFoundException`, `ConflictException` ou `ForbiddenException`
  (message renvoyé au client dans `detail`, `code` optionnel pour le front). Tout le reste devient un 500 sans détail hors développement.
  Toutes les réponses d'erreur sont des ProblemDetails avec `requestId`.
- **Temps** : injecter `TimeProvider`, jamais `DateTime.UtcNow` / `DateTimeOffset.UtcNow`.
  Les tests utilisent un `FakeTimeProvider` figé (`FlowliftApiFactory.FixedNow`).
- **Pagination** : `[AsParameters] PagedRequest` + `.WithValidation<PagedRequest>()`, puis
  `query.OrderBy(...).ToPagedResponseAsync(paging, ct)`.
- **JSON** : camelCase, enums en texte.
- **Logs** : console JSON hors développement ; chaque ligne d'une requête porte son `RequestId`,
  également renvoyé dans l'en-tête `X-Request-Id`.
- **Tests d'intégration** : `[Collection(IntegrationCollection.Name)]` et injection de `FlowliftApiFactory`
  (une API et un PostgreSQL partagés pour toute la suite).
