# VPS Flowlift — état du serveur (phases V0 et V1)

Serveur qui hébergera la production et les environnements de développement.

- **V0** : sécurisation du serveur.
- **V1** : environnement de développement. Chaque développeur code sur le VPS (VS Code Remote-SSH, Claude Code), lance
  son API de dev dans Docker et l'appli dans Expo Go, le tout par Tailscale.
- **La production (V2) n'est pas encore installée.**

Aucun secret ni adresse IP dans ce fichier. Les valeurs propres au serveur sont notées :
- `<IP_DU_VPS>` : l'adresse publique ;
- `<IP_TAILSCALE>` : l'adresse Tailscale (`tailscale ip -4`) ;
- `<tailnet>` : le nom du réseau Tailscale, comme dans `flowlift.<tailnet>.ts.net`.

## Résumé

| Élément | Valeur |
| --- | --- |
| Offre | Hostinger KVM 2 : 2 vCPU, 8 Go de RAM, disque de 100 Go |
| Système | Ubuntu 26.04 LTS, à jour à l'installation |
| Nom d'hôte | `flowlift` |
| Fuseau | `Europe/Paris` |
| Swap | fichier `/swapfile` de 4 Go, `vm.swappiness=10` |
| SSH | port 22, clés uniquement, pas de root, `AllowUsers axel deploy` |
| Pare-feu | ufw : entrées refusées sauf SSH, 80/tcp, 443/tcp, 443/udp |
| Anti-bruteforce | fail2ban, jail `sshd` : bannissement d'une heure après 5 échecs en 10 minutes |
| Mises à jour | unattended-upgrades : sécurité uniquement, jamais de redémarrage automatique |
| Conteneurs | Docker Engine et plugin compose (dépôt officiel Docker), logs limités, `live-restore` |
| Réseau privé | Tailscale, machine `flowlift` ; tout le trafic entrant autorisé sur `tailscale0` ; Docker démarre après l'IP Tailscale |
| Outils de dev | git, gh, Node LTS (fnm), Claude Code ; ni PHP ni Composer sur l'hôte (conteneurs de l'API) |
| Dev | `~/flowlift` par développeur, API de dev et Metro liés à l'IP Tailscale, mémoire limitée |

## Système

- **Nom d'hôte** : `flowlift`. Pour qu'il survive au redémarrage, cloud-init ne gère plus le nom ni `/etc/hosts`
  (`/etc/cloud/cloud.cfg.d/99-flowlift-hostname.cfg` : `preserve_hostname: true`, `manage_etc_hosts: false`).
- **Swap** :
  - fichier `/swapfile` de 4 Go (mode 600), déclaré dans `/etc/fstab` ;
  - `vm.swappiness=10` dans `/etc/sysctl.d/99-flowlift-swap.conf` : la mémoire vive reste prioritaire.

## Utilisateurs

| Compte | Rôle | sudo | docker | Connexion SSH |
| --- | --- | --- | --- | --- |
| `root` | Administration du système | — | — | **refusée** (`PermitRootLogin no`) |
| `axel` | Développeur, administrateur | oui, sans mot de passe | oui | clé |
| `deploy` | Production (à partir de V2), dossier `/srv/flowlift-prod` | non | non | aucune clé pour l'instant |

- **`sudo` sans mot de passe** pour les développeurs (`/etc/sudoers.d/90-flowlift-<utilisateur>`) :
  - les comptes n'ont pas de mot de passe, puisque la connexion par mot de passe est désactivée ;
  - le groupe `docker` donne déjà l'équivalent de root (un conteneur peut monter `/`), donc un mot de passe sudo
    n'ajouterait presque rien ;
  - la protection repose sur la clé SSH : elle doit être protégée par une phrase de passe sur le poste du
    développeur.
- **`deploy`** :
  - n'a ni sudo, ni groupe `docker`, ni clé ; il ne peut donc pas encore se connecter ;
  - son dossier `/srv/flowlift-prod` est en `750`, propriétaire `deploy:deploy` ;
  - ses droits seront définis en V2.

## SSH

- **Configuration Flowlift** dans `/etc/ssh/sshd_config.d/10-flowlift.conf` :

  ```
  PermitRootLogin no
  PasswordAuthentication no
  KbdInteractiveAuthentication no
  AllowUsers axel deploy
  ```

- **Ordre des fichiers** : `sshd` garde la **première** valeur lue. Le nom `10-…` passe donc avant
  `50-cloud-init.conf` (fourni par l'hébergeur, qui active `PasswordAuthentication yes`). Ne pas renommer ce fichier
  au-delà de `49-`.
- **Port** : 22, inchangé.
- **Toute modification** se fait dans cet ordre :
  1. modifier le fichier ;
  2. `sudo sshd -t` (aucune sortie : configuration valide) ;
  3. `sudo systemctl reload ssh` ;
  4. vérifier dans une **nouvelle** connexion avant de fermer la session en cours ;
  5. contrôler la configuration effective : `sudo sshd -T | grep -E 'permitrootlogin|passwordauth|allowusers'`.

## Se connecter

```bash
ssh axel@<IP_DU_VPS>
```

Raccourci conseillé dans `~/.ssh/config` sur le poste du développeur. Il passe par Tailscale, ce qui permet aussi
VS Code Remote-SSH :

```
Host flowlift
    HostName flowlift.<tailnet>.ts.net
    User axel
    IdentityFile ~/.ssh/<clé>
    IdentitiesOnly yes
    ServerAliveInterval 30
```

Ensuite : `ssh flowlift`. L'accès par l'IP publique reste ouvert (port 22) au cas où Tailscale serait indisponible. Seule l'authentification par clé est proposée : `Permission denied (publickey)` signifie que
la clé n'est pas la bonne, ou que le compte n'est pas dans `AllowUsers`.

**Perte d'accès SSH** : la console VNC du panneau Hostinger donne un accès local, qui ne dépend pas de `sshd`.

## Pare-feu (ufw)

| Règle | Usage |
| --- | --- |
| Entrées : refus par défaut | — |
| Sorties : autorisées par défaut | mises à jour, images Docker |
| Routage : refus par défaut | — |
| `OpenSSH` (22/tcp) | administration |
| `80/tcp` | HTTP (redirection vers HTTPS, certificats) |
| `443/tcp` | HTTPS |
| `443/udp` | HTTP/3 (QUIC) |
| tout sur l'interface `tailscale0` | réseau privé Tailscale : API de dev, Metro, SSH |

Toutes les règles valent en IPv4 et en IPv6. Pour les voir : `sudo ufw status verbose`.

### Règle des ports Docker : jamais sur 0.0.0.0

**Les ports publiés par Docker contournent ufw.** Docker écrit ses propres règles de pare-feu, qui passent avant
celles d'ufw. Un `ports: ["5432:5432"]` rendrait donc PostgreSQL joignable depuis Internet, même si ufw refuse le
port.

Règle : **tout port publié est lié à `127.0.0.1`**, ou à l'IP Tailscale du serveur pour un accès privé. Il n'est
**jamais** lié à `0.0.0.0` ni laissé sans adresse. La même règle vaut pour les processus de dev hors Docker, comme
Metro (voir « Dev sur le VPS »).

```yaml
services:
  api:
    ports:
      - "127.0.0.1:8080:8080"        # joignable seulement depuis le serveur (reverse proxy)
  postgres:
    ports:
      - "<IP_TAILSCALE>:5432:5432"   # joignable seulement par le réseau Tailscale
```

- **Exposition publique** : seuls 80 et 443 sont exposés, par le reverse proxy.
- **Vérification après chaque déploiement** : `sudo ss -tlnp` et `docker ps --format '{{.Names}} {{.Ports}}'`. Aucun
  port de conteneur ne doit apparaître sur `0.0.0.0` ni sur `[::]`.

## fail2ban

- **Jail `sshd`** dans `/etc/fail2ban/jail.d/10-flowlift.local` : `maxretry = 5`, `findtime = 10m`,
  `bantime = 1h`, `backend = systemd`.
- **Journal** : depuis OpenSSH 10, les échecs sont journalisés par le processus `sshd-session` de l'unité
  `ssh.service`. Le filtre les voit bien, ce qui a été vérifié par un échec volontaire.
- **Commandes** :
  - état : `sudo fail2ban-client status sshd` ;
  - débannir une adresse : `sudo fail2ban-client set sshd unbanip <adresse>`.

## Mises à jour automatiques

- **unattended-upgrades** : `/etc/apt/apt.conf.d/52flowlift-unattended-upgrades` remplace la liste par défaut.
  - **Origines** : seulement `resolute-security` et les dépôts de sécurité ESM. Ni `resolute-updates`, ni le dépôt
    Docker.
  - **Redémarrage** : `Automatic-Reboot "false"`, aucun redémarrage automatique.
- **Contrôle** : `sudo unattended-upgrade --dry-run --debug | grep "Allowed origins"`.
- **Redémarrage nécessaire** : `/var/run/reboot-required` existe (le message d'accueil le signale aussi). Redémarrer
  à un moment choisi.
- **Mises à jour hors sécurité** (dont Docker) : manuelles, avec `sudo apt update && sudo apt full-upgrade`.

## Docker

- **Paquets** : `docker-ce`, `docker-ce-cli`, `containerd.io`, `docker-buildx-plugin`, `docker-compose-plugin`, tous
  du dépôt officiel `https://download.docker.com/linux/ubuntu` (et non le paquet `docker.io` d'Ubuntu).
- **Dépôt et clé** :
  - source : `/etc/apt/sources.list.d/docker.sources` ;
  - clé : `/etc/apt/keyrings/docker.asc`, empreinte `9DC8 5822 9FC7 DD38 854A  E2D8 8D81 803C 0EBF CD88`.
- **Configuration** (`/etc/docker/daemon.json`) :

  ```json
  {
    "log-driver": "json-file",
    "log-opts": { "max-size": "10m", "max-file": "3" },
    "live-restore": true
  }
  ```

  - **Logs** : 30 Mo au plus par conteneur.
  - **`live-restore`** : les conteneurs continuent de tourner pendant un redémarrage ou une mise à jour du démon.
- **Utilisation** : les développeurs sont dans le groupe `docker`, donc `docker` et `docker compose` fonctionnent
  sans sudo.

## Tailscale

- **Installation** : dépôt officiel `https://pkgs.tailscale.com/stable/ubuntu`
  (`/etc/apt/sources.list.d/tailscale.list`).
- **Connexion** : machine `flowlift` sur le réseau du compte (`tailscale up --hostname=flowlift`, validée par un
  lien). Nom complet : `flowlift.<tailnet>.ts.net`.
- **Expiration de la clé** : désactiver l'expiration sur la machine `flowlift` dans la console Tailscale (« Disable
  key expiry »). Sinon, le serveur sort du réseau au bout de 180 jours.
- **Pare-feu** : `ufw allow in on tailscale0`. Tout le trafic du réseau Tailscale est accepté ; l'accès aux machines
  du réseau se règle dans la console Tailscale.
- **Démarrage de Docker après l'IP Tailscale** : sinon, au redémarrage, les ports liés à `<IP_TAILSCALE>` échouent.
  - `tailscale-online.service` (`/usr/local/bin/flowlift-wait-tailscale-ip`) attend que l'IP soit posée sur
    `tailscale0`, 90 s au plus. Après ce délai, il rend la main sans erreur, pour que Docker (et la future prod, liée
    à `127.0.0.1`) démarre quand même.
  - `/etc/systemd/system/docker.service.d/10-after-tailscale.conf` : `Wants=` et `After=tailscale-online.service`.
  - Vérifié par un vrai redémarrage :
    1. l'IP est prête 1 s après le démarrage de `tailscaled` ;
    2. Docker démarre juste après ;
    3. les conteneurs de dev (`restart: unless-stopped`) répondent sur `<IP_TAILSCALE>`.
  - Contrôle : `systemd-analyze critical-chain docker.service`.

## Outils de développement

Installés pour chaque développeur, sans sudo, sauf les paquets système.

| Outil | Installation |
| --- | --- |
| git | paquet Ubuntu ; `git config --global user.name` et `user.email` de chaque développeur |
| gh | dépôt officiel GitHub CLI (`/etc/apt/sources.list.d/github-cli.list`) ; `gh auth login` puis `gh auth setup-git` (les dépôts sont privés) |
| Node LTS | fnm (`~/.local/share/fnm`, chargé par `~/.bashrc`) : `fnm install --lts`, `fnm default lts-latest` |
| Claude Code | installateur officiel (`curl -fsSL https://claude.ai/install.sh \| bash`, dans `~/.local/bin`), puis `claude` pour se connecter |

**PHP et Composer ne sont pas installés sur l'hôte** : toutes les commandes PHP passent par les conteneurs de l'API
(`scripts/dev-vps.sh php …`).

## Dev sur le VPS

### Organisation de `~/flowlift`

Chaque développeur a son propre dossier, avec la même disposition que sur un poste local :

```
~/flowlift/
  CLAUDE.md          règles communes aux deux projets (copie du dossier flowlift/ local)
  flowlift-api/      git clone de BarbeauAxel/flowlift-api, avec son .env (jamais commité)
  flowlift-front/    git clone de BarbeauAxel/flowlift-front, avec son .env.local (jamais commité)
```

Les fichiers d'environnement viennent du poste local (`scp`). Les adresses qui pointaient vers le PC sont remplacées
par `<IP_TAILSCALE>` :
- API : `APP_URL`, et en plus `FLOWLIFT_DEV_IP` ;
- front : `EXPO_PUBLIC_API_URL`.

### API de dev

- **Fichiers** : `compose.vps.yml`, une surcouche du `docker-compose.yml` de développement, et le script
  `scripts/dev-vps.sh` (dépôt de l'API).
- **Ports** :
  - liés à `FLOWLIFT_DEV_IP`, l'IP Tailscale, lue dans le `.env` ou dans `tailscale ip -4` ;
  - jamais à `0.0.0.0` : `!override` remplace les ports du compose de développement ;
  - aucune adresse n'est écrite dans les fichiers commités.
- **Projet compose** : `flowlift-dev-<utilisateur>` (`COMPOSE_PROJECT_NAME` dans le `.env`). Conteneurs, réseau et
  volume de base sont séparés pour chaque développeur.

```bash
cd ~/flowlift/flowlift-api
scripts/dev-vps.sh up          # PostgreSQL, Adminer, API (composer install au premier lancement)
scripts/dev-vps.sh migrate     # migrations, et seed des données de référence (automatique en local)
scripts/dev-vps.sh seed        # relance le seed (idempotent)
scripts/dev-vps.sh status      # conteneurs, mémoire, /health
scripts/dev-vps.sh php php artisan test
scripts/dev-vps.sh down        # arrêt (la base reste dans son volume)
```

- **Adresses** (par Tailscale, depuis le PC ou l'iPhone) :
  - API : `http://<IP_TAILSCALE>:8000` (`/health` répond `Healthy`) ;
  - Adminer : `:8082` ;
  - PostgreSQL : `:5433`.
- **Redémarrage du serveur** : l'API, PostgreSQL et Adminer redémarrent seuls (`restart: unless-stopped`).

### Expo Go (Metro)

```bash
cd ~/flowlift/flowlift-front
npm run start:vps
```

- **Écoute** : Metro écoute sur `127.0.0.1` seulement (`expo start --localhost`). Expo ne sait pas se lier à une
  adresse précise : sans `--localhost`, il écouterait sur `0.0.0.0`.
- **Relais Tailscale** : `tailscale serve` relaie `<IP_TAILSCALE>:8081` vers `127.0.0.1:8081`. Ce relais vit dans
  `tailscaled` et n'existe que sur le réseau Tailscale. Il se configure une fois par développeur et persiste au
  redémarrage :

  ```bash
  sudo tailscale serve --bg --tcp 8081 tcp://127.0.0.1:8081
  tailscale serve status
  ```

- **QR code** : le script donne `REACT_NATIVE_PACKAGER_HOSTNAME=<IP_TAILSCALE>`, donc le QR code annonce
  `exp://<IP_TAILSCALE>:8081`. L'iPhone, connecté à Tailscale, l'ouvre dans Expo Go. L'API est appelée par
  `EXPO_PUBLIC_API_URL=http://<IP_TAILSCALE>:8000` (`.env.local` du front).
- **Variables du script** : `FLOWLIFT_METRO_PORT` (8081), `FLOWLIFT_METRO_MAX_OLD_SPACE_MB` (2048),
  `FLOWLIFT_METRO_WORKERS` (2).

### VS Code

- **Connexion** : extension Remote-SSH, hôte `flowlift` (voir « Se connecter »), puis ouvrir `~/flowlift`.
- **Claude Code** se lance dans le terminal intégré, sur le VPS.

### Limites de mémoire

Le serveur a 7,7 Go de RAM et 4 Go de swap, et hébergera aussi la prod : chaque environnement de dev est borné.

| Service | Limite | Où |
| --- | --- | --- |
| API de dev (serveur PHP, 4 workers) | 1 Go | `compose.vps.yml` |
| PostgreSQL de dev | 768 Mo | `compose.vps.yml` |
| Adminer | 128 Mo | `compose.vps.yml` |
| Outils PHP (composer, tests, Larastan) | 1,5 Go | `compose.vps.yml`, pendant la commande seulement |
| Metro (Node) | tas de 2 Go, 2 workers | `npm run start:vps` |

Mesure avec la stack de dev lancée et Metro en train de compiler le bundle iOS complet (2 831 modules) : 2,2 Go de
RAM utilisés au total sur le serveur, swap inutilisé.

## Ajouter un développeur

Exemple avec `prenom`. Faire chaque étape depuis une session `axel` **qui reste ouverte jusqu'à la fin**.

1. **Récupérer sa clé publique** (`~/.ssh/id_ed25519.pub` sur son poste) par un canal fiable. Vérifier son empreinte
   avec lui : `ssh-keygen -lf cle.pub`.
2. **Créer le compte**, sans mot de passe, avec bash :

   ```bash
   sudo adduser --disabled-password --gecos "" --shell /bin/bash prenom
   ```

3. **Installer la clé** :

   ```bash
   sudo install -d -m 700 -o prenom -g prenom /home/prenom/.ssh
   sudo install -m 600 -o prenom -g prenom cle.pub /home/prenom/.ssh/authorized_keys
   ```

4. **Donner sudo** (même politique que pour `axel`) :

   ```bash
   sudo usermod -aG sudo prenom
   echo "prenom ALL=(ALL) NOPASSWD:ALL" | sudo tee /etc/sudoers.d/90-flowlift-prenom
   sudo chmod 440 /etc/sudoers.d/90-flowlift-prenom
   sudo visudo -c
   ```

5. **L'ajouter au groupe docker** : `sudo usermod -aG docker prenom`.
6. **L'autoriser en SSH** : dans `/etc/ssh/sshd_config.d/10-flowlift.conf`, compléter la ligne
   `AllowUsers axel deploy prenom`. Puis :

   ```bash
   sudo sshd -t && sudo systemctl reload ssh
   ```

7. **Vérifier**, **sans fermer la session `axel`**, en lui demandant de se connecter dans une nouvelle session :
   `ssh prenom@<IP_DU_VPS>`, puis `sudo -n true` et `docker run --rm hello-world`.
8. **Mettre à jour ce document** : tableau des utilisateurs et ligne `AllowUsers`.

Ensuite, son environnement de dev (voir « Dev sur le VPS ») :

9. **Tailscale** : l'inviter dans le réseau Tailscale (console Tailscale, « Invite users »), ou lui partager la
   machine `flowlift`. Il installe Tailscale sur son PC et son téléphone avec ce compte.
10. **Outils**, installés par lui, dans sa session :
    - `git config --global user.name` et `user.email` ;
    - fnm et Node LTS ;
    - Claude Code ;
    - `gh auth login` puis `gh auth setup-git`, avec un compte qui a accès aux deux dépôts.
11. **Son `~/flowlift`** :
    - le `CLAUDE.md` ;
    - les clones des deux dépôts ;
    - ses fichiers d'environnement : copie de `.env.example` dans l'API (`php artisan key:generate` via
      `scripts/dev-vps.sh php`), et `.env.local` dans le front.
12. **Son projet compose et ses ports**, différents de ceux d'`axel`, dans le `.env` de son API. Par exemple, avec un
    décalage de 100 :

    | Variable | `axel` | second développeur |
    | --- | --- | --- |
    | `COMPOSE_PROJECT_NAME` | `flowlift-dev-axel` | `flowlift-dev-prenom` |
    | `FLOWLIFT_API_PORT` | 8000 | 8100 |
    | `FLOWLIFT_DB_PORT` | 5433 | 5533 |
    | `FLOWLIFT_ADMINER_PORT` | 8082 | 8182 |
    | `FLOWLIFT_METRO_PORT` (shell, ou `~/.bashrc`) | 8081 | 8181 |

    Le front pointe alors sur son API (`EXPO_PUBLIC_API_URL=http://<IP_TAILSCALE>:8100`), et un administrateur
    ajoute son relais Metro : `sudo tailscale serve --bg --tcp 8181 tcp://127.0.0.1:8181`.
13. **Vérifier** : `scripts/dev-vps.sh up` et `migrate`, `/health` depuis son PC par Tailscale, `npm run start:vps`
    (le QR code annonce `exp://<IP_TAILSCALE>:8181`), et `sudo ss -tlnp` (rien sur `0.0.0.0` hormis `sshd`).

**Retirer un développeur** :

```bash
sudo deluser prenom docker
sudo deluser prenom sudo
sudo rm /etc/sudoers.d/90-flowlift-prenom
sudo tailscale serve --tcp=8181 off                                    # son relais Metro
docker compose -p flowlift-dev-prenom down -v                          # sa stack de dev et sa base
# retirer « prenom » de AllowUsers, puis :
sudo sshd -t && sudo systemctl reload ssh
sudo deluser --remove-home prenom
```

## Fichiers ajoutés sur le serveur

| Fichier | Rôle |
| --- | --- |
| `/etc/ssh/sshd_config.d/10-flowlift.conf` | Durcissement SSH |
| `/etc/sudoers.d/90-flowlift-axel` | sudo d'`axel` |
| `/etc/fail2ban/jail.d/10-flowlift.local` | Jail `sshd` |
| `/etc/apt/apt.conf.d/52flowlift-unattended-upgrades` | Mises à jour de sécurité uniquement, sans redémarrage |
| `/etc/docker/daemon.json` | Logs et `live-restore` de Docker |
| `/etc/apt/sources.list.d/docker.sources`, `/etc/apt/keyrings/docker.asc` | Dépôt officiel Docker |
| `/etc/sysctl.d/99-flowlift-swap.conf`, `/swapfile` (et `/etc/fstab`) | Swap |
| `/etc/cloud/cloud.cfg.d/99-flowlift-hostname.cfg` | Nom d'hôte conservé au redémarrage |
| `/srv/flowlift-prod` | Dossier de `deploy` |
| `/etc/apt/sources.list.d/tailscale.list`, `/usr/share/keyrings/tailscale-archive-keyring.gpg` | Dépôt officiel Tailscale |
| `/etc/apt/sources.list.d/github-cli.list`, `/etc/apt/keyrings/githubcli-archive-keyring.gpg` | Dépôt officiel GitHub CLI |
| `/etc/systemd/system/tailscale-online.service`, `/usr/local/bin/flowlift-wait-tailscale-ip` | Attente de l'IP Tailscale au démarrage |
| `/etc/systemd/system/docker.service.d/10-after-tailscale.conf` | Docker démarre après l'IP Tailscale |
| Configuration `tailscale serve` (dans `tailscaled`) | Relais de Metro : IP Tailscale vers `127.0.0.1` |
