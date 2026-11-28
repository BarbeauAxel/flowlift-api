# 01 — Authentification et autorisations

**Groupe** : `/auth`, tag OpenAPI « Auth ». **Toutes les routes sont anonymes** et limitées en débit (voir
00-conventions.md) : 10 requêtes par minute et par IP, 60 pour `/auth/username-available`.

## Règles communes

- **E-mail normalisé** : `trim()` puis minuscules invariantes. Unique sans tenir compte de la casse (il est
  stocké en minuscules).
- **Pseudo (`username`)** :
  - 3 à 32 caractères ASCII : lettres, chiffres, `.` et `_` ;
  - jamais de `.` ni de `_` au début ou à la fin ;
  - expression régulière : `^(?=.{3,32}$)[A-Za-z0-9](?:[A-Za-z0-9._]*[A-Za-z0-9])?$` ;
  - unique sans tenir compte de la casse, mais **stocké avec la casse saisie** ;
  - accentué (`élodie`), espace, tiret : refusés.
- **Mot de passe** :
  - 8 à 128 caractères, au moins une lettre (au sens Unicode) et un chiffre ;
  - haché avec l'algorithme ASP.NET Identity v3 (PBKDF2) : la réécriture doit savoir **vérifier les hashes
    existants** (voir « Migration des hashes » plus bas) ;
  - au login, un hash d'un format plus ancien (v2) est recalculé au format courant.
- **Code ami** (`friendCode`) :
  - 10 caractères tirés de `23456789ABCDEFGHJKMNPQRSTUVWXYZ` (ni 0, O, 1, I ni L) ;
  - aléatoire cryptographique ;
  - en cas de collision avec l'index unique, nouveau tirage, jusqu'à 5 essais.
- **Rôle** : un nouveau compte reçoit le rôle `user` (Id fixe du seed `00000000-0000-7000-8000-000100000001`).

## Réponse « jetons » (`AuthResponse`)

Renvoyée par `register`, `login`, `refresh`, `google` et `PUT /me/password` :

```json
{
  "accessToken": "eyJ…",
  "accessTokenExpiresAt": "2026-01-15T10:45:00+00:00",
  "refreshToken": "kq1…(base64url, 86 caractères)",
  "refreshTokenExpiresAt": "2026-02-14T10:30:00+00:00",
  "user": { "id": "019…", "username": "Max.Lifter", "email": "max@example.com" }
}
```

L'ordre des champs est vérifié par un test.

## Jetons

### Access token

- **Format** : JWT HS256 signé avec `Jwt:Key` (base64, au moins 32 octets).
- **Durée** : `Jwt:AccessTokenMinutes` (15). `iss` = `Jwt:Issuer` (`flowlift-api`), `aud` = `Jwt:Audience`
  (`flowlift-mobile`).
- **Claims** : `sub` (Id de l'utilisateur), `role` (un claim par rôle, ex. `user`), `iat`, `nbf`, `exp`. **Ni
  e-mail ni permissions** dans le jeton.
- **Validation** : signature, `iss`, `aud`, algorithme HS256 seul, `exp` obligatoire. Tolérance d'horloge de
  **30 s**. La durée de vie est contrôlée **avec l'horloge de l'application** (simulée dans les tests).
- **Rôles** : ils sont lus dans le jeton. Un changement de rôle s'applique donc au jeton suivant (au plus
  15 min plus tard).

### Access token — version Laravel (écart assumé)

La réécriture Laravel n'émet **pas de JWT** : le jeton d'accès est un **jeton Sanctum opaque** (table
`personal_access_tokens`, valeur `{id}|{48 caractères}`, seul son hash SHA-256 est stocké).

- **Opaque** : le client ne doit rien lire dans le jeton ; seul `accessTokenExpiresAt` compte. Le jeton ne
  contient ni e-mail, ni identifiant, ni rôle.
- **Durée** : `AUTH_ACCESS_TOKEN_MINUTES` (15), portée par le jeton lui-même (`expires_at`). Le jeton est
  accepté jusqu'à l'instant exact d'expiration, sans la tolérance de 30 s du JWT : c'est le serveur qui l'a émis
  qui le vérifie, avec la même horloge.
- **Rôles** : rangés dans les `abilities` du jeton (`role:user`, `role:admin`) à l'émission. Comme avec les
  claims `role`, un changement de rôle s'applique au jeton suivant.
- **Révocable** : `POST /auth/logout` supprime aussi le jeton d'accès de la requête s'il est valide (en plus de
  la révocation du refresh token, ci-dessous). Un JWT, lui, restait valable jusqu'à son expiration.
- **Inchangé** : la forme de `AuthResponse`, les durées, les codes d'erreur, et toutes les règles du refresh
  token.

### Refresh token

- **Valeur** : 64 octets aléatoires encodés en base64url. **Seul le hash SHA-256 (hexadécimal minuscule) est
  stocké** (`refresh_tokens.token_hash`, unique).
- **Durée** : `Jwt:RefreshTokenDays` (30). Chaque rotation donne un nouveau token valable 30 jours (durée
  glissante).
- **Expiration** : expiré dès que `expiresAt <= maintenant`.

## Routes

### `POST /auth/register`

- **Corps** : `{ "email": string, "username": string, "password": string }`.
- **Validation (400)** :
  - `email` non vide, 256 caractères au plus, adresse e-mail valide ;
  - `username` selon les règles du pseudo ;
  - `password` selon les règles du mot de passe.
- **Ordre des contrôles** : e-mail pris (comparé normalisé) → **409 `email_taken`**, puis pseudo pris (sans tenir
  compte de la casse) → **409 `username_taken`**. Si les deux sont pris : `email_taken`.
- **Création** : compte avec le rôle `user`, un code ami et un premier refresh token, **en un seul
  enregistrement**. Une course avec une inscription simultanée sur l'index unique de l'e-mail ou du pseudo donne
  le même 409.
- **Réponse** : **201**, en-tête **`Location: /me`**, corps `AuthResponse` (e-mail normalisé, pseudo avec sa
  casse).

### `GET /auth/username-available?username=…`

- **Limite** : 60 requêtes par minute et par IP, compteur propre.
- **Validation** : `username` obligatoire et au format du pseudo, sinon **400**.
- **Réponse** : 200 `{ "available": bool }`. Libre sans tenir compte de la casse : `MAX` est pris si `max`
  existe.

### `POST /auth/login`

- **Corps** : `{ "email": string, "password": string }`.
- **Validation (400)** : les deux non vides ; e-mail de 256 caractères au plus ; mot de passe de 128 au plus.
- **Échecs** : e-mail inconnu, mauvais mot de passe, compte Google sans mot de passe → **401
  `invalid_credentials`**, `detail: "E-mail ou mot de passe incorrect."`. Le corps est **identique** dans tous les
  cas, hors `requestId` et `traceId`.
- **Temps de réponse** : il ne doit pas révéler l'existence de l'e-mail. Un e-mail inconnu, ou un compte sans
  mot de passe, déclenche quand même une vérification de hash factice, au même coût.
- **Hash périmé** : s'il est valide mais au format ancien, il est recalculé et enregistré.
- **Réponse** : 200 `AuthResponse`, avec un nouveau refresh token (les autres sessions restent actives).

### `POST /auth/refresh`

- **Corps** : `{ "refreshToken": string }`, non vide, 256 caractères au plus.
- **Contrôles, dans l'ordre** (sur le hash du token présenté) :
  1. **Token inconnu** → 401 `invalid_refresh_token` (`detail: "Session expirée : reconnectez-vous."`).
  2. **Token révoqué et remplacé par rotation** (`replacedByTokenId` renseigné) :
     - remplacé il y a **moins de `Jwt:RefreshReuseGraceSeconds` (30 s)** → **409 `refresh_in_progress`**,
       **rien n'est révoqué** (deux requêtes parallèles de l'appli ; elle réessaie avec le nouveau token) ;
     - sinon, **détection de vol** : **tous** les refresh tokens actifs de l'utilisateur sont révoqués → **401
       `token_reused`**.
  3. **Token révoqué sans remplacement** (déconnexion, ou révocation globale) → 401 `invalid_refresh_token`.
  4. **Token expiré** → 401 `invalid_refresh_token`.
- **Rotation**, en une transaction :
  - insertion du nouveau token ;
  - puis révocation **conditionnelle** de l'ancien (`revoked_at` et `replaced_by_token_id` mis à jour seulement
    si `revoked_at` est encore nul).
- **Course** : si la révocation conditionnelle ne touche aucune ligne (un autre refresh concurrent a gagné),
  annulation et **409 `refresh_in_progress`**.
- **Réponse** : 200 `AuthResponse`, avec les rôles actuels de l'utilisateur dans le nouveau jeton d'accès.

### `POST /auth/logout`

- **Corps** : `{ "refreshToken": string }`, mêmes bornes que refresh.
- **Réponse** : **toujours 204**, même pour un token inconnu.
- **Version Laravel** : si la requête porte un jeton d'accès valide (`Authorization: Bearer …`), il est
  supprimé (voir « Access token — version Laravel »).
- **Selon l'état du token** :
  - **actif** : révoqué ;
  - **déjà remplacé par rotation, depuis moins de 30 s** : c'est son **remplaçant** qui est révoqué (déconnexion
    pendant un refresh concurrent) ;
  - **déjà remplacé depuis plus longtemps** : signal de vol, **tous** les tokens actifs de l'utilisateur sont
    révoqués ;
  - **révoqué sans remplacement** : rien.

### `POST /auth/google`

- **Corps** : `{ "idToken": string, "username": string | null }`.
- **Validation (400)** :
  - `idToken` non vide, 4096 caractères au plus ;
  - `username`, s'il est fourni, au format du pseudo.
- **Vérification de l'idToken** :
  - signature Google, `exp`, et audience parmi `Google:ClientIds` (Android, iOS, web), avec l'horloge de
    l'application ;
  - **liste vide (cas actuel) : tout jeton est refusé**, sinon un jeton émis pour n'importe quelle application
    serait accepté ;
  - un jeton invalide, ou sans e-mail, donne **401 `invalid_google_token`**.
- **Règles, dans l'ordre** :
  1. **GoogleId connu** : connexion (200). `username` est ignoré.
  2. **Compte existant avec cet e-mail** (normalisé) :
     - e-mail **vérifié** par Google et compte **sans** GoogleId : le GoogleId est lié au compte, connexion (200),
       et la connexion par mot de passe reste possible ;
     - e-mail **non vérifié**, ou compte **déjà lié à un autre** GoogleId : **409 `email_taken`**, jamais de
       liaison.
  3. **Nouveau compte, sans mot de passe** :
     - `username` absent → **400 `username_required`** (`detail: "Choisissez un pseudo pour terminer
       l'inscription."`) ; l'appli rappelle avec le **même idToken** et un pseudo ;
     - pseudo pris (sans tenir compte de la casse) → **409 `username_taken`** ;
     - sinon, compte créé comme à l'inscription (rôle `user`, code ami) → **200** (et non 201).
- **Réponse** : `AuthResponse`.

## Autorisations

- **Par défaut** : toute route non anonyme exige un utilisateur authentifié (sinon 401, ProblemDetails
  sans `code`).
- **Utilisateur courant** : Id lu dans `sub`. Un jeton encore valide d'un compte supprimé est refusé par les
  routes `/me` (401 `account_not_found`, voir 02-me.md).
- **Permissions** :
  - attachées aux rôles (`role_permissions`) ; une route ou une action peut exiger un slug :
    `exercises.manage_global`, `workouts.manage_global`, `tags.manage_global` ;
  - résolues par les rôles du jeton, avec une table rôle → permissions **en cache 5 minutes** (horloge de
    l'application) ;
  - permission absente → 403 (ProblemDetails sans `code` au niveau d'une route, `code` métier au niveau d'une
    action, ex. `global_forbidden`).
- **Seed** : le rôle `admin` a les trois permissions, `user` aucune.

## Purge des refresh tokens

- **Planification** : un service d'arrière-plan s'exécute **chaque nuit à 3 h UTC** (horloge de l'application),
  si `RefreshTokenPurge:Enabled` (vrai par défaut, faux dans les tests).
- **Effet** : il supprime les tokens dont `expires_at` **ou** `revoked_at` est antérieur à `maintenant − 7 jours`.
- **Conséquence** : un token remplacé par rotation n'est plus reconnu après 7 jours ; le présenter donne alors
  `invalid_refresh_token` et non `token_reused`.
- **Échec** : il est journalisé, et le service réessaie la nuit suivante.

## Migration des hashes

- **Format** : les mots de passe existants sont au format ASP.NET Identity v3 (base64, premier octet `0x01`,
  PBKDF2-HMAC-SHA512, 100 000 itérations en .NET 10).
- **Réécriture** : elle doit vérifier ce format, ou recalculer le hash à la première connexion réussie.

## Codes d'erreur

| Code | Statut | Quand |
| --- | --- | --- |
| `email_taken` | 409 | Inscription avec un e-mail pris ; Google avec un e-mail non vérifié, ou déjà lié à un autre GoogleId |
| `username_taken` | 409 | Inscription, Google ou PATCH /me avec un pseudo pris |
| `username_required` | 400 | Google, nouveau compte sans pseudo |
| `invalid_credentials` | 401 | Login, changement de mot de passe, suppression du compte |
| `invalid_refresh_token` | 401 | Refresh : inconnu, révoqué sans remplacement, expiré |
| `refresh_in_progress` | 409 | Refresh d'un token remplacé depuis moins de 30 s, ou refresh concurrent perdu |
| `token_reused` | 401 | Refresh d'un token remplacé depuis plus de 30 s (tout est révoqué) |
| `invalid_google_token` | 401 | idToken invalide, sans e-mail, ou aucun client ID configuré |
| `rate_limited` | 429 | Limite de débit dépassée |

## Règles sans test

- **Logout pendant la grâce** : révocation du remplaçant. **Logout au-delà** : révocation de tous les tokens.
- **Refresh concurrent** perdu à la révocation conditionnelle (409 sans révocation) : course non reproduite.
- **Code ami** : nouveau tirage en cas de collision (5 essais).
- **Inscription simultanée** : violation d'unicité traduite en `email_taken` ou `username_taken`.
- **Google** :
  - compte trouvé par e-mail mais déjà lié à un autre GoogleId → `email_taken` ;
  - idToken Google valide sans e-mail → 401.
- **Mot de passe** : borne haute de 128 caractères.
- **Login** : 400 de validation pour un e-mail ou un mot de passe vide.
- **Contenu du JWT** : absence d'e-mail, claims `role` multiples ; tolérance d'horloge de 30 s à la limite exacte.
- **Refresh token** : nouveau token valable 30 jours à chaque rotation (durée glissante).
- **Cache des permissions** : expiration au bout de 5 minutes.
- **Purge** : drapeau `RefreshTokenPurge:Enabled`.

## Cas de test existants

- User role gets 403 on permission protected route — `AuthorizationTests.User_role_gets_403_on_permission_protected_route`
- Admin role can access permission protected route — `AuthorizationTests.Admin_role_can_access_permission_protected_route`
- Permission protected route without token returns 401 — `AuthorizationTests.Permission_protected_route_without_token_returns_401`
- Public routes stay anonymous (2 cas) — `AuthorizationTests.Public_routes_stay_anonymous`
  - `"/health"`
  - `"/ping"`
- New google user without username gets 400 then same token with username creates account — `GoogleLoginTests.New_google_user_without_username_gets_400_then_same_token_with_username_creates_account`
- Known google id logs in and ignores username — `GoogleLoginTests.Known_google_id_logs_in_and_ignores_username`
- Verified google email is linked to existing account — `GoogleLoginTests.Verified_google_email_is_linked_to_existing_account`
- Unverified google email matching an account is refused and not linked — `GoogleLoginTests.Unverified_google_email_matching_an_account_is_refused_and_not_linked`
- New google user with taken username returns 409 — `GoogleLoginTests.New_google_user_with_taken_username_returns_409`
- Invalid id token returns 401 — `GoogleLoginTests.Invalid_id_token_returns_401`
- Real validator rejects everything while no client id is configured — `GoogleLoginTests.Real_validator_rejects_everything_while_no_client_id_is_configured`
- Register then login then call protected route — `LoginAndAccessTests.Register_then_login_then_call_protected_route`
- Protected route without token returns 401 problem details — `LoginAndAccessTests.Protected_route_without_token_returns_401_problem_details`
- Protected route with garbage token returns 401 — `LoginAndAccessTests.Protected_route_with_garbage_token_returns_401`
- Access token expires after 15 minutes — `LoginAndAccessTests.Access_token_expires_after_15_minutes`
- Unknown email and wrong password return the same 401 — `LoginAndAccessTests.Unknown_email_and_wrong_password_return_the_same_401`
- Google only account cannot login with password — `LoginAndAccessTests.Google_only_account_cannot_login_with_password`
- Login rehashes password when algorithm is outdated — `LoginAndAccessTests.Login_rehashes_password_when_algorithm_is_outdated`
- Unknown route without token returns 401 — `LoginAndAccessTests.Unknown_route_without_token_returns_401`
- Eleventh login request in a minute returns 429 problem details — `RateLimitingTests.Eleventh_login_request_in_a_minute_returns_429_problem_details`
- Username availability has its own wider limit — `RateLimitingTests.Username_availability_has_its_own_wider_limit`
- Refresh rotates the token — `RefreshTokenTests.Refresh_rotates_the_token`
- Token replaced 10 seconds ago returns 409 refresh in progress and revokes nothing — `RefreshTokenTests.Token_replaced_10_seconds_ago_returns_409_refresh_in_progress_and_revokes_nothing`
- Reusing a token replaced 31 seconds ago revokes every session of the user — `RefreshTokenTests.Reusing_a_token_replaced_31_seconds_ago_revokes_every_session_of_the_user`
- Expired refresh token returns 401 — `RefreshTokenTests.Expired_refresh_token_returns_401`
- Unknown refresh token returns 401 — `RefreshTokenTests.Unknown_refresh_token_returns_401`
- Logout then refresh returns 401 — `RefreshTokenTests.Logout_then_refresh_returns_401`
- Logout with unknown token is silent — `RefreshTokenTests.Logout_with_unknown_token_is_silent`
- Register creates user with role friend code and normalized email — `RegisterTests.Register_creates_user_with_role_friend_code_and_normalized_email`
- Friend code alphabet has no ambiguous characters — `RegisterTests.Friend_code_alphabet_has_no_ambiguous_characters`
- Response body has the expected shape — `RegisterTests.Response_body_has_the_expected_shape`
- Email already taken with different case returns 409 email taken — `RegisterTests.Email_already_taken_with_different_case_returns_409_email_taken`
- Username already taken with different case returns 409 username taken — `RegisterTests.Username_already_taken_with_different_case_returns_409_username_taken`
- Email and username both taken returns email taken — `RegisterTests.Email_and_username_both_taken_returns_email_taken`
- Invalid username format returns 400 (7 cas) — `RegisterTests.Invalid_username_format_returns_400`
  - `"ab"`
  - `"_max"`
  - `"max."`
  - `"max lifter"`
  - `"max-lifter"`
  - `"élodie"`
  - `"a23456789012345678901234567890123" — 33 caractères`
- Valid usernames match the rules (3 cas) — `RegisterTests.Valid_usernames_match_the_rules`
  - `"abc"`
  - `"Max.Lifter_92"`
  - `"a2345678901234567890123456789012" — 32 caractères`
- Weak password returns 400 (3 cas) — `RegisterTests.Weak_password_returns_400`
  - `"court1" — moins de 8 caractères`
  - `"motdepasse" — pas de chiffre`
  - `"12345678" — pas de lettre`
- Username availability reports free taken and invalid — `RegisterTests.Username_availability_reports_free_taken_and_invalid`
- Purge deletes tokens expired or revoked more than 7 days ago — `RefreshTokenPurgeTests.Purge_deletes_tokens_expired_or_revoked_more_than_7_days_ago`
- Next run is at 3 am utc (3 cas) — `RefreshTokenPurgeTests.Next_run_is_at_3_am_utc`
  - `"2026-01-16T02:59:00Z", 60 — une minute avant 3 h UTC`
  - `"2026-01-16T03:00:00Z", 86_400 — pile 3 h : la nuit suivante`
  - `"2026-01-16T10:00:00+01:00", 64_800 — 9 h UTC : 18 h plus tard`
- Background service purges at 3 am using the time provider — `RefreshTokenPurgeTests.Background_service_purges_at_3_am_using_the_time_provider`
