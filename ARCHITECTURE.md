# Architecture de SwitchBoard

Ce guide dit **où est quoi** et **pourquoi**. Les règles d'écriture, et ce qui ne bouge jamais, sont dans `CONVENTIONS.md`, le
vocabulaire dans `LEXIQUE.md`, l'état des serveurs dans `PASSATION.md`, l'installation dans `README.md`, le déroulement de la
refonte de 2026 dans `archives/REFONTE-2026-11.md`.

## Le dépôt

```
SwitchBoard/src/
  managementportal.php, token.php, mailoauthtoken.php      entrées web
  refreshallringgroups.php, refreshsbchat.php, sendnotificationsmss.php, sendnotificationsbchat.php,
  genstatistics.php, genstatsLAA.php, gendidcostreport.php, mailcanary.php, checkinfra.php        entrées cron
  miseajour.php, updatemanager.php, reencryptsecrets.php   mise à jour et outils en ligne de commande
  commun/       l'amorce (lesconstantes.php), les fonctions partagées (authhelpers, oauthcourriel, surveillance,
                certificatssbchat, statsreportrenderer) et le point de départ des migrations de la BD : aucune classe
  modules/      toutes les classes, une par fichier, chargées seules : agenda/ chat/ donnees/ portail/ rapports/ systeme/ telephonie/
  portail/      les pages web : Webpage, AdminPanel, UserAccess, TokenAccess, puis pages/utilisateur/, pages/admin/ et
                pages/jeton/ (chaque page avec ses feuilles de style et ses scripts)
  languages/    traductions gettext (fr_CA, en_US)
  utils/        sauvegarde (jobBackup.php), retour arrière (jobRestore.php), dépôt GitHub, verrou exclusif
  updatejson/   codeVersion.json et les migrations de la BD (migrations/)
SwitchBoard/tests/      les tests (run_tests.sh) et le banc d'essai (banc/)
Docker/                 l'installation Docker (serveur principal)
```

À la racine d'une installation, hors de `src/` (une mise à jour remplace `src/` et n'y touche pas) : `config/` (réglages, verrous
dans `config/locks/`), `logs/`, `calendarcache/`, `backups/`, `download/`.

## Les couches

Trois couches : une **entrée** (cron ou page), un **module**, puis `DatabaseManager` (règles : `CONVENTIONS.md`, section 3).

- **L'amorce** (`commun/lesconstantes.php`) est chargée la première par chaque entrée : chemins (`SRC_DIRECTORY`,
  `COMMUN_DIRECTORY`, `PORTAIL_DIRECTORY`, `CONFIG_DIRECTORY`...), fuseau horaire, `vendor/` et l'autoload.
- **L'autoload** (5 lignes, sans namespace) cherche `src/modules/*/NomClasse.php`. Déplacer une classe d'un module à l'autre
  ne change rien pour ses appelants.
- **Les modules** : `telephonie/` (client voip.ms, groupe de sonnerie, rappels SMS), `agenda/` (lecture de l'agenda,
  répondants, `TraitementComite` : le passage d'un comité), `chat/` (client SwitchBoard Chat et MAS, rappels, noms Matrix),
  `donnees/` (`DatabaseManager`, et `DumpBD` qui écrit la sauvegarde de la BD : les seules classes qui parlent SQL), `rapports/` (statistiques, coûts des DID, comparaison des coûts
  entre comptes, taux de change), `systeme/` (mise à jour, journaux, alertes, bilan d'un passage, chiffrement, fichiers, courriel,
  signal de vie, `Migrations` : la lecture et la comparaison des fichiers de migration), `portail/` (la table des routes, la langue et les informations de l'utilisateur).
- **Les anciens noms** (v134) : `CryptoManager` → `Chiffrement`, `FileManager` → `Fichiers`, `LogManager` → `JournalDeTache`,
  `EmailManager` → `Courriel`, `DeadManSwitchManager` → `SignalDeVie`, `LanguageManager` → `Langue`, `UserInformations` →
  `InformationsUtilisateur`, `SB_Chat` → `ClientSwitchBoardChat`, `CalendarManager` → `TraitementComite`, `ExchangeRateManager` → `TauxDeChange`,
  `DidCostManager` → `CoutsDid`, `DidCostReportManager` → `RapportCoutsDid`, `StatsReportManager` → `RapportStatistiques`,
  `CostReportJobManager` → `TacheComparaisonCouts`, `MultiAccountCostReportManager` → `ComparaisonCouts`,
  `MultiAccountCostReportExporter` → `ExportComparaisonCouts`. `DatabaseManager` garde son nom : c'est la couche des données.

## Le portail

- **La table des routes** (`modules/portail/Routes.php`) donne, pour chaque valeur de `?page=`, la méthode qui l'affiche et son
  droit : `ADMIN` ou `CONNECTE`. `managementportal.php` contrôle ce droit à un seul endroit, avant l'appel.
- **Une page = un traitement + une vue.** `xxx.php` lit la requête, vérifie, appelle les modules, enregistre et prépare chaque
  valeur à montrer ; `xxx.vue.php` ne fait qu'afficher ces valeurs (HTML, `echo`, `if`, `foreach`). Le traitement finit par
  `include PORTAIL_DIRECTORY.'pages/.../xxx.vue.php'` ; la vue partage ses variables.
- **Enregistrer = rediriger.** Un formulaire qui enregistre répond par un 303 vers la même page (`commencerEnregistrement()`,
  `terminerEnregistrement()` dans `authhelpers.php`) : rafraîchir la page ne renvoie rien, et ce que l'enregistrement a dit s'affiche une seule fois.
- **Rien qui agit ne s'accepte par une adresse** (`CONVENTIONS.md`, section 5). Les pages qui agissent sont dans
  `Routes::ACTIONS` (forcer la sonnerie, rappels, SwitchBoard Chat, jeton API) ; `resultatDeLAction()` rend ce que la dernière
  action a dit, une seule fois. Le **mot de passe d'un utilisateur Matrix n'est jamais gardé en session** : le navigateur le
  garde le temps de la redirection (`sessionStorage`, jamais envoyé au serveur) et le remet dans l'invitation Element X.

## La base de données

Dix tables, dont `migrations_appliquees`. Chaque changement de structure est un fichier de `updatejson/migrations/` (lu par
`modules/systeme/Migrations.php`, appliqué par `MiseAJour.php`) ; le fonctionnement est dans `ReadmeMajAuto.md`, « Les migrations
de la BD », les règles d'écriture dans `CONVENTIONS.md`, section 7. Une installation neuve part du **point de départ des
migrations** `commun/depart-migrations-par-nom.sql` (toutes les tables, jamais modifié), puis reçoit toutes les migrations. Les
structures réelles des deux serveurs sont dans `tests/banc/structure/`.

## Les passages automatiques

Le cron de sonnerie (`refreshallringgroups.php`) passe toutes les 10 minutes sur le serveur principal et toutes les 15 minutes sur le pilote : pour chaque comité, il lit l'agenda,
compare à la liste conservée et ne parle à voip.ms que s'il y a un changement. Il prend le verrou `config/locks/refreshallringgroups.lock`, puis
un verrou par comité (`sonnerie-comite-<id>.lock`, `flock`, libéré par le noyau même si le processus meurt) : la page
« Forcer » et le cron ne mettent jamais le même comité à jour en même temps. Un comité qui échoue n'arrête pas les autres. Les alertes et
le signal de vie sont décrits dans `CONVENTIONS.md`, section 6. Les rappels, les rapports mensuels et les canaris suivent le même principe.

## La mise à jour et le retour arrière

`miseajour.php` (SSH) et le bouton de la console installent la dernière release publiée. C'est la classe `MiseAJour`
(`modules/systeme/MiseAJour.php`) qui fait le travail, avec `updatemanager.php` et `utils/repomanager.php` pour parler à GitHub.
Le retour arrière est `utils/jobRestore.php`. Le fonctionnement complet (releases, mode `SB_UPDATE_BRANCH`, étapes, sauvegardes,
retour arrière) est dans `ReadmeMajAuto.md`.

## Le banc d'essai

`SwitchBoard/tests/banc/lancer.sh` (Docker) construit l'image du serveur principal, y met l'application
telle quelle et de **faux services** (voip.ms, GitHub, agendas, Banque du Canada, signal de vie, SwitchBoard Chat, MAS, Microsoft, Google, courriel) sur
un réseau sans sortie : aucun test ne peut toucher un vrai service ni envoyer un vrai message. Un scénario par domaine (sonnerie,
rappels, rapports, portail, mise à jour, journaux, sauvegardes, alertes, installation neuve...). Il garde aussi des **références** suivies
par Git, qui prouvent qu'un changement de code ne change rien d'autre :
- `reference/voipms-*.txt` : les requêtes que l'application fait à voip.ms, scénario par scénario ;
- `reference/*.eml` : les courriels de rapport ;
- `reference/page-*.html` : le HTML de 25 pages (scénario 48) ;
- `tests/banc/structure/` : la structure de la BD de chaque serveur.

Un écart voulu se régénère avec `lancer.sh --nouvelles-references` et se relit par `git diff`. Le banc ressemble au serveur
principal (Docker), pas à une installation cPanel : le serveur pilote couvre ce trou.

## Les deux serveurs

- **Serveur pilote** : installation cPanel, MariaDB 10.11, sans comité actif.
- **Serveur principal** : installation Docker, MariaDB 12, les comités réels.

## Ce qui reste à faire un jour

- Les classes venues de `commun/` écrivent encore à l'écran (`echo`) : la sortie des crons et celle des pages « Forcer » et des rappels en
  dépendent, et leurs méthodes gardent leurs noms anglais d'avant (`encrypt()`, `createFile()`...). Contre `CONVENTIONS.md`, on les
  sépare et on les renomme quand on les touche. Déjà séparés : la validation de l'agenda (`validerAgenda()` retourne les messages, la page les
  met en HTML) et l'affichage d'un journal (`texteDuJournal()` retourne le texte, la page le met en forme).
- `Langue` charge encore `portail/useraccess.php` à la main (UserAccess n'est pas dans `modules/`).
- Deux écrans n'ont pas de redirection après envoi, par choix : le rapport multi-comptes (le calcul se fait par petits appels JSON, et le CSV ou le
  fichier Excel est un téléchargement) et la mise à jour par la console (la progression s'écrit en continu dans la réponse).
