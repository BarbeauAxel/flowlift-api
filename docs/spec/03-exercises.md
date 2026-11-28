# 03 — Exercices

**Groupe** : `/exercises`, tag OpenAPI « Exercises ». **Toutes les routes exigent un jeton.**

## Règles de visibilité et de droits

Ces règles sont centralisées en un seul endroit (`ExerciseVisibility`).

- **Visible par moi** : non supprimé (`deleted_at IS NULL`) **ET** (`is_global` OU `is_public` OU
  `created_by_user_id = moi`).
- **Invisible → 404 `exercise_not_found`**, **jamais 403**, en lecture, modification, suppression, like, unlike
  et image. Le 404 ne révèle pas l'existence de l'exercice.
- **Modifiable par moi** : je l'ai créé, **ou** il est global et j'ai `exercises.manage_global`.
  - visible mais non modifiable (public d'un autre, ou global sans la permission) → **403
    `exercise_forbidden`** ;
  - les droits de modification valent aussi pour la suppression et l'image.
- **Exercice global** (catalogue officiel) :
  - toujours public, **sans créateur** (`created_by_user_id = NULL`, `createdBy: null`, `isMine: false`, même pour
    l'admin qui l'a créé) ;
  - **n'utilise que des libellés globaux**.
- **Libellés exposés** : seulement ceux que le lecteur peut voir, globaux et les siens (04-tags-metrics.md). Mes
  libellés privés posés sur mon exercice public restent invisibles pour les autres.
- **Retour en privé** : repasser un exercice public en privé est permis, sauf s'il est **utilisé par d'autres** :
  - dans un **programme non supprimé** d'un autre utilisateur (programmes globaux compris) ;
  - ou dans une **séance** d'un autre utilisateur.

  Dans ce cas : **409 `exercise_used_by_others`**. Sa suppression reste possible.
- **Exercice supprimé** :
  - les programmes et séances qui l'utilisent le chargent toujours, avec `isDeleted: true` ;
  - il ne peut plus être ajouté à un programme ni à une nouvelle séance.

## Forme d'un exercice

Élément de liste (`ExerciseResponse`) :

```json
{
  "id": "019…",
  "label": "Développé couché",
  "difficulty": 2,
  "tags": [{ "id": "…", "label": "Pectoraux", "type": "Muscle" }],
  "metrics": [{ "id": "…", "key": "weight", "label": "Poids", "unit": "kg" }],
  "imageUrl": "https://…/2026/01/….webp",
  "likesCount": 12,
  "likedByMe": true,
  "isGlobal": true,
  "isPublic": true,
  "isMine": false
}
```

- **`tags`** : seulement ceux que je peux voir, **triés par libellé**.
- **`metrics`** : triées par `key`.
- **`imageUrl`** : URL de l'image principale, ou `null`.

Détail (`ExerciseDetailResponse`) : les mêmes champs, dans le même ordre, puis :

- **`pictures`** : `[{ "id", "url" }]`, toutes les photos rattachées à l'exercice (image principale comprise),
  triées par date de création ;
- **`createdBy`** : `{ "id", "username" }`, ou `null` (exercice global, ou créateur qui a supprimé son compte).

## `GET /exercises?search=&tagIds=&scope=&sort=&page=&pageSize=`

- **`search`** (100 caractères au plus) :
  - **insensible à la casse et aux accents** : `f_unaccent(lower(label))` contient `f_unaccent(lower(search))`.
    « developpe », « DÉVELOPPÉ » et « dEvElOpPe » trouvent « Développé couché » ;
  - le texte est cherché **littéralement** : `%` et `_` ne sont pas des jokers ;
  - les espaces au début et à la fin sont ignorés ;
  - une recherche vide équivaut à une absence de recherche.
- **`tagIds`** (répétable : `tagIds=a&tagIds=b`, 10 au plus) : exercices qui ont **tous** ces libellés, parmi
  ceux que **je peux voir**. Filtrer par le libellé privé d'un autre ne renvoie rien.
- **`scope`** (texte, sans tenir compte de la casse) :

  | Valeur | Résultat |
  | --- | --- |
  | `all` (défaut) | Tout ce que je vois |
  | `mine` | Créés par moi |
  | `global` | Catalogue officiel |
  | `public` | Publics **et non globaux** (la communauté) |

- **`sort`** (texte, sans tenir compte de la casse) :

  | Valeur | Ordre |
  | --- | --- |
  | `popular` (défaut) | `likesCount` décroissant, puis libellé, puis Id |
  | `alpha` | Libellé, puis Id |
  | `recent` | `createdAt` décroissant, puis Id décroissant |

- **Pagination** : voir 00-conventions.md. Une valeur de `scope` ou de `sort` inconnue, ou numérique, donne 400.
- **Réponse** : 200 `{ items: ExerciseResponse[], page, pageSize, totalCount }`.
- **Coût** : **deux requêtes SQL** (total + page) quelle que soit la taille de la page. Libellés, métriques,
  image et `likedByMe` sont projetés dans la même requête (pas de N+1).

## `GET /exercises/{id}`

200 `ExerciseDetailResponse`, ou 404 `exercise_not_found` si l'exercice est invisible.

## `POST /exercises`

- **Corps** : `{ "label": string, "difficulty": 1-5, "tagIds": uuid[], "metricIds"?: uuid[], "isPublic": bool,
  "isGlobal"?: bool }`.
- **Validation (400, clé du champ)** :
  - `label` non vide une fois les espaces retirés, 128 caractères au plus (enregistré sans les espaces de début
    et de fin) ;
  - `difficulty` de 1 à 5 ;
  - `tagIds` : **1 à 20** libellés ;
  - `metricIds` : 0 à 10 métriques. Un exercice au poids du corps n'en a aucune : les reps sont dans la série.
- **Contrôles métier, dans l'ordre** :
  1. `isGlobal: true` sans `exercises.manage_global` → **403 `global_forbidden`**.
  2. Libellés : chacun doit être visible par moi (global ou à moi), et **global seulement** pour un exercice
     global. Sinon **400 `invalid_tags`** (« Libellé inconnu ou inaccessible. », ou « Un contenu global
     n'utilise que des libellés globaux. »). Les doublons d'Id sont ignorés.
  3. Métriques : chacune doit exister, sinon **400 `invalid_metrics`**.
- **Enregistrement** :
  - exercice global : `isPublic` forcé à `true`, et **pas de créateur** ;
  - sinon, le créateur, c'est moi.
- **Réponse** : **201**, en-tête `Location: /exercises/{id}`, corps : le détail.

## `PATCH /exercises/{id}`

- **Corps** : `{ "label"?, "difficulty"?, "tagIds"?, "metricIds"?, "isPublic"? }`. Un champ absent ou `null` ne
  change rien.
- **Validation** : celle de la création pour chaque champ fourni ; `tagIds`, s'il est fourni, contient 1 à 20 Id.
- **Droits** : invisible → 404 ; non modifiable → 403 `exercise_forbidden`.
- **Règles** :
  - `isPublic: false` sur un exercice **global** → **400 `global_must_be_public`** ;
  - `isPublic: false` sur un exercice public **utilisé par d'autres** → **409 `exercise_used_by_others`** ;
  - `tagIds` : remplacement complet. Mêmes règles qu'à la création (`invalid_tags`, global seulement si
    l'exercice est global) ;
  - `metricIds` : remplacement complet (`invalid_metrics`). **Retirer une métrique déjà renseignée dans une série
    de cet exercice** (une `SetValue`) → **409 `metric_in_use`**. En ajouter reste possible.
- **Horodatage** : `updatedAt` est toujours mis à jour, même si seuls les libellés ou les métriques changent.
- **Réponse** : 200, le détail.

## `DELETE /exercises/{id}`

204, **suppression logique**. Mêmes droits que la modification (404 si invisible, 403 si non modifiable). Il
devient invisible, même pour son créateur, mais reste chargé dans l'historique.

## Likes

### `PUT /exercises/{id}/like`

- **Réponse** : 204, **idempotent** : liker deux fois, c'est un seul like. Un exercice invisible (ou supprimé)
  donne 404.
- **Concurrence** : `INSERT … ON CONFLICT DO NOTHING`, puis `likes_count = likes_count + 1` **seulement si une
  ligne a été insérée**, dans la même transaction. Il n'y a jamais de lecture suivie d'une écriture : 20
  utilisateurs qui likent en parallèle (deux fois chacun) donnent exactement `likesCount = 20`.

### `DELETE /exercises/{id}/like`

- **Réponse** : 204, idempotent. Unliker sans like : 204.
- **Effet** : suppression de mon like, puis `likes_count - 1` **seulement si une ligne a été supprimée et si le
  compteur est positif** (jamais sous 0), dans la même transaction.
- **Exercice devenu invisible** (repassé en privé) : retirer mon like reste possible. **Sans like**, un exercice
  invisible donne 404.

## Image principale

### `PUT /exercises/{id}/image`

- **Envoi** : multipart, champ `file`. Traitement commun (00-conventions.md) : **1024 px** au plus, WebP, sans
  métadonnées.
- **Droits** : ceux de la modification (404 ou 403).
- **Erreurs** : `file_too_large` (413), `unsupported_image_type` (400).
- **Effet** : crée une `Picture` (`exerciseId`, `uploadedByUserId` = moi), en fait l'image principale
  (`exercises.image_picture_id`), et **supprime l'ancienne** (ligne puis fichier).
- **Réponse** : 200 `{ "imageUrl": "…" }`.

### `DELETE /exercises/{id}/image`

204. Supprime l'image principale (ligne puis fichier). Sans image : 204.

## Codes d'erreur

| Code | Statut | Quand |
| --- | --- | --- |
| `exercise_not_found` | 404 | Exercice invisible ou supprimé |
| `exercise_forbidden` | 403 | Exercice visible mais non modifiable par moi |
| `global_forbidden` | 403 | Création d'un exercice global sans la permission |
| `global_must_be_public` | 400 | Exercice global repassé en privé |
| `exercise_used_by_others` | 409 | Exercice utilisé par d'autres repassé en privé |
| `invalid_tags` | 400 | Libellé inconnu, d'un autre, ou non global pour un exercice global |
| `invalid_metrics` | 400 | Métrique inconnue |
| `metric_in_use` | 409 | Retrait d'une métrique déjà renseignée dans des séries |
| `file_too_large` | 413 | Image de plus de 5 Mo |
| `unsupported_image_type` | 400 | Image dans un format refusé ou illisible |

Voir aussi `GET /exercises/{id}/last-performance` dans 06-sessions.md.

## Version Laravel

Mêmes routes, mêmes réponses, mêmes codes. Points d'implémentation et écarts :

- **Règles centralisées** :
  - visibilité : portée `Exercise::visibleTo($userId)` (avec `SoftDeletes`) ;
  - modification : `ExercisePolicy::update` (créateur, ou global avec `exercises.manage_global`) ;
  - libellés : `TagVisibility` (04-tags-metrics.md).
- **Coût SQL** :
  - liste : deux requêtes, comme en C# ;
  - détail : **une seule requête** (trois en C#) : photos et créateur sont des sous-requêtes de la même
    projection (`ExerciseProjection`). La réponse est identique.
- **Ordres de départage** : libellés, métriques et photos ont en plus l'Id comme dernier critère de tri. La
  réponse ne change que pour des ex aequo, que la version C# laissait dans un ordre indéterminé.
- **`tagIds` en query string** : lu dans la query string brute (PHP ne garde que la dernière valeur d'une clé
  répétée sans `[]`). Le filtre « tous ces libellés » est écrit comme un `EXISTS` par libellé, avec le même
  résultat.
- **Erreurs de type** : un GUID invalide (`tagIds=abc`, `metricIds: ["x"]`), un booléen ou un entier mal typé
  (`"isPublic": "oui"`, `"difficulty": "2"`) donnent un 400 de **validation** avec la clé du champ (`tagIds[0]`).
  La version C# répondait un 400 de liaison, sans `errors`.
- **Longueur du nom** : comptée en caractères Unicode, comme PostgreSQL, et non en unités UTF-16 comme .NET. Un
  nom de 128 émojis est donc accepté.
- **Concurrence des likes** : le test lance **40 processus PHP séparés**, chacun avec sa connexion PostgreSQL, qui
  passent par le vrai noyau HTTP et partent ensemble (barrière). La version C# envoyait 40 requêtes en parallèle
  dans le même processus. Ce test (`tests/Concurrency`) valide ses données en base hors transaction, puis les
  supprime.
- **Test « exercice utilisé par d'autres »** : le programme est créé par factory, et « reste chargé » est vérifié
  sur la relation Eloquent. La route des programmes arrive avec la phase des programmes.

## Règles sans test

- **Codes** : `global_must_be_public` (repasser un exercice global en privé).
- **Libellés** : un exercice global n'accepte que des libellés globaux (`invalid_tags` à la création et au PATCH).
- **Écriture** :
  - mise à jour de `updatedAt` quand seuls les libellés ou les métriques changent ;
  - suppression d'un exercice global par l'admin.
- **Likes** : like d'un exercice supprimé → 404 ; plancher du compteur à 0 (si le compteur et les lignes
  divergeaient).
- **Images** : `DELETE /exercises/{id}/image` sans image ; image de plus de 5 Mo et image illisible sur cette
  route (testées seulement sur l'avatar).
- **Recherche** : recherche vide ou faite seulement d'espaces ; limite de 10 `tagIds` et de 100 caractères de
  `search`.
- **Retour en privé** : un exercice utilisé seulement dans une **séance** d'un autre (seul le cas du programme est
  testé), ou dans un programme global.

## Cas de test existants

- Liking twice counts once and unliking without like is silent — `ExerciseLikeTests.Liking_twice_counts_once_and_unliking_without_like_is_silent`
- Twenty parallel likes from twenty users count exactly twenty — `ExerciseLikeTests.Twenty_parallel_likes_from_twenty_users_count_exactly_twenty`
- Like can be removed after the exercise became private — `ExerciseLikeTests.Like_can_be_removed_after_the_exercise_became_private`
- Search ignores case and accents (3 cas) — `ExerciseListTests.Search_ignores_case_and_accents`
  - `"developpe"`
  - `"DÉVELOPPÉ"`
  - `"dEvElOpPe"`
- Search treats like wildcards literally — `ExerciseListTests.Search_treats_like_wildcards_literally`
- Tag filter requires all tags — `ExerciseListTests.Tag_filter_requires_all_tags`
- Each scope returns the expected exercises — `ExerciseListTests.Each_scope_returns_the_expected_exercises`
- Each sort orders the results — `ExerciseListTests.Each_sort_orders_the_results`
- Pagination returns pages and total — `ExerciseListTests.Pagination_returns_pages_and_total`
- List item has the expected shape — `ExerciseListTests.List_item_has_the_expected_shape`
- Invalid query returns 400 (4 cas) — `ExerciseListTests.Invalid_query_returns_400`
  - `"scope=inconnu"`
  - `"sort=hasard"`
  - `"pageSize=101"`
  - `"page=0"`
- List runs a constant number of sql queries — `ExerciseListTests.List_runs_a_constant_number_of_sql_queries`
- Someone elses private exercise is 404 for read update delete like and image — `ExerciseVisibilityTests.Someone_elses_private_exercise_is_404_for_read_update_delete_like_and_image`
- Global and public exercises are visible to everyone — `ExerciseVisibilityTests.Global_and_public_exercises_are_visible_to_everyone`
- Deleted exercise is invisible even to its owner — `ExerciseVisibilityTests.Deleted_exercise_is_invisible_even_to_its_owner`
- Public exercise of someone else is visible but not editable — `ExerciseVisibilityTests.Public_exercise_of_someone_else_is_visible_but_not_editable`
- Global exercise needs the permission to be edited — `ExerciseVisibilityTests.Global_exercise_needs_the_permission_to_be_edited`
- Making a public exercise private again is allowed — `ExerciseVisibilityTests.Making_a_public_exercise_private_again_is_allowed`
- Create returns 201 with location and details — `ExerciseWriteTests.Create_returns_201_with_location_and_details`
- Bodyweight exercise can have no metric — `ExerciseWriteTests.Bodyweight_exercise_can_have_no_metric`
- Invalid body returns 400 (3 cas) — `ExerciseWriteTests.Invalid_body_returns_400`
  - `"""{"label":"X","difficulty":2,"tagIds":[],"isPublic":false}""", "tagIds"`
  - `"""{"label":"","difficulty":2,"tagIds":["00000000-0000-7000-8000-000400000001"],"isPublic":false}""", "label"`
  - `"""{"label":"X","difficulty":6,"tagIds":["00000000-0000-7000-8000-000400000001"],"isPublic":false}""", "difficulty"`
- Someone elses private tag returns 400 — `ExerciseWriteTests.Someone_elses_private_tag_returns_400`
- Own private tag is accepted — `ExerciseWriteTests.Own_private_tag_is_accepted`
- Unknown metric returns 400 — `ExerciseWriteTests.Unknown_metric_returns_400`
- Global exercise requires the permission — `ExerciseWriteTests.Global_exercise_requires_the_permission`
- Patch changes only provided fields — `ExerciseWriteTests.Patch_changes_only_provided_fields`
- Removing a metric already used in sets returns 409 — `ExerciseWriteTests.Removing_a_metric_already_used_in_sets_returns_409`
- Deleted exercise is still loaded by sessions that use it — `ExerciseWriteTests.Deleted_exercise_is_still_loaded_by_sessions_that_use_it`
- Exercise image is processed replaced and deleted — `ExerciseWriteTests.Exercise_image_is_processed_replaced_and_deleted`
- Image of a public exercise of someone else is forbidden — `ExerciseWriteTests.Image_of_a_public_exercise_of_someone_else_is_forbidden`
- Exercise used by others cannot become private but stays loaded if data says so — `WorkoutRulesTests.Exercise_used_by_others_cannot_become_private_but_stays_loaded_if_data_says_so`
