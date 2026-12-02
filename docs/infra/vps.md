# VPS Flowlift — état du serveur (phase V0)

Serveur qui hébergera la production et les environnements de développement. La phase V0 ne fait que le sécuriser :
**rien de Flowlift n'y est installé**.

Aucun secret ni adresse IP dans ce fichier : l'adresse du serveur est notée `<IP_DU_VPS>`.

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

Raccourci conseillé dans `~/.ssh/config` sur le poste du développeur :

```
Host flowlift
    HostName <IP_DU_VPS>
    User axel
    IdentityFile ~/.ssh/<clé>
    IdentitiesOnly yes
```

Ensuite : `ssh flowlift`. Seule l'authentification par clé est proposée : `Permission denied (publickey)` signifie que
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

Toutes les règles valent en IPv4 et en IPv6. Pour les voir : `sudo ufw status verbose`.

### Règle des ports Docker : jamais sur 0.0.0.0

**Les ports publiés par Docker contournent ufw.** Docker écrit ses propres règles de pare-feu, qui passent avant
celles d'ufw. Un `ports: ["5432:5432"]` rendrait donc PostgreSQL joignable depuis Internet, même si ufw refuse le
port.

Règle : **tout port publié est lié à `127.0.0.1`**, ou à l'IP Tailscale du serveur pour un accès privé. Il n'est
**jamais** lié à `0.0.0.0` ni laissé sans adresse.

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

**Retirer un développeur** :

```bash
sudo deluser prenom docker
sudo deluser prenom sudo
sudo rm /etc/sudoers.d/90-flowlift-prenom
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
