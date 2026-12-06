# Passation

Pour la personne, et le Claude, qui reprend le travail à la place de l'autre mainteneur. Ce fichier dit **comment** reprendre
et **où on en est** ; **où est quoi** est dans `ARCHITECTURE.md`, les règles d'écriture dans `CONVENTIONS.md`, le vocabulaire dans
`LEXIQUE.md`, le déroulement de la refonte de 2026 dans `archives/REFONTE-2026-11.md`. Aucun secret, aucun nom ni numéro réel
dans ce fichier : ces informations passent par un autre canal.

## Qui a la main

Plusieurs personnes peuvent travailler en même temps, **chacune dans sa branche** (`GUIDE-DEVELOPPEUR.md`) : une branche ne
touche jamais au numéro de version, et chaque migration est un fichier de nom distinct. Ce qui reste à **une seule personne à la
fois** : publier une release (sinon : deux numéros de version, des installations en double). Elle l'annonce d'abord sur Signal, puis
la publie sur un `main` à jour. Celui qui publie une release ajoute une ligne ici, dans un commit à part ; de même, celui qui
reprend le travail d'un autre mainteneur, et celui qui le rend.

| Date | Dernier état connu |
|---|---|
| 2026-11-10 | Refonte reprise par un nouveau mainteneur ; v116 installée sur les 2 serveurs |
| 2026-11-12 | Refonte terminée en v130 (voir l'archive). Serveur principal en v131 (installée le jour même par un mainteneur) ; v132 à v135 publiées ; serveur pilote vu en v124 : **les v125 à v131 y restent à installer** |
| 2026-11-12 | Dossier de la refonte fermé après la revue du plan : v136 publiée (le dernier GET qui agissait). Serveur principal en v135, serveur pilote en v124. Personne n'a la main |
| 2026-11-12 | Préparation de la publication du code : v137 (la mise à jour suit `main`, sans jeton GitHub). Voir « Passage au dépôt public » |
| 2026-11-12 | **Code publié** : dépôt public `Switchboarders/SwitchBoard`, branche `main`, v137. L'ancien dépôt privé est devenu `SwitchBoard-archive` (privé, figé, avec ses issues). Les 2 serveurs en v137. Personne n'a la main |
| 2026-11-13 | v138 publiée : la sauvegarde de la BD n'utilise plus `ifsnop/mysqldump-php` (GPL-3.0). Les 2 serveurs en v137 : **la v138 reste à installer**. Personne n'a la main |
| 2026-11-13 | v139 publiée : relier un site Web à un comité (code de jumelage), comité sans voip.ms |
| 2026-11-28 | « Chantier Versions », étapes 1 et 2 : v140, la version « pont » vers les migrations par nom. Installée sur les 2 serveurs (le pilote passé en v139 juste avant) |
| 2026-12-01 | Chantier Versions, nettoyage d'après le pont : v141. Installée sur les 2 serveurs, sans erreur. Reste l'étape 3 (versions par release) |
| 2026-12-01 | v142 : `gendidcostreport.php --user=` traite un seul comité. Installée sur les 2 serveurs |
| 2026-12-04 | v143 : rapport des coûts par DID, un crédit n'est jamais un coût. Installée sur les 2 serveurs ; rapport de novembre renvoyé aux 9 comptes touchés |
| 2026-12-04 | v144 : version par release (Chantier Versions, étape 3). Installée sur les 2 serveurs ; **première release publiée, `v144`** : les serveurs suivent maintenant la dernière release, plus `main` |
| 2026-12-04 | v145 : la mise à jour ne fait jamais reculer un serveur. Première version livrée par une release (`v145`), installée sur les 2 serveurs |

## Où on en est (2026-12-04)

Le code est en **v145**, sur `main` du dépôt public et dans la release `v145`, et les deux serveurs aussi. **Depuis le 2026-12-04, les serveurs suivent la dernière release publiée** : une fusion dans `main` ne les atteint plus (`ReadmeMajAuto.md`, « Les releases »). L'ancien dépôt privé, `SwitchBoard-archive`, est figé : on n'y pousse plus rien.
La BD n'a plus de numéro de version : ses changements sont des migrations par nom (`ReadmeMajAuto.md`, « Les migrations de la BD »). **Un serveur doit être en
v140 au moins** pour recevoir une version plus récente.
**Chantier en cours : « Chantier Versions »** (plusieurs développeurs sans conflit de numéros ni de migrations). Les étapes 1 à 3 sont faites (v140, v141, v144) ; restent les essais réels des releases sur l'env de test et la fin du chantier. Tout est décrit dans `CHANTIER-VERSIONS.md` (but, décisions, tâches, journal) ; le fonctionnement visé pour les développeurs est dans `GUIDE-DEVELOPPEUR.md`.
Dernier état connu des serveurs :
- **Serveur pilote** (cPanel, MariaDB 10.11, aucun comité actif) : **v145 installée le 2026-12-04** par un mainteneur, par la release `v145` (console : « Version 145 : à jour »). Les crons appellent le PHP par son chemin complet : ils marchent sans changement.
- **Serveur principal** (Docker, MariaDB 12, les comités réels) : **v145 installée le 2026-12-04** par la release `v145` (v144 le même soir : premier clic tombé à la minute 0 : refusé par le verrou de la sonnerie, sans rien changer, comme prévu ;
  console « Version 144 : à jour », encore après la publication de la release ; `docker logs` sans erreur ;
  le passage suivant du cron de sonnerie traite les 15 comités sans échec). Premier vrai changement de garde en v141 le 2026-12-01 en soirée : 17 appels à voip.ms, aucun échec (lent : 280 s au lieu de 15 s, voip.ms répondait mal ce soir-là).
  Au 2026-11-13 : son dossier `Docker/` était encore un clone de l'ancien dépôt (voir l'étape 10 ci-dessous), pas de `BD.sql` à sa racine.
- Un troisième serveur, jamais mis à jour depuis son installation, doit disparaître : **ne pas y lancer de mise à jour** (il n'est pas passé par la v140).
- **Incident du 2026-11-12, hors du code, terminé** : le serveur principal n'atteignait plus `outlook.office.com` ni `smtp.office365.com`
  depuis 12 h 50 (heure de l'Est) ; les agendas chez Microsoft tournaient sur leur cache et les courriels sortants échouaient. C'était la panne mondiale de
  Microsoft 365 (impact principal du 2026-11-12, 16 h 20 UTC, au 2026-11-13, 16 h 10 UTC). Les rapports mensuels du 1er décembre sont partis, sauf un
  (voir ci-dessous).
- **Envois ratés depuis** (`logs/courriellog.txt` du serveur principal) : aucune panne, des **adresses vides** (le journal écrit alors
  `envoi impossible à «  »`, guillemets vides). Le rapport des coûts par DID d'un compte principal, le 2026-12-01 : son adresse de rapports était
  vide ; remplie, puis rapport renvoyé. Deux « Rapport d'erreur » le 2026-11-17 et le 2026-11-23 : alertes au compte n° 46, sans adresse,
  qui ne sont parties nulle part (on ne sait plus ce qu'elles signalaient : les journaux sont raccourcis). **À décider entre mainteneurs** : ce compte
  semble un compte de test, abonné seulement à la mise à jour de SBChat ; lui faut-il une adresse ?
- **Rapport des coûts par DID faux depuis sa création (juillet 2026), corrigé en v143** : tout crédit autre qu'une recharge par carte (PayPal, solde
  d'un ancien compte versé au compte principal) était compté comme un frais partagé entre les DID. En novembre : 24.38 $ de trop par DID sur un compte
  principal de 7 DID (181.83 $ au lieu de 11.35 $), 30 $ de trop pour un comité autonome. Le 2026-12-04 : un mot d'excuse envoyé aux comptes touchés,
  puis leur rapport de novembre renvoyé avec `--user=` (9 comptes, reçus). Les mois d'août à octobre n'ont pas été revérifiés. Un comité encore autonome
  doit passer au compte principal : surveiller son rapport du mois du transfert (la sortie de son solde serait comptée comme un frais, à vérifier).

Toutes les versions jusqu'à la v145 sont installées sur les deux serveurs. Ce qu'on vérifie après chacune, s'il reste à le faire :

| Version | Contenu | À vérifier après l'installation |
|---|---|---|
| 125 | Page des macros : « Aucune macro » pour un centre d'appel sans macro | Ouvrir « Macros » sur un comité sans macro |
| 126 | Rapports (tâche 8.1) | **Touche les courriels mensuels** (coût des DID, statistiques) : le 1er du mois, comparer le courriel reçu à celui du mois d'avant (mêmes lignes, mêmes totaux) |
| 127 | Redirection après l'approbation ou le retrait d'un certificat SwitchBoard Chat | Approuver puis retirer un certificat : la page revient seule, F5 ne refait rien |
| 128 | Une installation neuve part de la structure figée | Aucun effet sur un serveur existant ; à essayer sur une base vide |
| 129 | Séparation traitement / vue de 23 pages | Aucun octet de HTML ne change : ouvrir l'accueil, la console, les informations du compte, SwitchBoard Chat, l'entente, les macros, le certificat, le courriel de test, le signal de vie et les services |
| 130 | **`ringgroupupdater/` vidé** : `commun/`, `portail/`, `languages/` | Les pages gardent leur style (les feuilles de style et les scripts ont de nouvelles adresses) ; les crons tournent ; un retour arrière par `jobRestore.php` marche |
| 131 | Installation neuve : la BD reçoit elle-même les migrations au-dessus de la structure figée (jusqu'ici le compteur restait à 127, sans effet tant que les migrations étaient vides) ; `prepare_switchboard.sh` ne crée plus `src/ringgroupupdater/logs` | Aucun effet sur un serveur existant ; sur une installation Docker neuve, « version du schéma de BD » égale la version du code |
| 132 | **Plus aucun GET n'agit** (sauf l'envoi d'un rapport, réglé en v136) : « Forcer », rappels (SMS compris : `remindersms` et `remindersmsjustbefore` s'ouvraient sans jeton), rafraîchir SBChat, jeton API, supprimer un utilisateur, mode debug, effacer les journaux et supprimer une macro sont des boutons POST avec jeton, suivis d'une redirection | Ouvrir le menu (Groupes de sonneries, SwitchBoard Chat) : mêmes entrées, même aspect ; « Forcer » depuis le menu et depuis la console : le résultat s'affiche, F5 ne refait rien ; une ancienne adresse `?page=refreshringgroup&csrftoken=…` ramène au tableau de bord sans rien faire |
| 133 | Redirection après envoi pour le formulaire des **utilisateurs Matrix** (le mot de passe n'est jamais gardé en session : le navigateur le remet dans l'invitation) et pour l'assistant **Courriel OAuth** (le code d'autorisation de Google ne reste plus dans l'adresse) | Créer un utilisateur Matrix : l'invitation s'affiche avec le mot de passe, F5 ne recrée rien ; Courriel OAuth : « Démarrer », « J'ai autorisé, continuer » et le retour de Google ramènent à la page |
| 134 | **Les anciennes classes de `commun/` passent dans `modules/`** avec un nom français (table des noms dans `ARCHITECTURE.md`) ; `DatabaseManager` garde son nom et va dans `modules/donnees/`. Plus aucun `require_once` de classe : l'autoload s'en charge. Aucun changement de comportement : mêmes requêtes à voip.ms, mêmes courriels, mêmes pages | Les crons tournent ; **un retour arrière par `jobRestore.php` vers une sauvegarde d'avant la v134** (il cherche `DatabaseManager` dans les trois dispositions) ; ouvrir quelques pages |
| 135 | La validation de l'agenda (`TraitementComite::validerAgenda()`) et l'affichage d'un journal (`JournalDeTache::texteDuJournal()`) ne produisent plus de HTML : les pages le font | La page de validation de l'agenda, le lien de validation sans connexion (`token.php`) et les journaux au bas de la page principale : mêmes textes qu'avant |
| 136 | **« Envoyer ce rapport par courriel »** (« Mes statistiques », et le rapport d'un comité dans la console) devient un bouton POST avec jeton, suivi d'une redirection : c'était le dernier GET qui agissait, oublié en v132. Les commentaires disent maintenant les bons numéros d'issues (#77 : redirection ; #78 : « Forcer » par comité) | Ouvrir « Mes statistiques » : mêmes rapports, même aspect ; envoyer un rapport : « Courriel envoyé » s'affiche une fois, F5 ne renvoie rien ; dans la console, pour un comité membre d'un compte principal, le courriel ne contient que son DID |
| 137 | **Préparation du dépôt public.** La mise à jour suit la branche `main` et marche sans jeton GitHub ; un jeton refusé (révoqué, expiré) est ignoré : la demande se refait sans lui, et la console le dit. `up.sh`, `up.ps1` et `prepare_switchboard.sh` installent sans jeton depuis le dépôt public. `SECURITY.md` (signalement privé), `CONTRIBUTING.md`, `AUTHORS.md` ; données de test sans numéro ni adresse réels | La console montre « disponible sur GitHub » avec un numéro (sinon, la raison s'affiche) ; avec un jeton révoqué : « GitHub refuse le jeton configuré », et la vérification se fait quand même |
| 138 | **La sauvegarde de la BD n'utilise plus `ifsnop/mysqldump-php`** (GPL-3.0, qui ne s'accorde pas avec la licence) : la classe `DumpBD` (mysqli seulement) écrit le même `BD.sql`, lu dans une seule transaction, en utf8mb4 (rien ne change pour les tables actuelles, toutes en latin1). Elle refuse une base qui contient une vue ou un déclencheur. Nouveau zip de dépendances `precompileddependenciesv2.0.4.zip`, sans ce paquet : **la mise à jour remplace `vendor/`** (l'ancien est gardé dans `backups/<date>/vendor`). Le retour arrière vers une sauvegarde sans `vendor/` dont le zip diffère refait `vendor/` depuis ce zip (sinon, le code d'avant la v138 n'aurait plus de quoi sauvegarder la BD). L'extension `pdo_mysql` n'est plus exigée. **Mises à jour de sécurité** dans le même zip : `phpoffice/phpspreadsheet` 2.4.7 → 2.4.9 (3 failles, dans la lecture de fichiers et le chargement d'images externes, que SwitchBoard n'utilise pas ; le .xlsx produit est identique) et `symfony/http-client` 7.2.2 → 7.4.23 (2 failles, dans deux classes que SwitchBoard n'utilise pas ; la branche 7.2 n'est plus suivie). `composer.json` fixe la plateforme à PHP 8.3 : une mise à jour des dépendances ne peut plus exiger un PHP plus récent | Après l'installation : la console montre encore « disponible sur GitHub » (le client HTTP de la mise à jour a changé) ; `backups/<date>/vendor` existe ; les crons tournent ; lancer `php src/utils/jobBackup.php` (sous Docker : `docker exec -u www-data -w <racine> <conteneur php> php src/utils/jobBackup.php`) : son `BD.sql` commence par « Sauvegarde de la base de données de SwitchBoard », finit par « -- Dump completed » et a une ligne `DROP TABLE IF EXISTS` par table ; le rapport de comparaison des coûts se télécharge en Excel |
| 139 | **Relier un site Web à un comité** : la page SwitchBoard Chat d'un comité a une section « Sites Web reliés » (code de jumelage à coller dans WP Chat, valide 30 minutes ; retrait). Un comité qui n'utilise que le clavardage Web n'a plus besoin de compte voip.ms (les trois champs vides) | La page SwitchBoard Chat d'un comité s'ouvre, avec la section « Sites Web reliés » ; les crons tournent |
| 140 | **Version « pont »** (Chantier Versions, étapes 1 et 2) : appliquée par l'ancien moteur, elle crée la table `migrations_appliquees` et installe le nouveau moteur de mise à jour (migrations par nom, mode `SB_UPDATE_BRANCH` qui compare les commits). Voir `ReadmeMajAuto.md` | Fait : console « dernière migration de la BD : aucune, en attente : 0 » sur les 2 serveurs ; un vrai changement de garde bien passé sur le principal |
| 141 | **Nettoyage d'après le pont** : l'ancien système (`dbVersion.json`, anciens SQL numérotés, structure figée 127) est retiré ; une installation neuve part de `commun/depart-migrations-par-nom.sql`. Première migration en fichier : elle retire les lignes `db version` et `date maj version`. **Plus de retour arrière du code seul vers une version d'avant la v140** (avec la BD : possible) | Fait : console « dernière migration : 20261201-1430-retrait-db-version.sql, en attente : 0 » sur les 2 serveurs ; un vrai changement de garde bien passé sur le principal |
| 142 | **`gendidcostreport.php --user=<comité>` ne traite que ce comité** (il traitait aussi tous les comités abonnés : lancé à la main le 2026-12-01 pour renvoyer un rapport raté, il l'a renvoyé à tous). Le cron mensuel, sans `--user=`, ne change pas | Fait : console « code 142 » sur les 2 serveurs |
| 143 | **Rapport des coûts par DID : un crédit n'est jamais un coût** (seuls les montants négatifs de voip.ms comptent ; avant, tout crédit autre que `CC` devenait un frais partagé) | Fait : installée sur les 2 serveurs ; rapport de novembre d'un compte principal vérifié (11.35 $), renvoyé aux 9 comptes touchés |
| 144 | **Version par release** (Chantier Versions, étape 3) : les serveurs suivront la dernière release publiée (repli sur `main` tant qu'aucune n'existe) ; si GitHub ne peut pas dire quelle est la dernière release, rien n'est installé (avant : repli sur `main`) ; console allégée (« Version N : à jour », détails seulement en cas d'écart) ; guides du flux de publication | Fait : essayée sur l'env de test (branche), installée sur les 2 serveurs (« Version 144 : à jour »), release `v144` publiée sur le même commit (aucune bannière ensuite) |
| 145 | **La mise à jour ne fait jamais reculer un serveur** : la bannière n'apparaît que pour un numéro plus grand, le moteur (bouton et SSH) refuse un recul, la console le signale (une release supprimée ne fait plus offrir la précédente) | Fait : première version livrée par une release. `main` en 145 sans release : aucune bannière sur les 2 serveurs (preuve qu'ils suivent la release) ; release `v145` publiée, installée sur les 2 serveurs (« Version 145 : à jour », `docker logs` vide) |

Un point à connaître : la v130 déplace les fichiers. L'installation par le moteur de mise à jour remplace `src/` d'un bloc, donc rien
de l'ancienne disposition ne reste. Si un navigateur garde une ancienne feuille de style en cache, un rechargement complet règle l'affaire.

**La licence** est PolyForm Noncommercial 1.0.0 depuis le 2026-11-12 (fusion de la branche `licence-polyform`, à la demande d'un mainteneur). Un changement de
licence demande en principe l'accord de chaque titulaire de droits : le courriel du 2026-11-11 à l'autre mainteneur est resté sans réponse, et les
deux autres contributeurs n'ont pas été contactés. Si l'un d'eux s'y oppose, `git revert` de la fusion remet l'ancienne licence ; les copies déjà obtenues gardent leurs conditions (c'est dit dans le README).

**Restent sans date** : la liste complète, relevée à la revue de fin en reprenant le plan point par point, est à la fin de `archives/REFONTE-2026-11.md`
(dans le code, sur les serveurs, les vérifications réelles, ce qui revient aux mainteneurs). Les plus proches : retirer du pilote le vieux
`BD.sql` s'il existe ; relire les rapports du 1er décembre ; fermer, dans l'archive, les issues #28, #55, #68, #72, #77 et #78 (réglées dans le code).

## Passage au dépôt public

**Fait le 2026-11-12** (étapes 1 à 3 et 6 à 9) ; restent les étapes 4, 5 et 10. Le code devient public dans un **dépôt neuf**, sur la branche `main`, en un seul commit. Le dépôt privé n'est pas rendu public :
son historique, ses branches et ses issues contiennent des secrets et des données personnelles. Il est renommé et reste privé, comme
archive. Ordre à suivre, chaque étape faite avant la suivante :

1. **v137** (fait) : la mise à jour suit `main` et marche sans jeton ; un jeton refusé est ignoré ; les installateurs installent sans jeton.
2. **`main` dans le dépôt privé**, identique à `SwitchBoard2.0`, pour que les serveurs passés en v137 trouvent leur branche. Tant que le
   dépôt privé sert, chaque version est poussée sur les deux.
3. **Installer la v137** (fait sur les 2 serveurs) sur le pilote, le serveur principal et tout autre serveur connu. Un serveur resté avant la v137 cherchera
   `SwitchBoard2.0`, qui n'existera pas dans le dépôt public : il ne verra plus de mise à jour (une installation à la main règle l'affaire).
4. **Révoquer et changer les secrets** qui ont figuré dans l'historique du dépôt privé (la liste est remise aux mainteneurs, hors dépôt).
   À faire même si le passage est retardé.
5. **Accords** : celui des contributeurs sur la licence et sur leur nom dans `AUTHORS.md`. `ifsnop/mysqldump-php` (GPL-3.0, dans le
   zip des dépendances, qui servait à la sauvegarde de la BD) ne s'accordait pas avec une licence non commerciale : publié tel quel le 2026-11-12,
   **remplacé en v138** par `DumpBD`. Les v137 et d'avant, dans l'historique du dépôt public, contiennent encore le zip qui l'inclut.
6. **Renommer le dépôt privé** en `SwitchBoard-archive` ; il garde ses issues et reste privé.
7. **Créer le dépôt public** `Switchboarders/SwitchBoard`, vide, et y pousser le dépôt préparé (`main`). Branche par défaut : `main`.
8. **Réglages du dépôt public**, posés avant la première poussée : `main` ne peut être ni supprimée ni écrasée (poussée forcée), et
   aucune autre branche ne peut être créée. Un ancien clone ne peut donc rien y pousser par erreur (son historique n'a aucun lien avec
   `main`). Puis : signalement privé de vulnérabilités (onglet *Security*), détection des secrets avec blocage à la poussée, alertes
   Dependabot.
9. **Vérifier** (fait : serveur principal, clone sans identifiants, banc d'installation sans jeton contre le dépôt public, 76 vérifications sur 76) : le banc d'essai passe sur GitHub ; sur chaque serveur, la console montre « disponible sur GitHub » avec le bon numéro
   et aucun avertissement de jeton (sinon, retirer ou remplacer le jeton) ; le banc d'installation passe sans jeton
   (`Docker/tests/install/run-linux.sh`, il voit seul que le dépôt est public).
10. **Anciens clones** : dans chacun, `git remote set-url origin https://github.com/Switchboarders/SwitchBoard-archive.git` (sinon il
    pointe vers le dépôt public), puis cloner le dépôt public à part. Le dossier `Docker/` du serveur principal est un clone de l'ancien
    dépôt : le recloner depuis le dépôt public au prochain changement de `Docker/` (les conteneurs en marche n'en dépendent pas).

## Une modification, pas à pas

1. **Une branche locale** partie de `main` : `git switch main && git pull && git switch -c nom-court`. Les admins du dépôt poussent
   leur branche sur le dépôt (`git push -u origin nom-court`) ; un développeur qui n'est pas admin ne peut pas en créer : il passe par
   une copie (fork).
2. **Le banc d'essai** : `SwitchBoard/tests/banc/lancer.sh` (Docker requis ; MariaDB 12 par défaut, environ 5 minutes). Il doit être **vert avant toute
   fusion** ; on ajoute `--mariadb 10.11` **seulement si la version contient du SQL**. Les défauts déjà connus sont marqués `connu()` et ne rendent pas le banc rouge.
   Un changement qui ne doit rien changer à l'écran ou aux requêtes de voip.ms se prouve par les références (`reference/`) : elles restent identiques.
   Ne jamais enchaîner le banc et un commit sans lire le code de sortie du banc.
3. **Relire le diff**, pas seulement le résultat du banc. Si la modification change la lecture des agendas ou la sonnerie, comparer en plus l'ancien et le nouveau code
   sur de vrais agendas en cache d'un serveur.
4. **Version** : `codeVersion` dans `src/updatejson/codeVersion.json`, monté de 1 sur `main` juste avant de publier la release,
   jamais dans une branche. Un changement de la BD est un fichier daté de `src/updatejson/migrations/` (`CONVENTIONS.md`, section 7),
   écrit dans la branche.
5. **Fusion dans `main`**, **sur demande d'un mainteneur seulement** (une contribution externe arrive par une PR, voir `CONTRIBUTING.md`). Une branche fusionnée peut être supprimée ; une branche non fusionnée, jamais sans l'accord d'un mainteneur. Une issue se
   ferme à la main, avec l'accord d'un mainteneur et un commentaire qui dit ce qui est réglé et ce qui reste.
6. **Release** : publiée sur le commit du numéro (`ReadmeMajAuto.md`, « Les releases »). C'est elle qui fait apparaître la bannière.
   **Installation** : serveur pilote d'abord, puis serveur principal, par la console d'administration (clic d'un admin) ou par SSH (`php src/miseajour.php`).
   Vérifier la version, la BD, l'absence d'erreur PHP dans les journaux, puis le premier changement de garde réel sur le serveur principal.
7. **Mettre à jour la table « Où on en est »** ci-dessus.

## Règles à ne pas enfreindre

- **Rien n'est commité ni poussé sans la demande d'un mainteneur.** Montrer le diff avant.
- **Le téléphone de garde ne doit jamais être cassé** : toute modification qui touche voip.ms, la sonnerie, la mise à jour ou les droits d'accès demande le plus
  de soin. Le banc ne remplace pas l'observation d'un vrai changement de garde.
- **Ne pas toucher** au nid `Docker/web` ni aux permissions du conteneur (décision, pas une omission), ni à la liste « Ne bougent jamais » de `CONVENTIONS.md` (section 8).
- Pas de rustine sur du vieux code : si une correction touche du code mal fichu, on le réécrit proprement, avec les mêmes façons de faire partout.
  Pas de gros chantier de normalisation sans en parler d'abord. Un test par bogue corrigé.
- Aucun secret dans le dépôt, les journaux ou les messages : un mot de passe API voip.ms apparaît dans l'URL des appels ; ne jamais afficher une URL
  d'appel, masquer les numéros de téléphone dans tout ce qu'on cite. Aucun nom de famille, adresse ni nom de serveur réel dans un guide suivi par Git (les prénoms des mainteneurs sont permis).
- **Une release publiée fait apparaître la bannière de mise à jour sur tous les serveurs**, et n'importe quel admin peut cliquer.
  Ne publier que si on est prêt à l'installer (et pas pendant une minute 0 : le cron de sonnerie bloque la mise à jour). Tant qu'aucune
  release n'est publiée, c'est la fusion dans `main` qui la fait apparaître. **Ne pas supprimer une release publiée** : on en publie une plus
  récente. La mise à jour ne fait jamais reculer un serveur (depuis la v145).

## Accès (hors dépôt)

Cette liste dit **de quoi on a besoin**, pas où le trouver.

| Besoin | Pour quoi |
|---|---|
| Docker et Git sur le poste, droit de pousser sur `main` | Écrire le code, lancer le banc, fusionner |
| Console d'administration des 2 serveurs | Installer une version (le serveur principal exige une 2FA envoyée par courriel) |
| SSH du serveur principal (Docker) | Lire les journaux des crons, vérifier un changement de garde |
| Accès au serveur pilote (cPanel, SSH) | Installer et vérifier d'abord là |
| Compte voip.ms (lecture) | Contrôler le groupe de sonnerie réel après un changement de garde |

Si un de ces accès manque un jour, la partie « vérifier » revient à celui qui l'a : le code et le banc se font sans.

## Si on s'arrête en pleine tâche

Écrire ici l'état exact (branche, ce qui est fait, ce qui reste, ce qui est vérifié ou non). Une branche non fusionnée et non commitée reste sur le poste de celui qui
travaillait : si la main change, **commiter et pousser la branche d'abord, sur demande d'un mainteneur**, sinon l'autre ne la verra pas.
