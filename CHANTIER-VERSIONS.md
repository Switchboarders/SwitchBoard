# Chantier Versions : plan de travail

> **Statut : étapes 1 et 2 (v140) et nettoyage 2e (v141, commit `fa41a07`, le 2026-12-01) fusionnés et installés sur le pilote et le principal. Changement de garde réel en v141 bien passé. Reste : l'étape 3 (releases).** Ce fichier est la seule référence du chantier. Chaque tâche met
> son état à jour au début et à la fin. Le guide `GUIDE-DEVELOPPEUR.md` décrit le fonctionnement visé.

## But

Permettre à plusieurs développeurs de travailler chacun dans leur branche **sans conflit de numéros de version ni de
migrations**, et de tester avec la mise à jour automatique, sans jamais risquer le téléphone de garde.

Trois idées, trois étapes :

1. **SHA de branche** : en mode `SB_UPDATE_BRANCH`, la mise à jour compare l'empreinte du commit, pas le numéro.
2. **Migrations par nom** : chaque migration est un fichier daté, et la base retient la liste de ce qui est appliqué.
3. **Version par release** : le numéro officiel n'est écrit qu'à la publication d'une release, et les serveurs suivent
   les releases au lieu de `main`.

## Règles du chantier

- Une étape = une branche locale, une à la fois, sans travail en parallèle.
- Le banc d'essai (`SwitchBoard/tests/banc/lancer.sh`) est **vert** avant toute fusion. Pas de fusion sans lui.
- Rien n'est commité ni poussé ni fusionné sans la demande de la personne responsable.
- On ne touche pas à `Docker/web`, ni à la liste « Ne bougent jamais » de `CONVENTIONS.md` (section 8) sans accord.
- Chaque version fusionnée est installée d'abord sur le serveur pilote, puis sur le serveur principal.
- Pas de fusion pendant une minute 0 (le cron de sonnerie bloque la mise à jour).
- Un test par bogue corrigé. Pas de rustine : on réécrit proprement.
- Modèle : **Opus** pour les étapes 2 et 3 (elles touchent la mise à jour et la base, donc le téléphone de garde).
  L'étape 1 peut aller à Sonnet si le banc protège le résultat. Si Sonnet bloque, la tâche repasse à Opus.

## Tableau des tâches

| # | Tâche | Branche | État |
|---|---|---|---|
| 0 | Préalables : banc, lecture du code manquant, décisions | aucune | **faite** |
| 1 | SHA de branche | `sha-de-branche` | **fusionnée (v140)** |
| 2a | Migrations par nom : table et application | `migrations-par-nom` (partie de `sha-de-branche`) | **fusionnée (v140, `cd55dd2`)** |
| 2b | Migrations par nom : installation neuve | idem | **fusionnée (v140, `f092943`)** |
| 2c | Migrations par nom : version « pont » | idem | **fusionnée (v140, `2c5f6cb`)** |
| 2d | Migrations par nom : scénarios du banc | idem | **fusionnée (v140, `2e70277`)** |
| 2e | Nettoyage d'après le pont : nouvelle structure figée, retrait de l'ancien système | `nettoyage-apres-pont` | **fusionnée et installée (v141, `fa41a07`)** sur le pilote et le principal ; changement de garde réel bien passé |
| 3 | Version par release | `version-par-release` | en cours (code, console et guides faits ; reste l'essai sur l'env de test, la v144 et la première release) |
| 4 | Guides à jour (`ReadmeMajAuto`, `ARCHITECTURE`, `CONVENTIONS`, `PASSATION`, guide du développeur) | dans chaque étape | **étapes 1 et 2 fusionnées (v140)** ; étape 3 à faire |

## Tâche 0 : préalables (aucune modification de code)

À faire avant la tâche 1.

1. **Banc de référence** : vérifier que Docker fonctionne sur ce poste (`docker info`, lancé par Pierre) et que
   `lancer.sh` est vert sur `main` tel quel. Noter la durée réelle. Si le banc ne tourne pas ici, le chantier ne
   commence pas.
2. **Lire** (lecture seule) :
   - `repomanager.php` : comment demander à GitHub le SHA du dernier commit d'une branche ;
   - le portail : combien de fois par heure `checkNewVersionAvailable()` appelle GitHub, et s'il y a un cache
     (sans jeton, GitHub limite les appels) ;
   - `CONVENTIONS.md` section 8 : ces fichiers y sont-ils ?
   - le comportement du script quand la base est à un numéro **plus haut** que le code.
3. **Décisions à prendre** (voir la fin du fichier). Les noter ici avant de commencer.

## Tâche 1 : SHA de branche

**Objectif** : avec `SB_UPDATE_BRANCH` défini, la bannière et le script comparent le SHA du dernier commit de la
branche au SHA installé. Plus besoin de monter un numéro pour tester un changement de code.

**Fichiers probables** : `updatemanager.php`, `MiseAJour.php` (`preparerVersionNeuve`, `estDejaAJour`), éventuellement
`repomanager.php`.

**Ce qu'il faut faire**
- À la fin de la préparation, en mode branche seulement, écrire le SHA installé dans un petit fichier du nouveau
  dossier `src/`, avant l'échange de dossiers. Le SHA vient du nom du dossier de l'archive
  (`{propriétaire}-{dépôt}-{sha}/`), déjà lu par `verifierReference`.
- `checkNewVersionAvailable()` : en mode branche, comparer le SHA distant au SHA installé.
- `estDejaAJour()` : en mode branche, comparer aussi les SHA.
- Rien ne change quand `SB_UPDATE_BRANCH` n'est pas défini.

**Critères d'acceptation**
- Sans `SB_UPDATE_BRANCH` : comportement identique à la v139, vérifié par le banc.
- Avec `SB_UPDATE_BRANCH` : deux commits successifs de code, sans changement de version, déclenchent chacun la
  bannière et l'installation.
- Un SHA identique donne « déjà à jour ».
- Une panne de GitHub ne casse pas le portail (même message qu'aujourd'hui).

**Tests** : nouveaux scénarios du banc (faux GitHub avec deux commits de branche) + non-régression de `32_mise_a_jour.php`.

**Limite connue** : seules les branches **sans migration SQL** sont couvertes. Les migrations viennent à l'étape 2.

## Tâche 2 : migrations par nom

**Objectif** : plus de compteur partagé. Chaque migration est un fichier, et la base retient ce qui est appliqué.

**Conception**
- Dossier `src/updatejson/migrations/`, fichiers nommés `AAAAMMJJ-HHMM-description.sql`, ordre = ordre des noms.
- Table `migrations_appliquees` : nom, date d'application, empreinte du contenu, **version du code qui l'a appliquée**
  (colonne `version_code`, par exemple 141). Le lien entre une version du code et la base se lit ainsi.
- La ligne `db version` de la table `parameters` est **retirée** (décision A). Le numéro de version de la base
  disparaît ; seul reste le numéro du code, qui est le numéro de la release.
- **Console d'administration** : elle affiche le nom de la dernière migration appliquée, et l'écart avec ce que le code
  attend (« migrations en attente : N »). Elle remplace « version du schéma de BD ».
- Les messages d'erreur de `MiseAJour.php` (migration échouée) disent **quelle** migration a échoué, et non « la base est
  à la version N ».
- `restoreDatabase()` (retour arrière de la base) doit aussi faire reculer la table `migrations_appliquees` : une
  migration restée inscrite alors que ses tables ont disparu ne serait jamais rejouée. **Point délicat, à lire en entier
  avant de coder.**
- La mise à jour applique **tout fichier absent de la table**, dans l'ordre des noms, même s'il est plus ancien qu'un
  fichier déjà appliqué.
- **Garde-fou** : un fichier déjà appliqué dont l'empreinte a changé fait refuser la mise à jour, avec un message clair.
- Base avec plus de migrations que le code : avertissement seulement, jamais de blocage.
- Une migration qui échoue n'est pas inscrite. La sauvegarde de la base avant migration reste comme aujourd'hui.
- Le verrou de sonnerie reste tenu pendant les migrations, comme aujourd'hui.

**2a. Table et application** : `DatabaseManager.php` (`appliquerMigration`), `MiseAJour.php` (`lireMigrations`, `migrer`).
**Fait en 2a** : classe `Migrations` (lecture du dossier, comparaison à la table), `DatabaseManager`
(`lireMigrationsAppliquees`, `derniereMigrationAppliquee`, `appliquerMigration` à 4 arguments), `MiseAJour`
(`lireMigrations`, `migrer`), console (dernière migration, en attente, en trop, modifiées), SQL de la table dans
`updatejson/migrationsappliquees1.sql` (pour le pont), dossier `updatejson/migrations/` gardé par un `README.md`,
scénario `32_migrations_par_nom.php` (43 vérifications, vert). `restoreDatabase()` : rien à changer, la table est
dans le dump et revient avec lui (vérifié au banc, y compris un dump d'avant la table).

**Découvertes de 2a, à régler plus loin**
- **2b** : `createDatabase()` suit encore `dbVersion.json` (commentaire « CHANTIER VERSIONS, tâche 2b ») et la
  structure figée est la **127**, pas la 139. `getDbVersion()` reste jusque-là (34_dump_bd s'en sert).
- **2c, contradiction du plan** : le pont ne peut pas retirer `dbVersion.json` de **son** archive, puisque le vieux
  moteur l'y lit. Le retrait se fait dans une version suivante.
- **2c, à décider** : garder la ligne `db version` pendant le pont. Si le remplacement du code échoue après la
  migration du pont, le vieux moteur reste en place et en a besoin pour relancer. Elle serait retirée plus tard par
  une migration en fichier.
- **2c** : une migration en fichier livrée dans l'archive du pont n'est pas appliquée par le vieux moteur, elle
  attend la mise à jour suivante. Le code du pont ne doit donc en dépendre d'aucune.
- **2d** : seront rouges jusque-là : `32_mise_a_jour`, `34_sauvegardes` (ils lisent `db version`), et la référence
  `page-admin-adminpanel.html` de `48_instantane_pages` (la ligne de la console a changé).

**Fait en 2b** : toutes les entrées 128 à 139 de `dbVersion.json` sont **vides** (la dernière avec du SQL est la 113),
donc la structure figée 127 est celle d'aujourd'hui : elle est **gardée**. `createDatabase()` : structure figée, puis
`migrationsappliquees1.sql` (le même SQL que le pont), puis tous les fichiers de `migrations/`, inscrits avec la version
du code installé. Plus de ligne `db version` ni `date maj version` sur une installation neuve. `getDbVersion()` retirée.
En-tête de la structure figée mis à jour (commentaires seulement). Le banc vérifie qu'aucune entrée de `dbVersion.json`
au-dessus de 127 n'a de SQL.

**Rouges du banc complet après 2b (tous pour 2d)** : `00_socle` et `10_faux_services` (lisent `db version`),
`32_mise_a_jour` et `34_sauvegardes` (plantent sur `versionBD()`), `48` (référence de la console ; la page comité
diffère parce que le 32 s'arrête tôt), `43_amorce` (je crois : `/tmp/src-origine` laissé par le 32 planté, recopié
en `src/src/` par le scénario suivant ; à confirmer).

**2c, à revoir** : le plan disait « inscrit comme appliqué tout l'historique ». Inutile et nuisible : les anciennes
migrations ne sont pas des fichiers, des lignes pour elles seraient « inconnues du code » et donneraient un
avertissement à chaque mise à jour. Le pont ne fait que créer la table (vide).

**Fait en 2c** : entrée `{"noVersion":"140", "file":"migrationsappliquees1.sql"}` à la fin de `dbVersion.json`,
`codeVersion` à 140 (**numéro provisoire**, redonné à la fusion). Le SQL de la table a `IF NOT EXISTS` : un pont
interrompu après la création se relance. Le pont crée la table **vide** : pas d'historique inscrit, pas de
nouvelle structure figée, `db version` laissée en place. `lancer.sh` dépose dans le conteneur le `src/` du commit
`abbf1ef` (v139, `COMMIT_AVANT_LE_PONT`). Nouveau scénario `32_pont.php` (vert) : le **vrai vieux moteur** v139
applique le pont ; les migrations par nom attendent le nouveau moteur, qui les applique à la mise à jour suivante ;
le retour arrière par `jobRestore.php --avec-bd` ramène code et BD d'avant le pont, et le pont se refait ; un pont
interrompu se relance ; un serveur passé par le pont et une installation neuve ont la même structure.

**Points ouverts de 2c**
- **Env de test** : sa BD est en **140** (branche `essai-branche`). Le pont au numéro 140 y serait **sauté** et le
  nouveau code n'aurait pas sa table. Avant l'essai sur l'env de test : remettre sa ligne `db version` à 139
  (commande préparée pour Pierre), ou donner au pont un numéro plus haut.
- ~~Garder `dbVersion.json` figé ou le retirer~~ **Décidé (Pierre, 2026-11-28)** : le pont les garde (le vieux
  moteur en a besoin), puis la tâche **2e** retire tout l'ancien système et repart d'une nouvelle structure figée.
  La ligne `db version` reste jusque-là : elle sert au retour arrière du code seul (le mode par défaut de
  `jobRestore.php`) juste après le pont.
- La règle « `codeVersion` égale le dernier `noVersion` » s'arrête au pont : `10_faux_services` et `CONVENTIONS.md`
  à revoir (2d et 4).
- Si `main` reçoit une autre version avant le pont, mettre `COMMIT_AVANT_LE_PONT` de `lancer.sh` à jour.
- Le banc ne vérifie le pont que depuis la v139 : le pilote doit y être avant (décision 8).

**2b. Installation neuve** : `createDatabase()` et la structure figée. Elle doit produire une base identique à celle
d'un serveur mis à jour.
**2c. Version « pont »** (découverte de la tâche 0 : c'est le **vieux moteur** installé sur les serveurs qui applique
le pont, car il lit `updatejson/dbVersion.json` dans l'archive téléchargée. Le pont est donc une dernière migration
numérotée de l'ancien système : son SQL crée la table et y inscrit l'historique. Ensuite seulement le nouveau moteur
prend le relais, et `dbVersion.json` n'est plus lu) : crée la table, inscrit comme appliqué tout l'historique jusqu'à la dernière version
actuelle, retire l'ancien `dbVersion.json` et met la structure figée à jour.
- **Condition** : tous les serveurs sont à jour avant le pont, sinon un serveur en retard perd la liste de ses
  anciennes migrations.
- À essayer sur une copie d'une vraie base, puis sur le serveur pilote, avant le principal.
**2d. Scénarios du banc** : `32_mise_a_jour.php` (58 endroits liés aux numéros), `34_sauvegardes.php` (22),
`commun/mise_a_jour.php` (17), `10_faux_services.php`, `33_journaux.php`, `00_socle.sh`, `commun/banc.php`.

**Fait en 2d** : `commun/mise_a_jour.php` publie une migration **en fichier** (`MIGRATION_NEUVE`, `MIGRATION_INTERMEDIAIRE`,
`remplacerMigrations()`, `migrationInscrite()`) ; `32_mise_a_jour`, `34_sauvegardes`, `10_faux_services`, `00_socle`
adaptés. **Retirés** de `32_mise_a_jour` : le test « version 113 » (un serveur qui arrive de la v112 par l'ancien
moteur : ce chemin n'existe plus, `32_pont` couvre l'ancien moteur) et les pannes propres à `dbVersion.json`
(illisible, pas en ordre, fichier absent), remplacées par « dossier des migrations absent » et « migration mal
nommée ». La section installation neuve de `32_mise_a_jour` ne garde que la comparaison à la structure figée (le
reste est dans `32_migrations_par_nom`). La règle « `codeVersion` égale le dernier `noVersion` » est remplacée : le pont
reste la dernière entrée, à un numéro qui ne dépasse pas `codeVersion` (`32_pont`). Références : la ligne de la
console (`page-admin-adminpanel.html`) et 4 passages de sonnerie en moins dans `voipms-32_mise_a_jour.txt` (ceux des
deux tests retirés). Banc complet **vert** (5 min 27 s). `43_amorce` et la page comité du `48` étaient bien des
effets de cascade : verts sans y toucher.

**2e. Nettoyage d'après le pont** (décidé par Pierre le 2026-11-28 : on repart d'une nouvelle structure figée)
- **Conditions, toutes deux obligatoires** :
  1. le pont est installé et vérifié sur le serveur principal **et** sur le pilote (la console affiche « dernière
     migration de la BD ») ; sinon un serveur en retard aurait sa mise à jour bloquée (sans danger pour la
     sonnerie, mais à réparer à la main) ;
  2. **aucune migration en fichier n'existe encore** dans `updatejson/migrations/` : la nouvelle structure figée
     contient alors exactement toutes les tables, et rien ne diffère entre une base neuve et un serveur.
- **Ce qu'elle fait** :
  - nouvelle structure figée : les tables d'aujourd'hui **et** `migrations_appliquees` ; `createDatabase()` part d'elle
    puis applique les fichiers de `migrations/` ;
  - retrait de `dbVersion.json`, `structure-figee-127.sql`, `migrationsappliquees1.sql`, des anciens fichiers SQL
    numérotés (`sbchat1.sql`, `securityupgrade1.sql`, etc.) et de la constante `NOM_FICHIER_DB_VERSION` ;
  - retrait des lignes `db version` et `date maj version` de `parameters` sur les serveurs (la première migration en
    fichier, sans effet sur une base neuve) ;
  - banc : retrait de `32_pont.php` et du dépôt du `src/` v139 dans `lancer.sh` (ils n'ont plus d'objet) ;
    `32_migrations_par_nom.php` : la vérification « seule l'entrée du pont a du SQL » disparaît avec `dbVersion.json`.
- **Ce qu'on perd** : le retour arrière du **code seul** vers une version d'avant le pont (la mise à jour suivante
  bloquerait jusqu'à ce qu'on remette la ligne `db version` à la main). Le retour arrière avec la BD
  (`jobRestore.php --avec-bd`) reste possible.
- **À décider à ce moment-là** : le nom de la nouvelle structure figée (son numéro n'a plus de sens avec les
  migrations par nom), et la règle pour un éventuel prochain gel quand des migrations en fichier existeront.
- **Décidé (Pierre, 2026-12-01)** : la nouvelle structure figée s'appelle `src/commun/depart-migrations-par-nom.sql`
  (point de départ des migrations par nom ; sans numéro ni date). **Décidé (Pierre, 2026-12-06)** : aucun prochain gel prévu ; seule la règle de `CONVENTIONS.md` vaut (on ajoute des migrations, le point de départ n'est jamais modifié). Un gel se rediscutera le jour où les installations neuves deviendront lentes ou gênantes ; il demandera que tous les serveurs aient appliqué toutes les migrations avant.

**Critères d'acceptation**
- Deux migrations de branches différentes, dans les deux ordres possibles, donnent la même base finale (si elles sont
  indépendantes).
- Une migration plus ancienne qui arrive après une plus récente s'applique.
- Un fichier modifié après application est refusé.
- Une panne au milieu d'une migration laisse l'ancien code en marche et la sonnerie qui fonctionne (règle du banc).
- Un serveur converti par le pont et une installation neuve donnent la même structure de base.
- Le retour arrière (`jobRestore.php`) fonctionne toujours.

**Risques** : c'est l'étape qui touche tous les serveurs. MariaDB ne défait pas le SQL de structure : une migration à
instructions multiples peut s'arrêter à moitié (risque qui existe déjà). Le pont ne se fait qu'une fois.

## Tâche 3 : version par release

**Objectif** : une fusion dans `main` ne déclenche plus la bannière ; seule une release le fait. Le numéro de version
n'est écrit qu'au moment de publier.

**Ce qu'il faut faire**
- Le chemin « release » existe déjà dans `resolveRef()` ; le tester pour de vrai avec GitHub (le banc ne fait que le
  simuler), y compris les cas : aucune release, brouillon, pré-release, tag annoté.
- Décrire le flux de publication (qui, quand, quelle commande) et le numéro de version de la release (le même que
  `codeVersion.json`).
- Documenter la reprise si une release est mauvaise (en publier une plus récente).

**Critères d'acceptation**
- Avec une release publiée : les serveurs installent exactement son commit, empreinte vérifiée.
- Une fusion dans `main` sans nouvelle release ne change rien chez les serveurs.
- Sans aucune release : comportement actuel (branche de repli), tant que ce repli est conservé.

**Décidé** : le repli sur `main` est gardé pendant la transition (voir la décision 6).

**Trouvé et corrigé (2026-12-04, `d57bcfe`)** : quand GitHub ne pouvait pas dire quelle était la dernière release
(panne, limite de requêtes, tag illisible), la mise à jour retombait sur `main` et pouvait installer du code fusionné
mais pas publié. Maintenant, seul un 404 (« aucune release ») permet le repli ; toute autre erreur arrête tout, sans
bannière. Prouvé au banc (`32_mise_a_jour`, cas « dernière release illisible » et « tag de la release illisible »).

**Fait sur la branche** : console allégée (`45c4bae`) ; flux de publication et reprise d'une release mauvaise décrits
dans `ReadmeMajAuto.md` (« Les releases »), repris dans `PASSATION.md`, `CONVENTIONS.md`, `GUIDE-DEVELOPPEUR.md` et
`ARCHITECTURE.md`.

**Risque trouvé et corrigé (branche `garde-fou-version`, v145)** : rien n'empêchait d'installer un numéro plus bas (la
bannière comparait « différent »). Supprimer une release publiée aurait fait offrir la précédente à tous les serveurs,
comme une mise à jour. Maintenant la bannière exige un numéro plus grand, le moteur refuse un recul (bouton et SSH) et
la console le signale. Prouvé au banc (`32_mise_a_jour`, « release plus ancienne ») : l'ancien code installait 143
par-dessus 144.

**Ordre prévu (accepté par Pierre)** : essai de la branche sur l'env de test (`SB_UPDATE_BRANCH`) ; fusion en v144 et
installation (pilote, puis principal) ; publication de la première release `v144` sur le même commit (aucune bannière
attendue, la version est la même) ; prévenir Carl qu'une fusion n'atteint plus les serveurs ; puis les essais réels sur
l'env de test (brouillon, pré-release, tag annoté, vraie installation en ramenant son `codeVersion.json` à 143).

**Ajouté (Pierre, 2026-12-01) : alléger les lignes de version de la console** (`adminpanel.php`, en haut de la page).
Dans le cas normal, une ligne courte : « Version 141 : à jour ». Les détails ne paraissent qu'en cas de problème :
version différente ou GitHub sans réponse, migrations en attente (avec leur nom), inconnues du code, modifiées ou
illisibles. La ligne « dernière migration de la BD » disparaît du cas normal. Mode de développement : « branche X,
commit Y », les deux commits seulement s'ils diffèrent. Fait à l'étape 3 parce qu'elle change déjà le sens de
« disponible sur GitHub » (la release au lieu de `main`). À prévoir : traductions anglaises à la main, référence
`page-admin-adminpanel.html` du banc, vérifications de `32_migrations_par_nom` et `32_mise_a_jour` qui lisent ces lignes.

## Après l'étape 3 (hors chantier)

**Noté (Pierre, 2026-12-02) : avertir d'une adresse de rapports vide.** Le 2026-12-01, le rapport des coûts d'un compte
principal n'est jamais parti : son champ `validationfeedbackemail` était vide (le journal disait seulement « envoi
impossible à « » »). Une adresse vide peut être normale : donc un simple rappel, pas un blocage. Idée : sur la page du
compte dans le portail, un avertissement quand le compte est abonné aux rapports (`sendstats`) et que ce champ est vide.
Page pas encore regardée. Un test au banc.

**Noté (Pierre, 2026-12-03) : bogue du rapport des coûts par DID, une recharge PayPal comptée comme un coût.**
`CoutsDid::buildReport()` (`src/modules/rapports/CoutsDid.php`, étape 3 du calcul) n'ignore que les recharges de type
`CC` ; une recharge de type `PAYPAL` tombe dans les « frais non attribuables », et `abs()` en fait un coût positif.
Effet vu dans un rapport du 2026-12-01 à un comité local : 30 $ de trop (49.07 $ au lieu d'environ 19.07 $). Touche tout
compte qui recharge par PayPal. Avant de corriger : voir de vraies transactions voip.ms (types et signes des montants)
pour choisir entre une liste des types de paiement à ignorer et le signe du montant (plus solide si voip.ms le donne de
façon fiable). Un test au banc. Pas de danger pour la sonnerie : un faux chiffre dans un courriel.
Les comptes « comité membre » sont sans doute touchés aussi : leur rapport ne montre que leur part des frais partagés
du compte principal (24.38 $ pour un comité dont les vrais coûts étaient d'environ 1.44 $, le 2026-12-01), sans le
détail. **Confirmé le 2026-12-04** (page admin « Consulter ou envoyer les statistiques de l'utilisateur », qui montre tout le
compte sans rien envoyer) : sur le compte principal, deux transactions `CREDIT - other` (107.01 $ et 63.47 $, soldes des
anciens comptes voip.ms de deux comités, versés au compte principal à leur transfert) sont comptées comme frais
partagés : 170.64 $ répartis sur 7 DID, 24.38 $ chacun, alors que les vrais frais partagés n'étaient que 0.16 $ (appels
non identifiables). Donc **tout crédit** est touché, pas seulement PayPal : `CC`, `PAYPAL`, `CREDIT`… Un crédit ou un
transfert de solde n'est jamais un coût mensuel (Pierre).

**Second défaut probable, même fonction** : un frais lié à un DID n'est imputé à ce DID que si le type de transaction
**se termine** par son numéro (`$didTxnSuffixPattern`). Un frais de transfert de numéro, de type
`OTHERCHARGE:LNP<numéro> LNP Resubmitted`, ne se termine pas par le numéro : il va dans les frais partagés, et chaque
DID du compte paie une part du transfert d'un autre. Déduit de l'affichage d'un rapport (formaté « type - description »),
pas vérifié avec de vraies données. **Remis à plus tard (Pierre, 2026-12-04)** : frais rares (transfert d'un numéro),
et les imputer au bon DID demande une nouvelle ligne « Autres frais du DID » (courriel, page admin, CSV, traductions).
Le premier défaut (crédits) est corrigé à part, branche `couts-did-credits` (v143).

## Décisions à prendre (tâche 0)

1. ~~Format du nom des fichiers de migration~~ **Décidé** : `AAAAMMJJ-HHMM-description.sql`
   (par exemple `20261130-0900-champ-delai.sql`).
2. ~~Algorithme de l'empreinte des migrations~~ **Décidé** : SHA-256 du contenu du fichier.
3. ~~Que devient la ligne `db version`~~ **Décidé : elle est retirée** (voir tâche 2). La console garde un repère :
   dernière migration appliquée et migrations en attente. Chaque migration note la version du code qui l'a appliquée.
   **Décidé** : quand la base a *plus* de migrations que le code (après un retour arrière du code), la mise à jour
   **prévient seulement** (avertissement dans la console et le journal), elle ne bloque pas : un retour arrière sert à
   se sortir d'un problème, il ne doit pas empêcher de repartir.
4. ~~Numéro de la version « pont »~~ **Décidé** : il se donne à la fusion, comme toutes les versions. **Reste à
   fixer plus tard** : la date visée (jamais pendant une minute 0).
5. ~~Qui publie les releases~~ **Décidé** : Pierre par défaut ; Carl (admin principal du dépôt) peut publier aussi, en
   **prévenant avant** et avec la même liste de vérifications : banc vert sur `main`, pas de minute 0, serveur pilote
   prêt. Rien ne bloque Carl techniquement, c'est une convention. On installe d'abord sur le serveur pilote.
6. ~~Garder ou retirer le repli sur `main`~~ **Décidé** : pendant la transition, sans release publiée, le serveur
   retombe sur `main` comme aujourd'hui (rien n'est jamais bloqué). On pourra le retirer plus tard, une fois la première
   release publiée et éprouvée. **Définitif (Pierre, 2026-12-06)** : le repli est gardé, il sert à un fork qui démarre sans
   release (retirer coûterait une réécriture du banc, pour un risque rare : toutes les releases supprimées). Voir
   `ReadmeMajAuto.md`, « Faire suivre son propre dépôt (fork) ».
7. ~~Une seule personne fusionne à la fois : comment on se coordonne.~~ **Décidé** : un message sur Signal avant de
   fusionner (« je fusionne `nom-de-branche` »). Chacun attend la réponse du précédent avant de remettre sa branche à jour.
8. ~~Comment prévenir les autres serveurs~~ **Décidé** : Pierre met le serveur pilote en v139 (par la console) avant le pont. Le principal y est déjà.
   **État des serveurs au 2026-11-28** : le serveur principal est en v139, le serveur pilote en v138, et un troisième
   serveur n'a **jamais été mis à jour** depuis son installation (version d'origine) et **doit disparaître
   prochainement**. **Décidé** : il est écarté du chantier. Le pont ne vise que le principal et le pilote (le pilote
   passe en v139 d'abord). **Consigne** : ne pas cliquer sur « mettre à jour » sur ce serveur, son vieux moteur n'est
   pas fait pour le saut. Si sa disparition tarde au-delà du pont, à revoir.
9. **Décidé** (Pierre et Carl, 2026-11-28) : le chantier peut modifier le contenu de `updatejson/` (ajout du dossier
   `migrations/`, retrait de `dbVersion.json` après le pont), malgré la règle « Ce qui ne bouge jamais » de
   `CONVENTIONS.md` (section 8). Le dossier lui-même n'est ni renommé ni déplacé. La section 8 sera mise à jour en
   même temps que le code, dans la tâche 4.

10. **Reporté (Pierre, 2026-12-04)** : la règle « seulement main » du dépôt empêche un développeur non admin de pousser une
   branche. Assouplir la règle ou passer par des forks et des pull requests : à décider avec Carl quand un 3e développeur
   sera prêt à travailler avec GitHub.

## Ce qui n'est pas vérifié

- Le comportement de GitHub avec une release en brouillon, en pré-release ou avec un tag annoté : à essayer pour de vrai à
  l'étape 3 (le banc ne fait que le simuler).
- ~~La règle d'un éventuel prochain gel de la structure de départ~~ **Décidé le 2026-12-06** : aucun prochain gel prévu (voir 2e).

*Vérifié depuis le début du chantier :* le banc fonctionne sur ce poste (environ 5 min 40 s) ; une base avec plus de
migrations que le code est acceptée avec un avertissement (`32_migrations_par_nom`) ; la liste « Ne bougent jamais »
a été discutée et tranchée (décision 9).

## Journal

| Date | Tâche | Ce qui a été fait |
|---|---|---|
| 2026-11-28 | 0 | Banc de référence sur `main` : **vert**, 5 min 58 s. Docker fonctionne sur ce poste (une note de travail locale disait le contraire). |
| 2026-11-28 | 0 | Décision : `db version` retirée ; repère de la dernière migration dans la console ; colonne `version_code` dans la table. |
| 2026-11-28 | 0 | Décision : base avec plus de migrations que le code = avertissement seulement, pas de blocage. |
| 2026-11-28 | 0 | État des serveurs relevé : principal v139, pilote v138, un troisième jamais mis à jour et écarté du chantier (il doit disparaître). |
| 2026-11-28 | 0 | Décision : repli sur `main` gardé pendant la transition quand aucune release n'existe. |
| 2026-11-28 | 0 | Décisions 1, 2, 4, 5 et 7 prises : nom des migrations, empreinte SHA-256, numéro du pont donné à la fusion, releases par Pierre ou Carl en prévenant, coordination par Signal. Reste la décision 8 (prévenir les serveurs) et la date du pont. |
| 2026-11-28 | 0 | Décision 8 (pilote en v139 par Pierre avant le pont) et décision 9 (Pierre et Carl acceptent de modifier le contenu de `updatejson/`). Lecture du code faite : le pont est appliqué par le vieux moteur ; le portail appelle GitHub une fois par ouverture de la page d'administration. |
| 2026-11-28 | 1 | SHA de branche écrit (repomanager, updatemanager, MiseAJour, console, constantes), 15 vérifications au scénario 32, référence voip.ms du 32 régénérée (+12 lignes attendues), traductions anglaises ajoutées à la main, `ReadmeMajAuto.md` à jour. Banc complet **vert** (5 min 38 s). |
| 2026-11-28 | 1 | Branche poussée. Essai réel sur l'env de test avec le vrai GitHub : installation par l'ancien moteur, puis par le nouveau (commit noté), puis un commit vide (14ad4ae) au même numéro : vu et installé. Ça marche. |
| 2026-11-28 | 2a | Branche `migrations-par-nom` partie de `sha-de-branche`. Moteur des migrations par nom écrit (voir « Fait en 2a »), traductions anglaises ajoutées à la main. Scénario `32_migrations_par_nom` vert (43 vérifications) et PHPStan vert. Banc complet pas lancé : rouge attendu jusqu'à 2d. |
| 2026-11-28 | 2b | Installation neuve aux migrations par nom (structure figée 127 gardée : rien n'a changé de structure depuis la 113). `32_migrations_par_nom` et `34_dump_bd` verts. Banc complet : 6 rouges, tous prévus pour 2d (voir « Rouges du banc complet après 2b »). |
| 2026-11-28 | 2c | Pont écrit (entrée 140 provisoire, `IF NOT EXISTS`), `lancer.sh` dépose le `src/` v139, scénario `32_pont` vert avec le vrai vieux moteur ; `32_migrations_par_nom` vert. Points ouverts notés (env de test en 140, garder `dbVersion.json` figé). |
| 2026-11-28 | 2c | Décision de Pierre : après le pont, nettoyage complet de l'ancien système et nouvelle structure figée. Tâche **2e** ajoutée au plan (conditions : pont vérifié sur les deux serveurs, aucune migration en fichier encore). |
| 2026-11-28 | 2d | Scénarios du banc passés aux migrations par nom (voir « Fait en 2d »). Deux références régénérées et relues. Banc complet **vert** (5 min 27 s). |
| 2026-11-28 | 4 | Guides de l'étape 2 : `ReadmeMajAuto.md` (vérifications, migration, arrêt brutal, branche ; sections « Les migrations de la BD », « Le numéro de version », « Le passage aux migrations par nom » à la place de celles sur `dbVersion.json`), `ARCHITECTURE.md`, `CONVENTIONS.md` (sections 7, 8 et 10), `PASSATION.md` (étape 4), `GUIDE-DEVELOPPEUR.md`. **À la fusion** : mettre à jour la règle « `codeVersion` = dernier `noVersion` » dans les notes de travail (elle ne tient plus) et la table « Où on en est » de `PASSATION.md`. |
| 2026-11-28 | 4 | À revoir en fin de chantier : la règle « une seule personne à la fois » de `PASSATION.md` (section « Qui a la main ») existe surtout pour éviter deux numéros de version et des migrations qui se chevauchent, ce que le chantier règle. **Traité le 2026-12-06** : la règle ne vise plus que la publication d'une release (un seul numéro « dernier + 1 » à la fois), déjà écrite ainsi dans `PASSATION.md`, `GUIDE-DEVELOPPEUR.md` et `ReadmeMajAuto.md` ; le travail en parallèle dans des branches est permis. Rien à changer dans les guides. |
| 2026-11-28 | 2 | Essai réel sur l'env de test avec le vrai GitHub (après remise de sa `db version` à 139) : le moteur de l'étape 1 applique le pont (49bc3e1, migration 140, table créée, console « aucune, en attente : 0 ») ; puis un commit vide (e13c975) installé par le **nouveau** moteur, sans migration ni sauvegarde de BD. Ça marche. |
| 2026-11-28 | 2 | Serveur pilote passé en v139 par Pierre (code, GitHub et BD à 139) : condition de la décision 8 remplie. Les étapes 1 et 2 peuvent être fusionnées. |
| 2026-11-28 | 1 et 2 | **Fusion dans `main`** en avance rapide à 19 h 38 (commit `e13c975`, v140), sur demande de Pierre. Notes de travail mises à jour sur la règle des numéros. Reste : installer sur le pilote puis le principal ; mettre à jour la table « Où on en est » de `PASSATION.md` ; retirer la ligne `SetEnv` de l'env de test en fin de chantier. |
| 2026-11-28 | 2 | **Pont installé sur le serveur pilote** : console « code 140, GitHub 140, dernière migration de la BD : aucune, en attente : 0 ». Aucune erreur dans ses journaux (vérifié par Pierre). Reste le serveur principal. |
| 2026-11-28 | 2 | **Pont installé sur le serveur principal** : console « code 140, GitHub 140, dernière migration de la BD : aucune, en attente : 0 ». Le pont est sur les deux serveurs. Restent à voir : ses journaux et le premier changement de garde réel. Le mode debug y était activé : désactivé par Pierre le même soir. |
| 2026-11-28 | 2 | Serveur principal : aucune erreur dans `docker logs sb_php-fpm` depuis 19 h 30 (vérifié par Pierre). Reste à observer le premier changement de garde réel. |
| 2026-12-01 | 2 | Premier changement de garde réel sur le serveur principal après le pont : **bien passé** (confirmé par Pierre). `main` toujours à `e13c975`, aucune migration en fichier : les deux conditions de la tâche 2e sont remplies. |
| 2026-12-01 | 2e | Décision : la nouvelle structure figée s'appelle `depart-migrations-par-nom.sql` (dans `src/commun/`). |
| 2026-12-01 | banc | Le banc était rouge sur `main` depuis le changement de mois : les références contenaient les dates du « mois dernier » (octobre). Correction : `comparerReference()` remplace le premier et le dernier jour du mois dernier par des repères ; vérification ajoutée dans `10_faux_services`. Banc vert. **Fusionné dans `main`** (`a04ec49`, poussé par Pierre ; pas de changement de `codeVersion`, rien à installer). |
| 2026-12-01 | 2e | Nettoyage écrit sur `nettoyage-apres-pont` (mise à jour par-dessus `a04ec49`) : `depart-migrations-par-nom.sql` (tables d'aujourd'hui + `migrations_appliquees`), `DatabaseManager::structureDeDepart()`, constante `FICHIER_DEPART_MIGRATIONS` ; retrait de `dbVersion.json`, `structure-figee-127.sql`, `migrationsappliquees1.sql`, des 10 anciens SQL numérotés, de `NOM_FICHIER_DB_VERSION` et `FICHIER_TABLE_DES_MIGRATIONS` ; première migration en fichier `20261201-1430-retrait-db-version.sql` ; banc : `32_pont.php` et le dépôt du `src/` v139 retirés, `remplacerMigrations()` garde les migrations du dépôt, nouveau test « serveur passé par le pont » ; `codeVersion` 141 (provisoire) ; guides à jour. Vérifié : le moteur v140 n'exige pas `dbVersion.json` dans l'archive. |
| 2026-12-01 | 2e | Branche poussée. Essai réel sur l'env de test avec le vrai GitHub (`.htaccess` ligne 11 passée à `nettoyage-apres-pont`) : avant, `db version` 140 et table des migrations vide ; mise à jour par SSH : commit `fa41a07`, version 141, sauvegarde de la BD, migration `20261201-1430-retrait-db-version.sql` ; après, plus de lignes `db version` ni `date maj version`, la migration inscrite avec la version 141. Journal d'Apache sans erreur PHP de SwitchBoard. Console : « code 141, GitHub 141, dernière migration de la BD : 20261201-1430-retrait-db-version.sql, en attente : 0 », mode de développement au commit `fa41a07`. **Essai réussi.** |
| 2026-12-01 | 3 | Décision : alléger les lignes de version de la console, à faire dans l'étape 3 (voir « Tâche 3 »). |
| 2026-12-01 | 2e | **Fusion dans `main`** en avance rapide vers 17 h 25 (commit `fa41a07`, v141), poussée par Pierre. Reste : installer sur le pilote puis le principal. |
| 2026-12-01 | 2e | **v141 installée sur le serveur pilote** (par la console) : « code 141, GitHub 141, dernière migration de la BD : 20261201-1430-retrait-db-version.sql, en attente : 0 ». Page « Erreurs » de cPanel : seulement des lignes [INFO] (redémarrages de lsphp, page 403.shtml absente), aucune erreur PHP ; aucun fichier `error_log` modifié dans les 2 h suivantes (vérifié par SSH). Reste le principal. |
| 2026-12-01 | 2e | **v141 installée sur le serveur principal** (par la console) : « code 141, GitHub 141, dernière migration de la BD : 20261201-1430-retrait-db-version.sql, en attente : 0 ». Restent : ses journaux (`docker logs sb_php-fpm`) et le prochain changement de garde réel. |
| 2026-12-01 | 2e | Serveur principal : `docker logs --since 1h sb_php-fpm` vide, aucune erreur (vérifié par Pierre). Reste à observer le prochain changement de garde réel. |
| 2026-12-01 | 2e | Principal en v141 : passage du cron de sonnerie de 19 h 40 normal (15 comités traités, 0 échec, aucun changement donc 0 appel à voip.ms). Un vrai changement de garde reste à observer. |
| 2026-12-01 | 2e | **Premier vrai changement de garde en v141** sur le principal, en soirée : 15 comités, 17 appels à voip.ms, 0 échec ; lent (280 s) parce que voip.ms répondait mal (délais dépassés et erreur 522 vus vers 20 h 10 par le rapport des coûts). La tâche 2e est close. |
| 2026-12-01 | hors chantier | v142 (`408dabe`, `gendidcostreport.php --user=` traite un seul comité) fusionnée et installée sur le pilote puis le principal : console « code 142, GitHub 142 ». |
| 2026-12-02 | 3 | Carl averti (par Pierre) : ne publier aucune release GitHub avant la fin de l'étape 3, car une release publiée devient aussitôt ce que les serveurs installent. Un chantier « statistiques » devait passer avant l'étape 3 ; décidé par Pierre le 2026-12-03 : **l'étape 3 se fait d'abord**. |
| 2026-12-04 | hors chantier | v143 (`1fd6547`, rapport des coûts par DID : un crédit n'est jamais un coût) fusionnée et installée sur le pilote et le principal. Rapport de novembre vérifié sur la page admin (compte principal : 11.35 $ au lieu de 181.83 $), puis renvoyé avec `--user=` aux 9 comptes touchés, après un mot d'excuse ; tous reçus. Les LNP restent à faire (voir « Après l'étape 3 »). |
| 2026-12-04 | 3 | Branche `version-par-release` : plus de repli sur `main` quand GitHub ne répond pas sur la release (`d57bcfe`), console allégée (`45c4bae`), guides du flux de publication. Banc vert. |
| 2026-12-04 | 3 | Branche essayée sur l'env de test (console « Version 143 : à jour » + ligne du mode de développement, journal Apache propre). **Fusion dans `main` en v144** (`6d326d0`, 20 h 52), installée sur le pilote puis le principal (premier clic du principal à 21 h 00 : refusé par le verrou de la sonnerie, rien changé ; second clic réussi ; `docker logs` vide). **Première release publiée, `v144`** (21 h 09, tag sur `6d326d0`) : les deux consoles restent « Version 144 : à jour ». |
| 2026-12-04 | 3 | Garde-fou (branche `garde-fou-version`) : la mise à jour ne fait plus jamais reculer un serveur (bannière, moteur, console). Demandé par Pierre avant d'avertir Carl. |
| 2026-12-04 | 3 | **Premier vrai essai du flux par release** : garde-fou fusionné dans `main` (`b11ed82`), puis `main` monté à 145 (`f123a25`) sans release : aucune bannière sur les 2 serveurs (ils suivent bien la release). Release `v145` publiée à 21 h 39, installée sur le pilote et le principal (« Version 145 : à jour », `docker logs` vide). |
