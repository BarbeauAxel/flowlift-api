# 06 — Séances

**Groupe** : `/sessions`, tag OpenAPI « Sessions ». **Toutes les routes exigent un jeton, et une séance n'est
jamais visible que par son propriétaire** : la séance d'un autre donne **404 `session_not_found`**, en lecture
comme en écriture.

C'est la fonction centrale de l'appli : **une séance est saisie hors ligne sur le téléphone, puis synchronisée
en une fois**. L'appli génère elle-même **tous les Id** : séance, exercices de séance, séries.

## Modèle

- **Séance** : `workoutId` (programme d'origine, ou `null` pour une séance libre), `name`, `startedAt`,
  `endedAt` (`null` tant qu'elle est **en cours**), `feedback`, `score` (toujours `null`, formule à venir) et
  des libellés.
- **Exercices de séance** (`SessionExercise`) : `exerciseId`, `order`, `feedback`, des libellés, et des
  séries. Un même exercice peut apparaître plusieurs fois.
- **Série** (`Set`) :
  - `order` ;
  - `type` : `Normal` (défaut), `Warmup`, `Drop` ou `Failure` ;
  - `reps`, `null` pour une série sans répétitions (gainage, cardio) ;
  - des valeurs `{ metricId, value }`, au plus une par métrique.

## Volume (règle commune)

- **Calcul** : volume en kg = Σ `reps × valeur` des valeurs de série dont la métrique a la clé **`weight`**.
- **Exclusions** : séries **`Warmup`** et séries **sans `reps`**. Les séries `Drop` et `Failure` comptent.
- **Un seul endroit** (`TrainingVolume`) : il sert à `/me/stats`, à `lastSession` des programmes, à la liste et
  au détail des séances (par exercice et au total) et au résumé de la semaine.
- **Coût** : toujours calculé en SQL, sans charger les séances en mémoire.

## `PUT /sessions/{id}` (synchronisation)

**Crée ou remplace entièrement** la séance `{id}`.

### Corps

```json
{
  "workoutId": "…" ,
  "name": "Push",
  "startedAt": "2026-11-27T18:00:00+01:00",
  "endedAt": "2026-11-27T19:10:00+01:00",
  "feedback": "Bonne séance",
  "tagIds": ["…"],
  "exercises": [
    {
      "id": "<id de la ligne>",
      "exerciseId": "…",
      "feedback": null,
      "tagIds": [],
      "sets": [
        { "id": "<id de la série>", "type": "Warmup", "reps": 10, "values": [{ "metricId": "…", "value": 40 }] }
      ]
    }
  ]
}
```

- **Ordre** : l'ordre des exercices et des séries est **leur position dans les tableaux** (`order` à partir
  de 1).
- **Champs facultatifs** : `workoutId`, `name`, `endedAt`, `feedback`, `tagIds`, `exercises` (absent = aucun
  exercice), et `type`, `reps`, `values`, `tagIds` dans les lignes.
- **`score`** et tout autre champ inconnu sont ignorés.

### Validation (400, clé du champ)

- **Dates** :
  - `startedAt` obligatoire, **pas dans le futur**, avec une tolérance de **5 minutes** ;
  - `endedAt`, s'il est fourni : pas dans le futur (même tolérance), **≥ `startedAt`**, et **durée ≤ 24 h**.
- **Textes et libellés** : `name` de 128 caractères au plus, `feedback` de 1000 au plus (séance et lignes),
  `tagIds` 20 au plus (séance et lignes).
- **Lignes** : 0 à **50 exercices** ; par ligne, `id` et `exerciseId` non vides, **50 séries** au plus.
- **Séries** : `id` non vide, `type` connu, `reps` de **0 à 1000**, **10 valeurs** au plus, **une seule valeur
  par métrique** ; chaque valeur a un `metricId` non vide et **3 décimales au plus** (`numeric(10,3)`).
- **Unicité dans la requête** : tous les `id` d'exercices de séance et de séries sont **distincts**.

### Contrôles métier, dans l'ordre

1. **Séance d'un autre** utilisateur → **404 `session_not_found`**.
2. **Id déjà utilisé ailleurs** : un `id` d'exercice de séance ou de série déjà utilisé par **une autre séance**
   (de n'importe qui) → **409 `id_conflict`**. Une création simultanée qui viole une clé unique donne aussi
   `id_conflict`.
3. **`workoutId`** : un programme **visible par moi et non supprimé**, sauf s'il était **déjà** celui de cette
   séance. Un programme supprimé depuis reste alors accepté. Sinon **400 `invalid_workout`**.
4. **`exerciseId`** :
   - un exercice **nouveau dans cette séance** doit être visible et **non supprimé** ;
   - un exercice **déjà présent** dans la version enregistrée reste accepté, même supprimé ou devenu invisible
     (corriger une vieille séance doit rester possible) ;
   - sinon **400 `invalid_exercises`**, avec l'extension `exerciseIds`.
5. **Valeurs** :
   - chaque `metricId` doit être une **métrique de l'exercice** de la ligne, sinon **400 `invalid_metric`** ;
   - elle doit respecter ses **bornes** (incluses), sinon **400 `value_out_of_range`** (« Valeur hors bornes pour
     « {clé} » : de {min} à {max}. ») :

     | Métrique | Bornes |
     | --- | --- |
     | `weight` (kg) | 0 à 1000 |
     | `duration` (s) | 0 à 86 400 |
     | `distance` (m) et toute autre | 0 à 1 000 000 |

   Les deux codes portent les extensions `sessionExerciseId` et `metricId`.
6. **Libellés** (séance et lignes) : **visibles par moi** (globaux ou à moi), sinon **400 `invalid_tags`**.

### Enregistrement

Tout se passe **dans une seule transaction**.

- **`name`** :
  - texte fourni, sans les espaces de début et de fin ;
  - sinon le **nom du programme** (même supprimé, s'il était déjà celui de la séance) ;
  - sinon **« Séance libre »**.
- **Dates** : `startedAt` et `endedAt` sont convertis en **UTC** (`18:00+01:00` → `17:00Z`).
- **Textes vides** : `feedback` vide ou blanc devient `null`. `score` reste toujours `null`.
- **Remplacement** :
  - les lignes et séries **existantes gardent leur Id**, et sont mises à jour en place (exercice, ordre,
    feedback, type, reps) ;
  - les **absentes sont supprimées**, les **nouvelles créées** ;
  - une **série** peut **changer d'exercice** dans la même séance : même Id, déplacée vers une autre ligne, y
    compris quand son ancienne ligne est supprimée dans le même envoi ;
  - les valeurs sont synchronisées par métrique (ajout, modification, suppression) ;
  - les libellés sont synchronisés.
- **Idempotence** :
  - l'état demandé est comparé à l'état enregistré, et **seules les différences sont écrites** ;
  - **renvoyer exactement le même corps n'écrit rien** : aucun INSERT, UPDATE ni DELETE, `updatedAt` inchangé
    partout ;
  - `80.000` et `80` sont égaux, et une date égale à un autre décalage près aussi.
- **`updatedAt` de la séance** : si seuls des exercices ou des séries changent, il est quand même mis à jour.
- **En cours puis terminée** : une séance peut être envoyée en cours (`endedAt: null`), puis renvoyée terminée.

### Réponse

- **Création** : **201**, `Location: /sessions/{id}`, corps : le détail.
- **Remplacement** : **200**, corps : le détail. C'est aussi le cas d'un renvoi identique.

## `GET /sessions/{id}`

200, la séance complète :

```json
{
  "id": "…", "name": "Séance libre", "workoutId": null,
  "startedAt": "…", "endedAt": "…", "durationSeconds": 4500,
  "feedback": "Bonne séance", "score": null,
  "tags": [{ "id": "…", "label": "…", "type": "Other" }],
  "photoUrl": null,
  "volumeKg": 720.0,
  "exercises": [
    {
      "id": "<ligne>", "order": 1,
      "exercise": { "id": "…", "label": "Développé couché", "imageUrl": null, "metrics": [ … ], "isDeleted": false },
      "feedback": null,
      "tags": [],
      "volumeKg": 720.0,
      "sets": [
        { "id": "…", "order": 1, "type": "Warmup", "reps": 10, "values": [{ "metricId": "…", "value": 40.000 }] }
      ]
    }
  ]
}
```

- **`durationSeconds`** : `endedAt − startedAt`, arrondie à la seconde ; `null` si la séance est en cours.
- **`exercises`** : triés par `order` (puis par Id) ; leurs séries par `order` (puis par Id) ; les valeurs par
  `metricId`.
- **`exercise`** : chargé même s'il a été **supprimé** (`isDeleted: true`) ou rendu invisible. Ses `metrics` sont
  triées par `key`.
- **Libellés** (séance et lignes) : seulement ceux que je vois, triés par libellé.
- **`photoUrl`** : URL de la photo de la séance, ou `null`.
- **Volumes** : `volumeKg` est calculé par exercice ; celui de la séance est la somme des volumes des
  exercices.
- **Coût** : **deux requêtes SQL** (séance, puis exercices avec séries et valeurs), quelle que soit la taille de
  la séance.

## `DELETE /sessions/{id}`

204, **suppression définitive**. La base supprime en cascade les exercices de séance, les séries, les valeurs,
les liaisons de libellés et la ligne de la photo ; le fichier de la photo est supprimé ensuite. La séance d'un
autre, ou une séance inexistante, donne 404 `session_not_found`.

## Photo de fin de séance

### `PUT /sessions/{id}/photo`

- **Envoi** : multipart, champ `file`. Traitement commun (00-conventions.md) : **1024 px** au plus, WebP, sans
  métadonnées (une photo 3000×2000 avec orientation EXIF est redressée et réduite).
- **Une photo par séance** : un nouvel envoi **remplace** la précédente (lignes puis fichiers supprimés).
- **Séance à synchroniser d'abord** : la séance doit exister et être à moi, sinon 404 `session_not_found`.
- **Erreurs** : `file_too_large` (413), `unsupported_image_type` (400).
- **Réponse** : 200 `{ "photoUrl": "…" }`.

### `DELETE /sessions/{id}/photo`

204. Supprime la ligne puis le fichier. Sans photo : 204. Séance d'un autre : 404.

## `GET /sessions?status=&from=&to=&workoutId=&page=&pageSize=`

- **Paramètres** :
  - **`status`** (texte, sans tenir compte de la casse) : `ended` (défaut, `endedAt` non nul), `inProgress`
    (`endedAt` nul) ou `all`. Toute autre valeur donne 400 ;
  - **`from` et `to`** : bornes **incluses** sur `startedAt`, de n'importe quel décalage (convertis en UTC) ;
    `to` ≥ `from` ;
  - **`workoutId`** : séances de ce programme.
- **Tri** : **`startedAt` décroissant**, puis Id décroissant.
- **Élément** :

  ```json
  {
    "id": "…", "name": "Push", "workoutId": "…",
    "startedAt": "…", "endedAt": "…", "durationSeconds": 3600,
    "exercisesCount": 1, "setsCount": 2, "volumeKg": 1640.0,
    "tags": [ … ], "photoUrl": null
  }
  ```

  - `durationSeconds` vaut `null` pour une séance en cours ;
  - `volumeKg` est calculé aussi pour une séance en cours ;
  - `tags` : seulement les libellés visibles.
- **Réponse** : 200 paginé `{ items, page, pageSize, totalCount }`, en **deux requêtes SQL**.

## `GET /sessions/calendar?month=AAAA-MM`

- **Paramètre** : `month` obligatoire, au format `AAAA-MM` (mois de 01 à 12), sinon 400.
- **Réponse** : 200 `[{ "date": "2026-10-25", "sessions": [{ "id", "name" }] }]`. Ce sont les jours du mois
  qui ont au moins une séance **terminée**, triés par date ; les séances de chaque jour sont triées par
  `startedAt`.
- **Fuseau** : le mois et les jours sont ceux de **mon fuseau** (`users.time_zone`), et une séance est rattachée
  au **jour local de son `startedAt`**.
  - Exemple, à Paris : lundi 26/10/2026 à 0 h 30, soit 25/10 à 23 h 30 UTC, est rattaché au 26/10.
  - Les changements d'heure sont respectés : le dimanche 25/10/2026, Paris passe de UTC+2 à UTC+1.

## `GET /sessions/week-summary`

- **Réponse** : 200 `{ "weekStart": "2026-10-26", "sessionsCount": 1, "weeklyGoal": 3, "volumeKg": 1640.0,
  "durationSeconds": 3600, "previousWeek": { "sessionsCount": 2, "volumeKg": 3280.0, "durationSeconds": 7200 }
  }`.
- **Semaine en cours** : du lundi au dimanche, dans **mon fuseau**, autour d'« aujourd'hui » (heure locale).
  `weekStart` en est le lundi.
- **Totaux** : séances **terminées** dont le `startedAt` tombe dans la semaine. La durée est la somme arrondie à
  la seconde, le volume suit la règle commune.
- **`previousWeek`** : les mêmes totaux pour la semaine précédente (flèches de tendance de l'accueil).
- **`weeklyGoal`** : mon objectif de séances par semaine.

## `GET /exercises/{id}/last-performance`

Tag OpenAPI « Exercises », jeton exigé. Sert à pré-remplir la séance en cours.

- **Séance retenue** : **ma** dernière séance **terminée** (par `startedAt`, puis par Id) qui contient cet
  exercice. Les séances en cours sont ignorées.
- **Réponse** : 200 `{ "sessionId": "…", "startedAt": "…", "sets": [{ "order": 1, "type": "Warmup", "reps": 12,
  "values": [{ "metricId": "…", "value": 40 }] }] }`.
  - **`sets`** : toutes les séries de toutes les occurrences de l'exercice dans cette séance, par ordre des
    lignes puis des séries, **renumérotées à partir de 1** ;
  - les valeurs sont triées par `metricId`.
- **Jamais fait** : **204**.
- **Pas de contrôle de visibilité** : il s'agit de mon propre historique.

## Codes d'erreur

| Code | Statut | Quand |
| --- | --- | --- |
| `session_not_found` | 404 | Séance d'un autre ou inexistante (lecture, sync, suppression, photo) |
| `id_conflict` | 409 | `id` d'exercice de séance ou de série déjà utilisé par une autre séance |
| `invalid_workout` | 400 | Programme invisible ou supprimé (et pas déjà celui de la séance) |
| `invalid_exercises` | 400 | Exercice nouveau dans la séance invisible ou supprimé (extension `exerciseIds`) |
| `invalid_metric` | 400 | Valeur dont la métrique n'est pas mesurée par l'exercice |
| `value_out_of_range` | 400 | Valeur hors des bornes de sa métrique |
| `invalid_tags` | 400 | Libellé non visible posé sur la séance ou une ligne |
| `file_too_large` | 413 | Photo de plus de 5 Mo |
| `unsupported_image_type` | 400 | Photo dans un format refusé ou illisible |

## Version Laravel

Mêmes routes, mêmes réponses, mêmes codes. Points d'implémentation et écarts :

- **Synchronisation** (`App\Actions\Sessions\SyncSession`) :
  - l'état enregistré est relu (`SessionState`), puis seules les différences sont écrites (`SessionWriter`) ;
  - un renvoi identique ne fait que des lectures : testé avec le journal des requêtes, sur l'action elle-même.
    Par la route HTTP, la seule écriture est celle de Sanctum, qui note l'usage du jeton (`last_used_at`) ; la
    version C# (JWT) n'en avait pas.
- **Course sur une nouvelle séance** : un verrou consultatif PostgreSQL par Id de séance
  (`pg_advisory_xact_lock`) sérialise deux envois simultanés de la même séance. Le premier crée (201), le second
  voit la séance créée et obtient le même corps (200). La version C# répondait 409 `id_conflict` au second ; ce
  code reste renvoyé pour un Id de ligne ou de série pris par une **autre** séance. Testé avec 2 et 8 processus
  séparés (`tests/Concurrency`).
- **Coût SQL** : liste en deux requêtes ; détail en deux requêtes (séance, puis exercices avec séries et valeurs en
  JSON), comme en C#.
- **« Aujourd'hui », mois et semaine** : `UserClock`, qui construit le calendrier une fois par requête, à partir
  du compte déjà chargé. Le résumé de la semaine tient en une requête SQL (trois en C#).
- **Décimaux** : valeurs et volumes en nombres JSON sous leur forme la plus courte (`40`, `247.625`). La version C#
  pouvait écrire `40.000`.
- **Valeur absente** dans `values` (écart volontaire) : chaque élément doit avoir un `value` explicite, nombre
  JSON. Absent ou `null` donne un 400 de validation sur sa clé (`exercises[0].sets[1].values[0].value`). La
  version C# prenait 0, valeur par défaut du `decimal` non nullable, ce qui enregistrait une série à 0 kg sans le
  dire. Une valeur qui n'est pas un nombre JSON donne 400 aussi.
- **Erreurs de type** (GUID invalide, `reps` en texte, `type` inconnu) : 400 de validation avec la clé du champ,
  comme pour les exercices et les programmes.

## Règles sans test

- **Validation** :
  - `endedAt` dans le futur ;
  - 50 séries par exercice ;
  - 10 valeurs par série ;
  - 3 décimales au plus ;
  - `id` en double dans une même requête ;
  - `feedback`, `name` et `tagIds` au-delà de leurs bornes.
- **Synchronisation** :
  - `id_conflict` lors d'une création simultanée de la même séance (course) ;
  - exercice déjà présent dans la séance et rendu **invisible** (privé d'un autre) entre deux envois ;
  - feedback blanc ramené à `null` ;
  - `type` par défaut `Normal` quand il est absent.
- **Photo** :
  - `DELETE /sessions/{id}/photo` (la route elle-même) ;
  - photo de plus de 5 Mo ou illisible sur cette route.
- **Liste** : filtre `to`, et `to` < `from` → 400.
- **`last-performance`** : exercice présent deux fois dans la séance (séries mises bout à bout et renumérotées).
- **Calendrier** : un mois vide renvoie `[]` ; seul le cas « 200 sans données » est testé, pas son contenu.

## Cas de test existants

- List filters by status dates and workout with correct volume — `SessionReadTests.List_filters_by_status_dates_and_workout_with_correct_volume`
- List and detail run a constant number of sql queries — `SessionReadTests.List_and_detail_run_a_constant_number_of_sql_queries`
- Calendar and week summary follow the user time zone across the october clock change — `SessionReadTests.Calendar_and_week_summary_follow_the_user_time_zone_across_the_october_clock_change`
- Calendar month format is validated — `SessionReadTests.Calendar_month_format_is_validated`
- Last performance returns the most recent finished session with the exercise — `SessionReadTests.Last_performance_returns_the_most_recent_finished_session_with_the_exercise`
- Photo is replaced and deleting the session cascades and removes the file — `SessionReadTests.Photo_is_replaced_and_deleting_the_session_cascades_and_removes_the_file`
- Photo of someone elses session is 404 — `SessionReadTests.Photo_of_someone_elses_session_is_404`
- Create returns 201 with the full session — `SessionSyncTests.Create_returns_201_with_the_full_session`
- Resending the same body writes nothing — `SessionSyncTests.Resending_the_same_body_writes_nothing`
- Replace adds removes reorders and moves lines and sets — `SessionSyncTests.Replace_adds_removes_reorders_and_moves_lines_and_sets`
- Session of another user is 404 — `SessionSyncTests.Session_of_another_user_is_404`
- Line or set id used by another session returns 409 — `SessionSyncTests.Line_or_set_id_used_by_another_session_returns_409`
- Session in progress then finished with workout name by default — `SessionSyncTests.Session_in_progress_then_finished_with_workout_name_by_default`
- Offset dates are stored in utc and score is ignored — `SessionSyncTests.Offset_dates_are_stored_in_utc_and_score_is_ignored`
- Value with a metric the exercise does not measure returns 400 — `SessionSyncTests.Value_with_a_metric_the_exercise_does_not_measure_returns_400`
- Value out of bounds returns 400 (3 cas) — `SessionSyncTests.Value_out_of_bounds_returns_400`
  - `"weight", 1000.5`
  - `"weight", -1`
  - `"duration", 86401`
- Invalid dates reps and duplicate metrics return 400 — `SessionSyncTests.Invalid_dates_reps_and_duplicate_metrics_return_400`
- Deleted exercise is refused in a new session but kept in an existing one — `SessionSyncTests.Deleted_exercise_is_refused_in_a_new_session_but_kept_in_an_existing_one`
- Tags must be visible and deleted workout is kept only if already set — `SessionSyncTests.Tags_must_be_visible_and_deleted_workout_is_kept_only_if_already_set`
- Synced session feeds me stats and workout last session — `SessionSyncTests.Synced_session_feeds_me_stats_and_workout_last_session`
