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
| Nouvelle migration | `dotnet ef migrations add <Nom> --project src/Flowlift.Api` |
| Appliquer les migrations | `dotnet ef database update --project src/Flowlift.Api` |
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
