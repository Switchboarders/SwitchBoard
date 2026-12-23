# Docker install tests / Tests d'installation Docker

**English** · [Français](#francais)

Run these after any significant change (Dockerfiles, docker-compose, up.sh, up.ps1, startup scripts)
to make sure the install still works everywhere.

| Script | Duration | What it checks |
|---|---|---|
| `static.sh` | seconds | Script syntax, valid compose files (every combination), line endings protected for Windows (`.gitattributes`, real clone with `core.autocrlf=true`), encoding of `up.ps1`/`up.cmd`. |
| `run-linux.sh` | ~15 min per distribution | Real install on Debian, Ubuntu, Fedora, Rocky, Alpine and Arch (one Docker-in-Docker "machine" per distribution, with that distribution's Docker). |
| `run-linux.sh --distros pi` | ~1 h | 64-bit Raspberry Pi OS: every image built and started as ARM64 under QEMU emulation (added to the kernel for the duration of the test, then removed). Not in the default list, because it is slow. |
| `run-lan.sh` | ~15 min | Real local network: one install (Debian) on this computer, published ports (18080/18443), opened from other computers on the network over SSH (arch-desktop on Linux, vieuxpcwindows on Windows): https redirect, page, admin login. |
| `run-windows.sh` | ~15 min (~2 min without Docker Desktop) | `tests/install/windows.ps1` on a Windows PC over SSH (Windows PowerShell 5.1). |

```bash
cd Docker
./tests/install/static.sh
./tests/install/run-linux.sh                       # every distribution
./tests/install/run-linux.sh --distros "debian alpine" --keep   # a few, keeping the containers
./tests/install/run-lan.sh                         # real local network (clients: arch-desktop, vieuxpcwindows)
./tests/install/run-windows.sh                     # vieuxpcwindows through arch-desktop
./tests/install/run-windows.sh --sans-installation # quick checks, without a full install
./tests/install/run-windows.sh monpc ""            # another PC, direct SSH connection
```

The tests ask GitHub whether the repository is public and set their expectations accordingly: without a
token, either an install (public repository) or a clear refusal (private repository). While the repository is
private, the Linux tests take the token from `SB_GITHUB_TOKEN` or, failing that, from the GitHub CLI session
(`gh auth token`). It only goes into the disposable test machines.

Each script prints `PASS`/`FAIL` per check and a summary, and exits with an error if anything failed.
The `run-linux.sh` logs are in `tests/install/results/<distribution>/` (ignored by git).

### run-linux.sh: what is checked, for each distribution

The `Docker/` folder is copied as a `git clone` would produce it, then:

**Standalone mode** (`./up.sh --non-interactive`):
- no questions, waits until SwitchBoard is ready; the 5 containers run; the `web` network is created;
- `.env`: random passwords, 32-byte `APP_ENCRYPTION_KEY`, remembered mode, IP address in the certificate;
- from another "device" on the network: `http://` redirects to `https://`, `https://localhost`,
  `https://<IP>` and `https://<machine name>` answer, the certificate covers the IP address;
- first admin account created through the form, login, wrong password refused;
- `diagnostic.sh` report: sections present, no password, key or token;
- cron running, php-fpm not running as root;
- running `up.sh` again changes nothing (same secrets); `docker compose restart` and `down` + `up.sh` keep the data;
- port 80 already taken: `up.sh` stops with an explanation.

**Reverse-proxy mode** (`--mode=reverse-proxy`, in a folder with spaces and accents): 3 containers, ports 80/443
left free, `sb_web_server` reachable on the `web` network.

**User mistakes and failures** (Debian): each case must stop with a clear message, without
leaving a broken state:
- `sh up.sh` (restarted with bash); questions interrupted (no half-written `.env`);
- `--host` with an IP address or invalid value (refused, no `.env` created); Notepad `.env` (BOM, CRLF),
  token in quotes, domain `HTTPS://Sb.Exemple.org/` (fixed);
- `.env` deleted while the database exists (refused: no new passwords);
- user outside the `docker` group; `.env` created with sudo;
- GitHub unreachable (port 443 blocked); bad certificate (proxy, wrong date); Docker service stopped;
- second install in another folder while the first is running (refused, the first is left alone);
  database password changed in `.env` after the install (explained; restoring the old one fixes it);
- Docker stopped in the middle of building the images (explained; running `up.sh` again finishes the install).

**Without Docker**: `up.sh` explains how to install it. **GitHub token** (required, checked with GitHub
before any build): without a token, `up.sh` refuses within seconds without starting anything; rejected token
(Debian): same, and the token is neither shown nor saved in `.env`; existing install with a token that is no
longer valid: warning, but SwitchBoard restarts. **Debian only**: the `docker-compose.windows.yml` override
(database and code in Docker volumes) works.

Infrastructure: `sbtest-lan` network (the "local network"), `sbtest-client` container (curl + openssl),
`sbtest-mirror` Docker Hub mirror (`sbtest-mirror-data` volume, keeps images from one run to the next).
Nothing touches SwitchBoard containers that may already be running on the test machine.
Full cleanup: `docker rm -f sbtest-mirror sbtest-client; docker volume rm sbtest-mirror-data; docker network rm sbtest-lan`.

### windows.ps1

Always: `up.ps1` syntax; preparation without questions (`-PrepareOnly`) with scripts deliberately
converted to CRLF (they must come back to LF); `.env` without BOM, random secrets, IANA time zone, PC name in
the certificate; second run; reverse-proxy mode; clear message without Docker; `docker compose config` with the
`;` separator (portable Docker client downloaded into `%LOCALAPPDATA%\sbtest-tools` if Docker Desktop is
missing, without admin rights).

User mistakes: Notepad `.env` (BOM, CRLF) with a quoted token and a `HTTPS://…/` domain (fixed),
`-HostName` with an IP address or invalid value (refused, no `.env`), `.env` deleted while the database
volume exists (refused).

GitHub token: without a token or with a rejected one, `up.ps1` refuses and says why (without saving the
rejected token); a valid token is saved in `.env`.

If Docker Desktop is running (Linux engine): full install, `https://localhost` / `https://<PC IP>`,
first admin account created through the form, `diagnostic.ps1` report (sections present, accents readable,
no secrets), second install refused, database password changed then restored. This is skipped if a real
SwitchBoard install already exists on the PC (`sb_*` containers or `switchboarddocker_*` volumes), so it is
never touched. The tests work in `%USERPROFILE%\sbtest-install-auto` and refuse to delete that folder if
they did not create it.

Docker Desktop needs virtualization enabled in the BIOS/UEFI, and WSL 2. If it is installed but
virtualization is disabled, the test checks that `up.ps1` says so right away. If it is stopped,
`windows.ps1` starts it in the logged-in user's session (scheduled task). `run-windows.sh` sends the GitHub
token (`SB_GITHUB_TOKEN` or `gh auth token`) in a file that is deleted as soon as it is read.

`vieuxpcwindows` (HP ProBook 6460b, i5-2520M, Windows 10, Docker Desktop 4.95 installed for that user
only): 25 checks passed, full install included (~15 min).

---

<a id="francais"></a>
## Français

À relancer après tout changement important (Dockerfiles, docker-compose, up.sh, up.ps1, scripts de
démarrage) pour garantir que l'installation fonctionne toujours, partout.

| Script | Durée | Ce qu'il vérifie |
|---|---|---|
| `static.sh` | secondes | Syntaxe des scripts, fichiers compose valides (toutes les combinaisons), fins de ligne protégées pour Windows (`.gitattributes`, vrai clone avec `core.autocrlf=true`), encodage de `up.ps1`/`up.cmd`. |
| `run-linux.sh` | ~15 min par distribution | Installation réelle sur Debian, Ubuntu, Fedora, Rocky, Alpine et Arch (une « machine » Docker-dans-Docker par distribution, avec le Docker de cette distribution). |
| `run-linux.sh --distros pi` | ~1 h | Raspberry Pi OS 64 bits : toutes les images construites et lancées en ARM64 sous émulation QEMU (ajoutée au noyau le temps du test, puis retirée). Pas dans la liste par défaut, car lent. |
| `run-lan.sh` | ~15 min | Vrai réseau local : une installation (Debian) sur cet ordinateur, ports publiés (18080/18443), ouverte depuis d'autres ordinateurs du réseau par SSH (arch-desktop sous Linux, vieuxpcwindows sous Windows) : redirection https, page, connexion admin. |
| `run-windows.sh` | ~15 min (~2 min sans Docker Desktop) | `tests/install/windows.ps1` sur un PC Windows par SSH (Windows PowerShell 5.1). |

```bash
cd Docker
./tests/install/static.sh
./tests/install/run-linux.sh                       # toutes les distributions
./tests/install/run-linux.sh --distros "debian alpine" --keep   # quelques-unes, en gardant les conteneurs
./tests/install/run-lan.sh                         # vrai réseau local (clients : arch-desktop, vieuxpcwindows)
./tests/install/run-windows.sh                     # vieuxpcwindows via arch-desktop
./tests/install/run-windows.sh --sans-installation # vérifications rapides, sans installation complète
./tests/install/run-windows.sh monpc ""            # autre PC, connexion SSH directe
```

Les tests demandent à GitHub si le dépôt est public, et attendent en conséquence : sans jeton, une
installation (dépôt public) ou un refus clair (dépôt privé). Tant que le dépôt est privé, les tests
Linux prennent le jeton dans `SB_GITHUB_TOKEN` ou, à défaut, dans la session GitHub CLI
(`gh auth token`). Il ne va que dans les machines de test jetables.

Chaque script affiche `PASS`/`FAIL` par vérification, un bilan, et se termine en erreur s'il y a un
échec. Les journaux de `run-linux.sh` sont dans `tests/install/results/<distribution>/` (ignoré par git).

### run-linux.sh : ce qui est vérifié, pour chaque distribution

Le dossier `Docker/` est copié tel qu'un `git clone` le donnerait, puis :

**Mode autonome** (`./up.sh --non-interactive`) :
- aucune question, attend que SwitchBoard soit prêt ; les 5 conteneurs tournent ; le réseau `web` est créé ;
- `.env` : mots de passe aléatoires, clé `APP_ENCRYPTION_KEY` de 32 octets, mode mémorisé, adresse IP dans le certificat ;
- depuis un autre « appareil » du réseau : `http://` redirige vers `https://`, `https://localhost`,
  `https://<IP>` et `https://<nom de la machine>` répondent, le certificat couvre l'adresse IP ;
- création du premier compte admin par le formulaire, connexion, mauvais mot de passe refusé ;
- rapport `diagnostic.sh` : sections présentes, aucun mot de passe, clé ni jeton ;
- cron actif, php-fpm pas en root ;
- relancer `up.sh` ne change rien (mêmes secrets) ; `docker compose restart` et `down` + `up.sh` gardent les données ;
- port 80 déjà pris : `up.sh` s'arrête avec une explication.

**Mode reverse-proxy** (`--mode=reverse-proxy`, dans un dossier avec espaces et accents) : 3 conteneurs, ports 80/443 laissés libres,
`sb_web_server` joignable sur le réseau `web`.

**Erreurs d'utilisation et pannes** (Debian) : chaque cas doit s'arrêter avec un message clair, sans
laisser un état cassé :
- `sh up.sh` (relancé avec bash) ; questions interrompues (aucun `.env` à moitié écrit) ;
- `--host` adresse IP ou invalide (refusé, aucun `.env` créé) ; `.env` du Bloc-notes (BOM, CRLF),
  jeton entre guillemets, domaine `HTTPS://Sb.Exemple.org/` (corrigés) ;
- `.env` supprimé alors que la base existe (refusé : pas de nouveaux mots de passe) ;
- utilisateur hors du groupe `docker` ; `.env` créé avec sudo ;
- GitHub injoignable (port 443 bloqué) ; faux certificat (proxy, date fausse) ; service Docker arrêté ;
- deuxième installation dans un autre dossier pendant que la première tourne (refusée, la première
  n'est pas touchée) ; mot de passe de la base changé dans `.env` après l'installation (expliqué ;
  remettre l'ancien répare) ;
- Docker arrêté en pleine construction des images (expliqué ; relancer `up.sh` termine l'installation).

**Sans Docker** : `up.sh` explique comment l'installer. **Jeton GitHub** (obligatoire, vérifié auprès
de GitHub avant toute construction) : sans jeton, `up.sh` refuse en quelques secondes sans rien
démarrer ; jeton refusé (Debian) : même chose, et le jeton n'est ni affiché ni enregistré dans `.env` ;
installation déjà faite avec un jeton devenu invalide : avertissement, mais SwitchBoard redémarre. **Debian seulement** : le complément
`docker-compose.windows.yml` (base et code dans des volumes Docker) fonctionne.

Infrastructure : réseau `sbtest-lan` (le « réseau local »), conteneur `sbtest-client` (curl + openssl),
miroir Docker Hub `sbtest-mirror` (volume `sbtest-mirror-data`, garde les images d'une exécution à
l'autre). Rien ne touche aux conteneurs SwitchBoard qui tourneraient déjà sur la machine de test.
Nettoyage complet : `docker rm -f sbtest-mirror sbtest-client; docker volume rm sbtest-mirror-data; docker network rm sbtest-lan`.

### windows.ps1

Toujours : syntaxe de `up.ps1` ; préparation sans question (`-PrepareOnly`) avec des scripts
volontairement convertis en CRLF (ils doivent revenir en LF) ; `.env` sans BOM, secrets aléatoires,
fuseau IANA, nom du PC dans le certificat ; relance ; mode reverse-proxy ; message clair sans Docker ;
`docker compose config` avec le séparateur `;` (client Docker portable téléchargé dans
`%LOCALAPPDATA%\sbtest-tools` si Docker Desktop est absent, sans droits admin).

Erreurs d'utilisation : `.env` du Bloc-notes (BOM, CRLF) avec jeton entre guillemets et domaine
`HTTPS://…/` (corrigés), `-HostName` adresse IP ou invalide (refusé, aucun `.env`), `.env` supprimé
alors que le volume de la base existe (refusé).

Jeton GitHub : sans jeton et avec un jeton refusé, `up.ps1` refuse avec la raison (sans enregistrer
le jeton refusé) ; un jeton valide est enregistré dans `.env`.

Si Docker Desktop fonctionne (moteur Linux) : installation complète, `https://localhost` /
`https://<IP du PC>`, création du premier compte admin par le formulaire, rapport `diagnostic.ps1`
(sections présentes, accents lisibles, aucun secret), deuxième installation refusée, mot de passe de la
base changé puis remis. Elle est sautée si une vraie installation SwitchBoard existe déjà sur le PC
(conteneurs `sb_*` ou volumes `switchboarddocker_*`), pour ne jamais la toucher. Les tests travaillent
dans `%USERPROFILE%\sbtest-install-auto` et refusent de supprimer ce dossier s'ils ne l'ont pas créé.

Docker Desktop demande la virtualisation activée dans le BIOS/UEFI et WSL 2. S'il est installé mais
que la virtualisation est désactivée, le test vérifie que `up.ps1` le dit tout de suite. S'il est
arrêté, `windows.ps1` le démarre dans la session de l'utilisateur connecté (tâche planifiée).
`run-windows.sh` envoie le jeton GitHub (`SB_GITHUB_TOKEN` ou `gh auth token`) dans un fichier
effacé dès sa lecture.

`vieuxpcwindows` (HP ProBook 6460b, i5-2520M, Windows 10, Docker Desktop 4.95 installé pour
l'utilisateur seul) : 25 vérifications réussies, installation complète comprise (~15 min).
