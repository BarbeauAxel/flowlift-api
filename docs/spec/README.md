# Cahier des charges de Flowlift API

Ces fichiers décrivent le comportement de **la version C# (ASP.NET Core 10) de Flowlift API, taguée
`csharp-v1`**. Ils ont été écrits à partir du code et des tests de cette version. Ils sont **la référence de la
réécriture en Laravel** : la nouvelle implémentation doit reproduire chaque route, chaque code d'erreur, chaque
règle métier et chaque cas de test listé ici.

| Fichier | Contenu |
| --- | --- |
| [00-conventions.md](00-conventions.md) | Transversal : erreurs, validation, pagination, JSON, identifiants, dates, rate limiting, `X-Request-Id`, images, stockage, configuration, production |
| [01-auth.md](01-auth.md) | Inscription, connexion, jetons, rotation et vol de refresh token, Google, permissions |
| [02-me.md](02-me.md) | Profil, mot de passe, statistiques, avatar, mesures, suppression du compte |
| [03-exercises.md](03-exercises.md) | Bibliothèque d'exercices : visibilité, recherche, likes, images |
| [04-tags-metrics.md](04-tags-metrics.md) | Libellés et métriques |
| [05-workouts.md](05-workouts.md) | Programmes : contenu partagé, durée estimée, fork, prochain programme |
| [06-sessions.md](06-sessions.md) | Séances : synchronisation hors ligne idempotente, historique, calendrier, semaine |

## Autres références

- **Contrat d'API** : [docs/openapi.json](../openapi.json), généré depuis le code Laravel
  (`php artisan scramble:export`) ; le client TypeScript de l'appli en est généré. Le contrat de la version C#
  (paramètres de requête en PascalCase) est conservé pour l'historique :
  [docs/reference/openapi-csharp.json](../reference/openapi-csharp.json).
- **Schéma de la base** : [docs/sql/schema-csharp.sql](../sql/schema-csharp.sql) (`pg_dump --schema-only` après
  application des 3 migrations sur une base vide : tables, contraintes CHECK, index, `f_unaccent`).
- **Données de référence** : [docs/sql/seed-csharp.sql](../sql/seed-csharp.sql) (`pg_dump --data-only` des
  tables seedées). Les Id sont fixes et doivent être conservés ; les horodatages sont ceux de l'export.
- **Configuration et déploiement** : [README.md](../../README.md) (variables d'environnement, Docker, migrations).

## Lecture

- **Chaque fichier se termine par la liste des cas de test existants** : 209 méthodes, soit 271 cas en comptant
  chaque jeu de données des tests paramétrés. Le nom de la méthode C# est conservé pour retrouver le test.
- **Les sections « Règles sans test »** listent les règles du code qu'aucun test ne vérifie. Elles font partie du
  comportement attendu ; la réécriture est l'occasion de les couvrir.
- **Conventions d'écriture** : « 401 `invalid_credentials` » désigne un ProblemDetails de statut 401 dont
  l'extension `code` vaut `invalid_credentials` (voir 00-conventions.md). Les champs JSON sont toujours en
  camelCase.
