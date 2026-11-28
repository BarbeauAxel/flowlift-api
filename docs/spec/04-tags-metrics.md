# 04 — Libellés et métriques

## Libellés (`/tags`, tag OpenAPI « Tags »)

**Toutes les routes exigent un jeton.**

- **Nature** : un libellé est **global** (`created_by_user_id = NULL`, catalogue officiel : les 12 libellés
  `Muscle` du seed) ou **personnel** (à un utilisateur).
- **Type** : `Muscle`, `Equipment` ou `Other`.
- **Visibilité** (règle centralisée, `TagVisibility`) : un libellé est visible par moi s'il est **global ou à
  moi**. Cette règle s'applique **partout où un contenu expose ses libellés** :
  - exercices (liste, détail, lignes de programme), programmes, séances et exercices de séance ;
  - filtres `tagIds` des listes.

  Mes libellés privés posés sur mon exercice public ne sont jamais visibles pour les autres.
- **Poser un libellé** sur un contenu (exercice, programme, séance, exercice de séance) : il doit être visible
  par moi, et **global pour un contenu global**. Sinon 400 `invalid_tags`.
- **Unicité, sans tenir compte de la casse** (index `(created_by_user_id, lower(label)) NULLS NOT DISTINCT`) :
  - un libellé personnel ne peut porter le nom ni d'un libellé global ni d'un de mes libellés ;
  - un libellé global ne peut porter le nom d'un autre libellé global ;
  - deux utilisateurs peuvent avoir le même libellé personnel.
- **Suppression d'un utilisateur** : ses libellés personnels sont supprimés en cascade. Ils ne deviennent pas
  globaux.

Forme : `{ "id": uuid, "label": string, "type": "Muscle" | "Equipment" | "Other", "isGlobal": bool }`.

### `GET /tags?type=`

- **Contenu** : les libellés globaux et les miens, jamais ceux des autres.
- **Tri** : par type, dans l'ordre de l'énumération (**Muscle, Equipment, Other**, et non alphabétique), puis par
  libellé.
- **`type`** facultatif (nom exact ou entier) : filtre sur ce type.
- **Réponse** : 200, un tableau non paginé.

### `POST /tags`

- **Corps** : `{ "label": string, "type": "Muscle" | "Equipment" | "Other", "isGlobal"?: bool }`.
- **Validation (400)** :
  - `label` non vide une fois les espaces retirés, 64 caractères au plus ; enregistré sans les espaces de début et
    de fin (« pectoraux  » → « pectoraux ») ;
  - `type` obligatoire et connu.
- **Contrôles métier** :
  - `isGlobal: true` sans `tags.manage_global` → **403 `global_forbidden`** ;
  - doublon, sans tenir compte de la casse, avec un libellé global ou un des miens (pour un libellé global : avec
    un autre libellé global) → **409 `tag_exists`**, y compris en cas de course sur l'index unique.
- **Réponse** : **201**, `Location: /tags/{id}`, corps : le libellé.

### `PATCH /tags/{id}`

- **Corps** : `{ "label"?: string, "type"?: TagType }`.
- **Validation** : `label` fourni non vide et de 64 caractères au plus ; `type` connu.
- **Droits** :
  - libellé ni global ni à moi → **404 `tag_not_found`** ;
  - global sans `tags.manage_global` → **403 `global_forbidden`**.
- **Renommage** : un renommage qui créerait un doublon (même règle, en excluant le libellé lui-même) → **409
  `tag_exists`**.
- **Réponse** : 200, le libellé.

### `DELETE /tags/{id}`

- **Droits** : les mêmes que le PATCH (404 `tag_not_found`, 403 `global_forbidden`).
- **Libellé dernier d'un exercice** (non supprimé) → **409 `tag_required_by_exercise`**, rien n'est supprimé :

  ```json
  {
    "status": 409,
    "code": "tag_required_by_exercise",
    "detail": "Ce libellé est le seul de certains exercices : ajoutez-leur un autre libellé avant de le supprimer.",
    "exercises": [{ "id": "…", "label": "Public de Bob" }],
    "otherPrivateCount": 1
  }
  ```

  - `exercises` : seulement les exercices bloquants **que je vois** (globaux, publics, les miens), triés par
    libellé ;
  - `otherPrivateCount` : **nombre** des exercices bloquants **privés des autres**, dont le nom n'est **jamais**
    renvoyé.
- **Sinon** : 204. Le libellé est retiré des exercices, programmes, séances et exercices de séance (cascade sur
  les tables de liaison), puis supprimé.
- **Programmes et séances** : ils peuvent rester sans libellé.

## Métriques (`/metrics`, tag OpenAPI « Metrics »)

- **Nature** : grandeurs mesurées sur une série. Dans le seed : `weight` (Poids, kg), `duration` (Durée, s),
  `distance` (Distance, m). Le nombre de répétitions n'est pas une métrique : c'est `Set.reps`.
- **Retrait d'un exercice** : il est refusé si la métrique est déjà renseignée dans ses séries (409
  `metric_in_use`, 03-exercises.md).
- **Base** : une métrique utilisée par un exercice ne peut pas être supprimée (FK `Restrict`).

### `GET /metrics`

Jeton exigé. 200, un tableau `[{ "id", "key", "label", "unit" }]`, trié par `key`. Lecture seule.

## Codes d'erreur

| Code | Statut | Quand |
| --- | --- | --- |
| `tag_not_found` | 404 | PATCH ou DELETE d'un libellé ni global ni à moi |
| `global_forbidden` | 403 | Créer, modifier ou supprimer un libellé global sans `tags.manage_global` |
| `tag_exists` | 409 | Doublon, sans tenir compte de la casse, à la création ou au renommage |
| `tag_required_by_exercise` | 409 | Suppression du dernier libellé d'un exercice |
| `invalid_tags` | 400 | Libellé inaccessible posé sur un contenu (exercices, programmes, séances) |

## Version Laravel

Mêmes routes, mêmes réponses, mêmes codes. Points d'implémentation :

- **Règle centralisée** : `App\Support\Visibility\TagVisibility`, utilisée de trois façons :
  - portée Eloquent `Tag::visibleTo($userId)` ;
  - condition SQL `TagVisibility::sql('t')`, pour les projections et le filtre `tagIds` ;
  - `TagVisibility::resolve()`, pour poser des libellés (`invalid_tags`).
- **`type` dans un corps JSON** : nom sans tenir compte de la casse (`"equipment"`) ou entier (`2`), comme
  `JsonStringEnumConverter`. En query string (`GET /tags?type=`), nom exact ou entier.
- **Course sur l'index unique** : l'insertion a lieu dans un point de sauvegarde, et l'échec est traduit en
  `tag_exists` (testé).
- **Suppression** : le contrôle des exercices bloquants puis la suppression ne sont pas atomiques, comme en C#.

## Règles sans test

- **Codes** : `tag_not_found` (le 404 est testé, pas son `code`).
- **Création et renommage** :
  - renommage en doublon → `tag_exists` ;
  - libellé global en doublon d'un autre libellé global ;
  - un libellé global qui porte le même nom que le libellé personnel d'un utilisateur est accepté ;
  - course sur l'index unique traduite en `tag_exists`.
- **Suppression** :
  - un libellé qui n'est le dernier que d'exercices **supprimés logiquement** ne bloque pas ;
  - libellé global supprimé par l'admin quand aucun exercice n'est bloqué ;
  - retrait des programmes et des exercices de séance (seuls les exercices et les séances sont vérifiés).
- **Liste** : filtre `type` donné en entier.

## Cas de test existants

- My private tag on my public exercise is invisible to others — `TagPrivacyTests.My_private_tag_on_my_public_exercise_is_invisible_to_others`
- Blocked global tag deletion never names other users private exercises — `TagPrivacyTests.Blocked_global_tag_deletion_never_names_other_users_private_exercises`
- List contains global and my tags sorted by type then label — `TagTests.List_contains_global_and_my_tags_sorted_by_type_then_label`
- Duplicate of a global tag ignoring case returns 409 (2 cas) — `TagTests.Duplicate_of_a_global_tag_ignoring_case_returns_409`
  - `"PECTORAUX" — global du seed`
  - `"pectoraux "`
- Duplicate of my own tag returns 409 but another user may use the label — `TagTests.Duplicate_of_my_own_tag_returns_409_but_another_user_may_use_the_label`
- Global tag requires the permission — `TagTests.Global_tag_requires_the_permission`
- Rename and retype my tag but not someone elses — `TagTests.Rename_and_retype_my_tag_but_not_someone_elses`
- Deleting the only tag of an exercise returns 409 with the exercises — `TagTests.Deleting_the_only_tag_of_an_exercise_returns_409_with_the_exercises`
- Deleting a tag removes it from exercises and sessions — `TagTests.Deleting_a_tag_removes_it_from_exercises_and_sessions`
- Metrics are listed — `TagTests.Metrics_are_listed`
