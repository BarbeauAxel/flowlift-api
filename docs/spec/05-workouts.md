# 05 — Programmes

**Groupe** : `/workouts`, tag OpenAPI « Workouts ». **Toutes les routes exigent un jeton.**

## Règles de visibilité, de droits et de contenu

Ces règles sont centralisées en un seul endroit (`WorkoutVisibility`).

- **Visible par moi** : non supprimé **ET** (`is_global` OU `is_public` OU `created_by_user_id = moi`).
  **Invisible → 404 `workout_not_found`**, jamais 403.
- **Modifiable par moi** : à moi, **ou** global avec `workouts.manage_global`. Visible mais non modifiable → **403
  `workout_forbidden`**.
- **Programme global** :
  - toujours public, **sans créateur** ;
  - ne contient **que des exercices globaux** et **que des libellés globaux**.
- **Programme public (non global)** : il ne contient **que des exercices globaux ou publics** (pas d'exercice
  privé, pas même un des miens).
- **Contenu refusé** :
  - exercice privé dans un programme public → **409 `workout_has_private_exercises`** ;
  - exercice non global dans un programme global → **409 `workout_has_non_global_exercises`**.

  Le ProblemDetails porte `exercises: [{ id, label }]`, la liste des exercices fautifs triée par libellé.
- **Lignes** :
  - **1 à 30 exercices** par programme ; **un même exercice peut apparaître plusieurs fois** ;
  - l'ordre (`order`, à partir de 1) est la position dans le tableau ;
  - chaque ligne (`WorkoutExercise`) a son propre Id.
- **Exercice supprimé** :
  - **refusé à l'ajout** ;
  - une ligne existante dont l'exercice a été supprimé **reste** dans le programme, avec `isDeleted: true`, et
    elle compte dans `exercisesCount` ;
  - elle peut être **conservée** par son Id dans un PUT, mais pas recréée.
- **Exercice devenu privé** depuis son ajout : il reste chargé dans les programmes des autres. La règle
  `exercise_used_by_others` (03-exercises.md) empêche désormais ce cas ; il ne subsiste que dans des données
  anciennes.
- **Libellés exposés** : seulement ceux que le lecteur peut voir (globaux et les siens), sur le programme comme
  sur ses exercices.
- **Lectures** : un programme qui contient des exercices supprimés est lu en ignorant le filtre de suppression
  logique ; seule la visibilité du programme lui-même, qui teste `deleted_at`, s'applique.

## Durée estimée (« 1h30 • 8 exos »)

Champs `estimatedDurationSeconds` (entier) et `estimationSource` (`"history"` ou `"targets"`).

1. **`history`** : si **j'ai** au moins une séance **terminée** de ce programme, c'est la moyenne de
   `endedAt − startedAt` de **mes 3 dernières** séances terminées (les plus récentes par `startedAt`). Les séances
   des autres et les séances en cours sont ignorées. **Chaque utilisateur voit sa propre estimation** du même
   programme.
2. **`targets`** : sinon, Σ sur toutes les lignes (exercices supprimés compris) de `séries × (reps × 4 s +
   repos)`. Un objectif vide vaut par défaut **3 séries**, **10 reps** et **90 s** de repos.
   - Exemple : `4×8, 120 s` + une ligne sans objectif = 4 × (32 + 120) + 3 × (40 + 90) = 998 s → **1020 s**.

Dans les deux cas, le résultat est **arrondi à la minute la plus proche** (une demi-minute arrondit vers le haut),
en secondes.

## Formes

Élément de liste et réponse de `/next` (`WorkoutResponse`) :

```json
{
  "id": "019…",
  "name": "Push",
  "scheduledDay": "Tuesday",
  "tags": [{ "id": "…", "label": "Pectoraux", "type": "Muscle" }],
  "exercisesCount": 8,
  "estimatedDurationSeconds": 5400,
  "estimationSource": "history",
  "likesCount": 3,
  "likedByMe": false,
  "isGlobal": false,
  "isPublic": true,
  "isMine": true,
  "createdBy": { "id": "…", "username": "max" },
  "forkedFrom": { "id": "…", "name": "Push officiel" }
}
```

- **`scheduledDay`** : `Monday` à `Sunday`, ou `null`.
- **`tags`** : seulement ceux que je peux voir, triés par libellé.
- **`createdBy`** : `null` pour un programme global, ou si son créateur a supprimé son compte.
- **`forkedFrom`** : `{ id, name }` du programme d'origine **s'il est encore visible par moi** (non supprimé, et
  global, public ou à moi), sinon `null`.
- **Ordre des champs** : vérifié par un test.

Détail (`WorkoutDetailResponse`) : les mêmes champs, puis :

```json
"exercises": [
  {
    "id": "<id de la ligne>",
    "order": 1,
    "exercise": {
      "id": "…", "label": "Squat", "imageUrl": null,
      "tags": [ … ], "metrics": [ … ],
      "isDeleted": false
    },
    "targetSets": 5, "targetReps": 5, "restTimeSeconds": 180
  }
],
"lastSession": { "id": "…", "startedAt": "…", "durationSeconds": 3600, "volumeKg": 1300.0 }
```

- **`exercises`** : triés par `order`, puis par Id de ligne. Les objectifs peuvent valoir `null`.
- **`lastSession`** : **ma** dernière séance **terminée** de ce programme (par `startedAt`), ou `null`.
  - `durationSeconds` : arrondie à la seconde ;
  - `volumeKg` : volume selon la règle commune (06-sessions.md), 0 si aucune série pesée.
- **Coût** : **trois requêtes SQL** (programme, lignes, dernière séance), quel que soit le nombre d'exercices.

## `GET /workouts?scope=&search=&tagIds=&sort=&page=&pageSize=`

- **`scope`** (texte, sans tenir compte de la casse) :
  - `mine` (défaut) : les miens ;
  - `global` : officiels ;
  - `public` : publics **non globaux**.

  Toute autre valeur (y compris `all`) donne 400.
- **`search`** (100 caractères au plus) : sur `name`, insensible à la casse et aux accents (`f_unaccent`), comme
  pour les exercices.
- **`tagIds`** (10 au plus) : programmes qui ont **tous** ces libellés, parmi ceux que je peux voir.
- **`sort`** :
  - `recent` (défaut) : `createdAt` décroissant, puis Id décroissant ;
  - `popular` : likes décroissants, puis nom, puis Id ;
  - `alpha` : nom, puis Id.
- **Réponse** : 200 paginé `{ items: WorkoutResponse[], page, pageSize, totalCount }`, en **deux requêtes SQL**.

## `GET /workouts/{id}`

200 `WorkoutDetailResponse`, ou 404 `workout_not_found` si le programme est invisible.

## `POST /workouts`

- **Corps** :

  ```json
  {
    "name": "Push", "scheduledDay": "Monday", "tagIds": ["…"], "isPublic": false, "isGlobal": false,
    "exercises": [{ "exerciseId": "…", "targetSets": 4, "targetReps": 8, "restTimeSeconds": 120 }]
  }
  ```

- **Validation (400)** :
  - `name` non vide une fois les espaces retirés, 128 caractères au plus (enregistré sans les espaces de début et
    de fin) ;
  - `scheduledDay` connu ou `null` ;
  - `tagIds` : 0 à 20 ;
  - `exercises` : **1 à 30** ; par ligne, `exerciseId` non vide, `targetSets` de 1 à 20, `targetReps` de 1 à 100,
    `restTimeSeconds` de 0 à 900, chacun **facultatif**. Un `id` de ligne est ignoré à la création.
- **Contrôles métier, dans l'ordre** :
  1. `isGlobal` sans `workouts.manage_global` → **403 `global_forbidden`**.
  2. Chaque exercice doit être visible **et non supprimé**, sinon **400 `invalid_exercises`**, avec l'extension
     `exerciseIds` (les Id refusés).
  3. Contenu partagé (programme public ou global) → 409 `workout_has_private_exercises` ou
     `workout_has_non_global_exercises`.
  4. Libellés visibles, et globaux pour un programme global, sinon **400 `invalid_tags`**.
- **Enregistrement** : un programme global est public et n'a pas de créateur ; sinon, le créateur, c'est moi.
- **Réponse** : **201**, `Location: /workouts/{id}`, corps : le détail.

## `PUT /workouts/{id}` (remplacement complet)

- **Corps** : celui du POST. **`isGlobal` est ignoré** : un programme ne change pas de nature.
- **Validation** : celle du POST, et **une même ligne (`id`) au plus une fois** dans le tableau.
- **Droits** : invisible → 404 ; non modifiable → 403 `workout_forbidden`.
- **Règles** :
  - programme global avec `isPublic: false` → **400 `global_must_be_public`** ;
  - `id` de ligne qui n'appartient pas à ce programme → **400 `invalid_workout_line`** ;
  - **lignes** :
    - une ligne qui porte son `id` est **conservée** (même Id), avec son exercice, son ordre et ses objectifs
      mis à jour ;
    - les lignes absentes sont **supprimées** ;
    - les lignes sans `id` sont **créées** ;
  - **exercices « ajoutés »** (nouvelles lignes, ou ligne conservée dont l'exercice change) : visibles et non
    supprimés, sinon `invalid_exercises`. Une ligne conservée **avec le même exercice** n'est pas revérifiée,
    même si l'exercice a été supprimé depuis ;
  - **contenu partagé** :
    - si le PUT **publie** le programme (privé → public), **tous** ses exercices sont vérifiés, y compris ceux
      déjà présents et ceux supprimés ;
    - sinon, seuls les exercices ajoutés le sont ;
  - libellés : remplacement complet (`invalid_tags`).
- **Horodatage** : `updatedAt` est toujours mis à jour.
- **Réponse** : 200, le détail.

## `DELETE /workouts/{id}`

204, suppression logique. Mêmes droits que la modification. Le programme devient invisible ; les séances passées
le référencent toujours.

## `POST /workouts/{id}/fork`

- **Droits** : on peut copier un programme **visible** (global, public ou le sien) ; sinon 404.
- **Copie** :
  - **privée et à moi** (`isPublic: false`, `isGlobal: false`), avec `forkedFrom` = l'original ;
  - **même nom** ;
  - **mêmes exercices et objectifs**, renumérotés à partir de 1, **sauf les exercices supprimés** ;
  - **libellés** : seulement ceux que je peux voir. Les libellés privés de l'auteur ne sont pas copiés ;
  - le **jour prévu n'est pas copié** (`scheduledDay: null`).
- **Original sans exercice non supprimé** : **409 `workout_without_exercises`**.
- **Réponse** : **201**, `Location: /workouts/{idDeLaCopie}`, corps : le détail de la copie.

## Likes

`PUT /workouts/{id}/like` et `DELETE /workouts/{id}/like` : **même fonctionnement que les exercices**
(03-exercises.md) :

- 204, idempotents ;
- `INSERT … ON CONFLICT DO NOTHING`, puis ±1 atomique dans la même transaction, jamais sous 0 ;
- 404 si le programme est invisible ;
- retirer son like reste possible sur un programme devenu invisible.

## `GET /workouts/next`

**Mon prochain programme prévu**, sans paramètre : « aujourd'hui » est calculé dans **mon fuseau horaire**
(`users.time_zone`, voir 02-me.md).

- **Candidats** : mes programmes (créés par moi, non supprimés) qui ont un `scheduledDay`.
- **Recherche** : pour `aujourd'hui + n` jours, `n` de 0 à 7 (le même jour de la semaine suivante compris), le
  premier candidat dont `scheduledDay` est ce jour de la semaine. À jour égal : **le plus ancien** (par
  `createdAt`, puis par Id).
- **Déjà fait aujourd'hui** : un programme pour lequel j'ai **une séance terminée dont `endedAt` tombe
  aujourd'hui** est ignoré pour aujourd'hui seulement. La journée est découpée en heure locale, en tenant compte
  des changements d'heure.
  - Exemple : jeudi 23 h 30 à Paris, une séance finie jeudi à 0 h 45 heure de Paris (mercredi 23 h 45 UTC) compte
    bien comme faite aujourd'hui.
- **Réponse** : 200 `WorkoutResponse`, ou **204** si aucun programme n'est prévu.

## Codes d'erreur

| Code | Statut | Quand |
| --- | --- | --- |
| `workout_not_found` | 404 | Programme invisible ou supprimé |
| `workout_forbidden` | 403 | Programme visible mais non modifiable |
| `global_forbidden` | 403 | Création d'un programme global sans la permission |
| `global_must_be_public` | 400 | PUT d'un programme global avec `isPublic: false` |
| `invalid_exercises` | 400 | Exercice inconnu, invisible ou supprimé ajouté (extension `exerciseIds`) |
| `workout_has_private_exercises` | 409 | Exercice privé dans un programme public (extension `exercises`) |
| `workout_has_non_global_exercises` | 409 | Exercice non global dans un programme global (extension `exercises`) |
| `invalid_tags` | 400 | Libellé inaccessible, ou non global pour un programme global |
| `invalid_workout_line` | 400 | PUT avec l'`id` d'une ligne d'un autre programme |
| `workout_without_exercises` | 409 | Fork d'un programme dont tous les exercices sont supprimés |

## Version Laravel

Mêmes routes, mêmes réponses, mêmes codes. Points d'implémentation et écarts :

- **Règles centralisées** :
  - visibilité : portée `Workout::visibleTo($userId)` (avec `SoftDeletes`) ;
  - modification : `WorkoutPolicy::update` (à moi, ou global avec `workouts.manage_global`) ;
  - contenu partagé et exercices ajoutables : `WorkoutContent` ;
  - libellés : `TagVisibility`, comme pour les exercices.
- **Coût SQL** :
  - liste : deux requêtes ;
  - détail : trois requêtes (`WorkoutProjection` : programme, lignes, dernière séance), comme en C#.
  Testé par `countQueries()`.
- **Volume de la dernière séance** : service partagé `TrainingVolume`, dans la requête SQL. Il sort en nombre JSON
  sous sa forme la plus courte (`1300`, `247.625`), comme ailleurs dans la version Laravel.
- **Durée de la dernière séance** : arrondie à la seconde au pair le plus proche pour une demi-seconde exacte,
  comme `Math.Round` en C#. La durée estimée, elle, arrondit une demi-minute vers le haut.
- **« Aujourd'hui »** : `App\Services\Time\UserClock` (IUserClock en C#). Le calendrier est construit une fois
  par requête, à partir du compte déjà chargé par l'authentification : aucune requête SQL de plus (la version C#
  relisait `users.time_zone`).
- **Ordres de départage** : la liste des exercices fautifs (`exercises` des 409) et la dernière séance ont l'Id
  comme dernier critère de tri. Seuls des ex aequo changent d'ordre, que la version C# laissait indéterminé.
- **`scheduledDay` dans un corps JSON** : nom sans tenir compte de la casse (`"saturday"`) ou entier (0 = dimanche),
  comme `JsonStringEnumConverter`.
- **Erreurs de type** (GUID invalide, entier ou booléen mal typé) : 400 de validation avec la clé du champ
  (`exercises[0].targetSets`), comme en L5. La version C# répondait un 400 de liaison sans `errors`.
- **Concurrence des likes** : test dans `tests/Concurrency` avec 40 processus PHP séparés, comme pour les exercices.

## Règles sans test

- **Codes** : `workout_without_exercises` (fork sans exercice restant) et `global_must_be_public` (PUT d'un
  programme global en privé).
- **PUT** :
  - `isGlobal` ignoré ;
  - doublon d'`id` de ligne dans le tableau → 400 ;
  - ligne conservée dont l'exercice change (vérifiée comme un ajout) ;
  - suppression d'un programme global par l'admin.
- **Fork** :
  - jour prévu non copié ;
  - fork de son propre programme, et d'un programme global contenant un exercice supprimé.
- **Lecture** :
  - `forkedFrom` à `null` quand l'original devient invisible ou est supprimé ;
  - filtre `tagIds` limité aux libellés visibles (testé seulement pour les exercices) ;
  - recherche et filtres sur `scope=public` combinés au tri `popular`.
- **Durée estimée** : arrondi d'une demi-minute exacte.
- **Prochain programme** : départage de deux programmes le même jour (le plus ancien) ; programmes supprimés
  ignorés.
- **Likes** : unlike d'un programme devenu invisible.

## Cas de test existants

- Put keeps removes creates and reorders lines — `WorkoutContentTests.Put_keeps_removes_creates_and_reorders_lines`
- Put with a line of another workout returns 400 — `WorkoutContentTests.Put_with_a_line_of_another_workout_returns_400`
- Estimated duration from targets uses defaults and rounds to the minute — `WorkoutContentTests.Estimated_duration_from_targets_uses_defaults_and_rounds_to_the_minute`
- Estimated duration from history averages my last 3 finished sessions and last session has its volume — `WorkoutContentTests.Estimated_duration_from_history_averages_my_last_3_finished_sessions_and_last_session_has_its_volume`
- Last session is null without finished session — `WorkoutContentTests.Last_session_is_null_without_finished_session`
- Fork of a global workout is a private copy with origin — `WorkoutContentTests.Fork_of_a_global_workout_is_a_private_copy_with_origin`
- Fork of a public workout drops hidden tags and deleted exercises — `WorkoutContentTests.Fork_of_a_public_workout_drops_hidden_tags_and_deleted_exercises`
- Twenty parallel likes count exactly twenty — `WorkoutContentTests.Twenty_parallel_likes_count_exactly_twenty`
- Scopes search and tags — `WorkoutQueryTests.Scopes_search_and_tags`
- Sorts recent popular alpha — `WorkoutQueryTests.Sorts_recent_popular_alpha`
- List item has the expected shape — `WorkoutQueryTests.List_item_has_the_expected_shape`
- List and detail run a constant number of sql queries — `WorkoutQueryTests.List_and_detail_run_a_constant_number_of_sql_queries`
- Next returns the closest scheduled workout from local today (4 cas) — `WorkoutQueryTests.Next_returns_the_closest_scheduled_workout_from_local_today`
  - `"2026-01-15T10:30:00Z", "Thursday" — même jour`
  - `"2026-01-14T10:00:00Z", "Thursday" — mercredi → le lendemain`
  - `"2026-01-17T10:00:00Z", "Monday" — samedi → lundi : semaine suivante`
  - `"2026-01-15T23:30:00Z", "Friday" — jeudi 23 h 30 UTC = vendredi 0 h 30 à Paris`
- Next at 23 30 in paris uses the local day to skip a workout done today — `WorkoutQueryTests.Next_at_23_30_in_paris_uses_the_local_day_to_skip_a_workout_done_today`
- Next comes back to the same workout a week later when it is the only one — `WorkoutQueryTests.Next_comes_back_to_the_same_workout_a_week_later_when_it_is_the_only_one`
- Next returns 204 without scheduled workout — `WorkoutQueryTests.Next_returns_204_without_scheduled_workout`
- Invalid scope returns 400 — `WorkoutQueryTests.Invalid_scope_returns_400`
- Someone elses private workout is 404 everywhere — `WorkoutRulesTests.Someone_elses_private_workout_is_404_everywhere`
- Global and public workouts are visible but only editable with rights — `WorkoutRulesTests.Global_and_public_workouts_are_visible_but_only_editable_with_rights`
- Global workout requires the permission global exercises and global tags — `WorkoutRulesTests.Global_workout_requires_the_permission_global_exercises_and_global_tags`
- Private exercise in a public workout returns 409 on create update and publish — `WorkoutRulesTests.Private_exercise_in_a_public_workout_returns_409_on_create_update_and_publish`
- Deleted exercise cannot be added but is kept by id and flagged — `WorkoutRulesTests.Deleted_exercise_cannot_be_added_but_is_kept_by_id_and_flagged`
- Exercise count must be between 1 and 30 (2 cas) — `WorkoutRulesTests.Exercise_count_must_be_between_1_and_30`
  - `0`
  - `31`
- Same exercise may appear twice and order follows the array — `WorkoutRulesTests.Same_exercise_may_appear_twice_and_order_follows_the_array`
- Target bounds are enforced (6 cas) — `WorkoutRulesTests.Target_bounds_are_enforced`
  - `0, 10, 60`
  - `21, 10, 60`
  - `3, 0, 60`
  - `3, 101, 60`
  - `3, 10, -1`
  - `3, 10, 901`
- Deleted workout is invisible — `WorkoutRulesTests.Deleted_workout_is_invisible`
