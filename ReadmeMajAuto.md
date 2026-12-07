Mise à Jour Automatique

Initial : 2025-10-02

modifié : 2026-12-06 (compte autorisé pour `miseajour.php`)

# <span id="anchor"></span>Introduction :

La mise à jour automatique est faite pour être exécutée par le technicien responsable de l’installation et de l’opération du système Switchboard qu’il a lui-même installé sur un serveur (web, vps, hébergeur...etc…) dédié à divers usages technologiques requis et utilisés par une instance de service des AA tels une région, un district...etc...

Elle facilite les mises à jour de l’application dans le sens qu’elle détecte automatiquement si une mise à jour est disponible sur github et offre à l’utilisateur possédant les privilèges d’administrateur dans une installation de Switchboard, d’effectuer cette mise à jour en cliquant sur un bouton!

# <span id="anchor-1"></span>Principe :

Lorsque l’application est utilisée par un utilisateur admin et que celui-ci va dans la « console d’administration », un message indiquant la disponibilité d’une mise à jour s’affiche et un bouton apparaît permettant de lancer la mise à jour en cliquant dessus.

# <span id="anchor-2"></span>Détails fonctionnels:

Voici le travail effectué par l’outil de mise à jour automatique :

<span id="anchor-3"></span>Accède au GitHub du projet et obtient la version du code de la **dernière release publiée** (`src/updatejson/codeVersion.json` de son commit) ; tant qu'aucune release n'est publiée, celle de la branche `main`. Voir « Les releases » et la note 1. Un jeton GitHub est facultatif (le dépôt est public) ; s'il est configuré et que GitHub le refuse (révoqué, expiré), la demande est refaite sans lui et la console le dit.

<span id="anchor-4"></span>Obtient la version serveur du code (\<dossier d'installation SB\>/src/updatejson/codeVersion.json).

<span id="anchor-5"></span>Compare la version du code obtenue du Github avec la version serveur du code :  
Si celle de GitHub est plus grande (jamais pour une plus petite : la mise à jour ne fait pas reculer un serveur)

<span id="anchor-6"></span>Affiche le message "mise à jour disponible" et rend disponible un bouton permettant de lancer la mise à jour

Lorsqu'une réponse positive a été reçue de l'utilisateur, la classe `MiseAJour` (`src/modules/systeme/MiseAJour.php`) fait le travail.

**La règle : une panne à n'importe quel point avant le point 7, même un arrêt brutal du processus, laisse l'ancien code qui tourne, et on peut relancer.** Tout ce qui peut échouer est donc fait et vérifié dans `download/` avant de toucher à l'installation.

1. **Vérifier.** PHP 8.3 minimum, extensions, droits d'écriture sur la racine, `src/`, `download/`, `backups/` et `config/locks/`, espace disque (`disk_free_space()` ignore les quotas de cPanel : les échecs d'écriture sont attrapés plus loin). `src/`, `download/` et `backups/` doivent être sur le même disque. Les restes d'un essai précédent sont vidés de `download/`.
2. **Télécharger, extraire dans `download/` et tout vérifier.** Le code neuf, `codeVersion.json`, les migrations de `updatejson/migrations/` (voir « Les migrations de la BD » : le dossier existe, chaque `.sql` est bien nommé, aucune migration déjà appliquée n'a été modifiée) et le zip de dépendances. Si ce zip a changé ou si `vendor/autoload.php` est absent, il est extrait ici aussi, pour qu'une archive corrompue arrête tout avant la migration. Les tailles des fichiers extraits sont comparées à celles de l'archive.
3. **Sauvegarder la BD** dans `backups/<date>/BD.sql`, s'il y a du SQL à exécuter (voir « Sauvegardes »). Sauvegarde impossible : arrêt, rien n'a changé.
4. **Prendre le verrou du cron de sonnerie**, jusqu'à la fin du point 7. Occupé : arrêt, rien n'a changé, on réessaie dans quelques minutes. Un cron qui tombe pendant la mise à jour saute son passage, sans signal d'échec.
5. **Appliquer les migrations en attente, une à la fois**, avec le SQL de l'archive et dans l'ordre des noms. Chacune est inscrite dans la table `migrations_appliquees` dès qu'elle a réussi. À l'échec, le message nomme la migration qui a échoué : elle n'est pas inscrite, celles d'avant le restent.
6. **Remplacer `vendor/`** si le point 2 l'a extrait, par renommage. L'ancien va dans `backups/<date>/vendor`, et revient si ça échoue.
7. **Remplacer `src/`** par renommage. L'ancien va dans `backups/<date>/src`, et revient si le nouveau ne peut pas être mis en place.
8. **Faire le ménage des sauvegardes**, seulement après une réussite : voir « Sauvegardes » plus bas. Un échec de ce ménage ne fait qu'un message.
9. **Afficher un message simple et s'arrêter**, sans rien inclure du nouveau `src/` : l'ancien code est encore en mémoire. La console offre un lien de retour.

Une panne après le point 5 laisse une BD en avance sur le code, ce qui est sans danger : une migration reste compatible avec l'ancien code (`CONVENTIONS.md`, section 7). Il suffit de relancer : seules les migrations pas encore inscrites sont rejouées.

**Arrêt brutal :** certains serveurs web tuent une requête PHP quand le navigateur se ferme, malgré `ignore_user_abort()`. La relance reste possible, avec deux limites. Une instruction déjà reçue par le serveur de BD va au bout même si PHP est tué : la migration est alors faite, en tout ou en partie, sans être inscrite, et la relance s'arrête sur une erreur du genre « Table already exists » ; il faut vérifier le schéma, défaire ce que la migration a déjà fait (une migration ne fait que des ajouts : retirer la table ou la colonne ajoutée) et relancer. Et si l'arrêt tombe entre les deux renommages de `src/`, une fraction de seconde, `src/` manque : voir plus bas la commande de secours. Quand c'est possible, préférez donc la mise à jour par SSH.

**Données :** les journaux (`logs/`) et le cache des agendas (`calendarcache/`) sont à la racine de l'installation, hors de `src/` : une mise à jour n'y touche pas. Le code crée ces dossiers et leur `.htaccess` à sa première écriture. Un journal impossible à ouvrir n'arrête jamais un cron : il n'est pas écrit, et la cause va dans le journal d'erreurs de PHP. Au-delà de 5 Mo, un journal passe en `…log.old.txt` à son ouverture, en écrasant l'ancien.

# Sauvegardes:

Une mise à jour laisse un dossier `backups/<date>/` qui contient `src/`, plus `BD.sql` s'il y avait du SQL à exécuter, plus `vendor/` si les dépendances ont changé. `src/utils/jobBackup.php` fait une sauvegarde complète : toute la racine et un `BD.sql` neuf, sans `logs/`, `calendarcache/`, `download/` ni un `BD.sql` oublié à la racine.

Le `BD.sql` est écrit par `DumpBD` (`src/modules/donnees/`, depuis la v138 ; avant, par la bibliothèque `ifsnop/mysqldump-php`) : les tables, leur création et leurs lignes, lues dans une seule transaction. Il se relit avec `jobRestore.php --avec-bd`, ou à la main avec le client de la BD (`mariadb <base> < BD.sql`). Une vue, une séquence ou un déclencheur arrête la sauvegarde, et donc une mise à jour qui a du SQL à exécuter : SwitchBoard n'en crée pas, et la copie les perdrait. Au retour arrière, `restoreDatabase()` envoie le fichier entier en une seule requête : il doit rester sous `max_allowed_packet` du serveur de BD (16 Mo par défaut avec MariaDB), sinon il se relit avec le client de la BD.

Après une mise à jour réussie, **les 5 dossiers les plus récents qui contiennent un `src/` sont gardés**. Les plus vieux partent, comme les dossiers sans `src/` : ce sont des essais ratés. Une mise à jour ratée n'efface rien. Seuls les dossiers dont le nom commence par une date sont regardés : un dossier nommé autrement, posé à la main, reste.

# Retour arrière:

`php src/utils/jobRestore.php`, à partir de la racine d'installation, remet le code de la sauvegarde la plus récente qui contient un `src/`, ou de celle qu'on lui nomme :

    php src/utils/jobRestore.php 2026-11-06a

Il remet `src/`, et `vendor/` s'il est dans la sauvegarde, sans toucher à la BD : ça marche parce qu'une migration reste compatible avec l'ancien code. Une sauvegarde sans `vendor/` dont le zip de dépendances (`src/precompileddependencies*.zip`) n'est pas celui du code en place reçoit le `vendor/` de son zip : le code d'avant la v138 a besoin d'`ifsnop/mysqldump-php`, retiré en v138. `config/` n'est jamais restauré. Le code remplacé est gardé dans un nouveau dossier de `backups/`, donc sans argument, un second retour arrière revient à la version qu'on vient de quitter. La sauvegarde choisie est copiée, pas déplacée : elle reste entière.

Le script tourne en ligne de commande seulement, et il refuse les mêmes cas que `src/miseajour.php` (root, autre compte que celui de `src/`, PHP trop ancien). Il prend les mêmes verrous qu'une mise à jour : si le cron de sonnerie tourne, il s'arrête sans rien changer, et on réessaie dans quelques minutes.

**La BD seulement sur demande**, avec `--avec-bd`, s'il y a un `BD.sql` complet :

    php src/utils/jobRestore.php 2026-11-06a --avec-bd

La BD redevient celle de la sauvegarde, et les tables créées depuis disparaissent : ce qui s'y est passé depuis est perdu. La BD d'avant ce retour arrière est gardée, en `BD.sql`, dans le nouveau dossier. Avec `--avec-bd`, le script sait aussi relire une sauvegarde dont le code date d'avant la v130 ou de la v130 à la v133 (le banc le vérifie).

Le `BD.sql` doit avoir la date du dossier, à un jour près : sa ligne `-- Date:` est lue et affichée, et sans cette date le script refuse, avant d'avoir touché à quoi que ce soit. Les sauvegardes faites par l'ancienne mise à jour peuvent contenir un `BD.sql` bien plus vieux qu'elles. Pour le restaurer quand même, ajoutez `--bd-ancienne`.

**Commande de secours, quand `src/` est cassé ou absent :** le même script se lance depuis une sauvegarde, avec les mêmes arguments.

    php backups/2026-11-06a/src/utils/jobRestore.php 2026-11-06a

Une sauvegarde faite avant cette version contient l'ancien `jobRestore.php`, qui recopie tout le dossier à la racine, `BD.sql` compris : ne le lancez pas. Dans ce cas, écartez le `src/` cassé s'il existe, et remettez le dossier à la main :

    mv src src.casse
    mv backups/2026-11-06a/src src

Le `jobRestore.php` d'une sauvegarde d'avant la v138 ne refait pas `vendor/`, la remise à la main non plus. Si le code remis date d'avant la v138 et que la sauvegarde n'avait pas de `vendor/`, remettez ensuite les dépendances de son zip, à la racine :

    mv vendor vendor.remplace
    unzip -q src/precompileddependencies*.zip

Le serveur web peut garder l'ancien code en mémoire quelques secondes : voir la remarque sur `opcache_reset()` ci-dessous.

# Mise à jour par SSH:

`php src/miseajour.php` fait le même travail que le bouton de la console, à partir de la racine d'installation. Ce script refuse de tourner par le web, même avec la clé de cron, sous root, et sous tout compte autre que le propriétaire de `src/` (le nouveau `src/` appartiendrait sinon à quelqu'un d'autre, et les crons et le portail ne pourraient plus y écrire) : sous Docker, `docker exec` entre en root par défaut, il faut donc passer par `docker exec -u www-data <conteneur php> php <chemin>/src/miseajour.php`.

Sur cPanel, le `php` par défaut peut être trop ancien : appelez le bon, p. ex. `/opt/cpanel/ea-php84/root/usr/bin/php src/miseajour.php`.

Par SSH, `opcache_reset()` n'atteint pas le cache du serveur web : celui-ci revoit les fichiers seul après quelques secondes, sauf si `opcache.validate_timestamps` est à 0. Dans ce cas, il faut redémarrer PHP après la mise à jour.

# Tester une branche (serveur de test seulement):

La variable d'environnement `SB_UPDATE_BRANCH` fait suivre une branche de développement au lieu de la release ou de `main`. **Jamais en production.**

- Pour le bouton de la console, sous Apache : une ligne `SetEnv SB_UPDATE_BRANCH nom-de-branche` dans le `.htaccess` de l'installation (il faut `AllowOverride` pour ce dossier). Par SSH : `sudo -u www-data env SB_UPDATE_BRANCH=nom-de-branche php src/miseajour.php` (`env`, parce que `sudo` efface l'environnement).
- La mise à jour demande à GitHub le dernier commit de la branche et compare ce **commit**, pas le numéro de version : chaque push s'installe, sans monter `codeVersion.json`. L'archive téléchargée doit être celle de ce commit, comme pour une release.
- Le commit installé est noté dans `src/updatejson/commitInstalle.txt`, écrit par la mise à jour et jamais suivi par Git. Une mise à jour ordinaire le fait disparaître avec l'ancien `src/`.
- La console affiche une ligne « Mode de développement » avec la branche et le commit (le commit installé et celui de la branche, s'ils diffèrent) : si elle apparaît, la ligne `SetEnv` est encore là.
- Ce mode suit la branche et non les releases : pour essayer le chemin des releases, retirer d'abord la ligne `SetEnv`.
- Si GitHub ne donne pas le commit (branche inconnue, GitHub injoignable), la mise à jour retombe sur le nom de la branche et la comparaison des numéros.
- Une migration de la branche s'applique comme les autres. Pour rejouer une migration qu'on corrige pendant l'essai : défaire ce qu'elle a fait, puis retirer sa ligne de la table `migrations_appliquees` ; sinon la mise à jour refuse le fichier modifié.
- À la fin de l'essai, retirer la ligne `SetEnv`.

# <span id="anchor-12"></span>Les migrations de la BD:

Chaque changement de structure de la BD est un fichier `.sql` de `src/updatejson/migrations/`, nommé
`AAAAMMJJ-HHMM-description.sql` (les règles d'écriture sont dans `CONVENTIONS.md`, section 7). La table `migrations_appliquees`
de la BD retient chaque migration appliquée : son nom, l'empreinte SHA-256 de son contenu, la version du code qui l'a appliquée
et la date.

- La mise à jour applique, **dans l'ordre des noms**, chaque fichier absent de la table, même s'il est plus ancien qu'un
  fichier déjà appliqué (la migration d'une branche fusionnée après une autre). Il n'y a plus de compteur partagé :
  deux développeurs qui ajoutent chacun une migration ne se marchent pas dessus.
- La mise à jour refuse, sans rien toucher, un fichier de migration dont l'empreinte a changé depuis son application.
- Un `.sql` mal nommé, ou un dossier `migrations/` absent de l'archive, arrête aussi la mise à jour avant tout
  changement. Le dossier existe toujours dans le dépôt, gardé par son `README.md`.
- Une BD qui a des migrations que le code ne connaît pas (après un retour arrière du code) donne un **avertissement**,
  jamais un blocage.
- La console d'administration n'en parle que s'il y a un écart : migrations en attente, inconnues du code, modifiées
  ou illisibles, avec leurs noms. Dans le cas normal, elle n'affiche qu'une ligne : « Version N : à jour ».

**Installation neuve :** la BD part du point de départ des migrations (`src/commun/depart-migrations-par-nom.sql`, toutes
les tables, dont `migrations_appliquees`), puis reçoit toutes les migrations de `migrations/`, inscrites avec la version
du code installé.

# Le numéro de version:

Seul `src/updatejson/codeVersion.json` porte un numéro : celui du code. Il se donne **au moment de publier une
release** (voir « Publier une release »), jamais dans une branche. Une release peut donc réunir plusieurs branches fusionnées.
La BD n'a plus de numéro : son état se lit dans la table `migrations_appliquees`. La bannière de la console compare le numéro du
code installé à celui de la dernière release (en mode `SB_UPDATE_BRANCH`, le commit : voir plus haut).

# Les releases:

Les serveurs suivent la **dernière release publiée** du dépôt public. Tant qu'aucune n'est publiée, ils suivent la
branche `main` (`BRANCHE_POUR_MAJ`) : ce repli est voulu, il sert surtout à un fork qui démarre sans release. Dès qu'une
release existe, il ne joue plus.

- **Fusionner dans `main` ne change rien pour les serveurs** dès qu'une release existe. C'est la publication d'une
  release qui fait apparaître la bannière, **sur tous les serveurs en même temps** : n'importe quel admin peut cliquer. Ne publier que si l'on est prêt à l'installer.
- Un **brouillon** (« Save draft ») ou une **pré-release** (« Set as a pre-release ») ne déclenche rien : GitHub ne les
  donne pas comme dernière release. Utile pour préparer une release sans risque.
- La release désigne un commit, par son tag (simple ou annoté). L'archive téléchargée doit être celle de ce commit,
  sinon la mise à jour la refuse sans rien toucher.
- **Si GitHub ne peut pas dire quelle est la dernière release** (panne, limite de requêtes, tag illisible) : aucune
  bannière, et la mise à jour s'arrête avant tout changement. Elle ne retombe **jamais** sur `main`, qui peut contenir du
  code fusionné mais pas encore publié. On réessaie plus tard. Seule une réponse « aucune release » de GitHub (404)
  permet le repli sur `main`.

**Publier une release** (une seule personne à la fois, prévenir les autres sur Signal) :

1. Le banc est vert sur `main` à jour, et la version a été essayée sur un serveur de test.
2. Monter le numéro dans `src/updatejson/codeVersion.json` (dernier + 1), commiter, pousser.
3. Publier la release **sur ce commit, avant toute autre fusion** : sur GitHub, « Releases », « Draft a new release »,
   tag `v<numéro>` créé sur `main`, titre, courte description, « Publish release ». Ou en ligne de commande :
   `gh release create v<numéro> --target main --title "v<numéro>" --notes "Ce qui change"`.
4. Pas pendant une minute 0 : le cron de sonnerie bloque la mise à jour.

**Une release mauvaise** : on ne la retire pas, on en publie une plus récente qui corrige. **Ne pas supprimer une
release publiée** : la précédente redeviendrait la dernière. La mise à jour n'avance que vers un numéro plus grand
(depuis la v145) : la console n'offre alors rien et affiche « version publiée : N, plus ancienne », et `miseajour.php`
refuse sans rien toucher. Un retour arrière voulu passe par `jobRestore.php` (« Retour arrière »).

# Faire suivre son propre dépôt (fork):

Par défaut, un fork se met à jour depuis **le dépôt d'origine** et remplacerait son code par celui d'origine. Pour suivre
son propre dépôt :

- Changer `OWNER_REPOSITORY` et `REPOSITORY_NAME` dans `src/commun/lesconstantes.php`. Dépôt privé : ajouter aussi
  `$githubtoken` (`config/config.php`).
- Sans release dans son dépôt, le fork suit sa branche `main` (le repli, voir « Les releases »). Dès qu'il publie une release,
  il suit les releases : c'est alors son propre développement, et il est responsable de ce qu'il publie
  (`GUIDE-DEVELOPPEUR.md`, étape 10, « Publier la release »).

# Les serveurs d'avant la v140:

Jusqu'à la v139, la BD avait un compteur (`db version`) et chaque version ajoutait une entrée à `dbVersion.json`. La v140
(version « pont ») a créé la table `migrations_appliquees` et installé le moteur actuel ; la v141 a retiré l'ancien système
(`archives/CHANTIER-VERSIONS-2026-12.md`).

Conséquences :

- **Un serveur doit être en v140 au moins** avant de recevoir une version plus récente : un serveur plus ancien n'a ni
  la table `migrations_appliquees` ni le moteur qui la lit, et sa mise à jour s'arrête. Il faut alors l'amener en v140
  à la main (le commit `e13c975` du dépôt).
- **Le retour arrière du code seul vers une version d'avant la v140 n'est plus possible** : l'ancien code a besoin de
  la ligne `db version`, qui n'existe plus. Le retour arrière avec la BD (`jobRestore.php --avec-bd`) reste possible.

## <span id="anchor-17"></span>Notes :

1 : la branche de repli est la constante `BRANCHE_POUR_MAJ` (`main`) de \<dossier d’installation\>/src/commun/lesconstantes.php (voir « Les releases »).  
2 : le numéro de version (`codeVersion.json`) est complètement indépendant du nom de la branche sur github!
