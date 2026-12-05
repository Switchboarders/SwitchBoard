# Guide du développeur : ajouter une fonctionnalité à SwitchBoard

> **Statut : en vigueur** (Chantier Versions : SHA de branche et migrations par nom en v140 et v141, version par
> release en v144). Le passage aux releases se fait à la publication de la première ; d'ici là, les serveurs suivent
> encore `main`. En cas de doute, `PASSATION.md`, `CONVENTIONS.md` et `ReadmeMajAuto.md` font foi.

## L'idée en trois phrases

1. On travaille toujours dans une **branche à soi**, jamais directement dans `main`.
2. Une branche ne touche **jamais** aux numéros de version : le numéro officiel est donné à la fusion, par une seule
   personne à la fois.
3. Le téléphone de garde ne doit jamais être cassé. Au moindre doute sur la sonnerie, la mise à jour, voip.ms ou les
   droits d'accès : on s'arrête et on demande.

## Les étapes, dans l'ordre

### 1. Partir d'un `main` à jour
```bash
git switch main && git pull && git switch -c nom-court
```
Le nom décrit le sujet (`champ-delai`, `correctif-affichage`). Une branche = **un seul sujet**, et elle reste courte
(quelques jours). Plus elle vit longtemps, plus la fusion devient pénible.

### 2. Écrire le code
- Même façon de faire que le reste du code. Pas de rustine sur du vieux code : on réécrit proprement.
- **Un test par bogue corrigé.**
- Aucun secret dans le code, les journaux ou les messages. Numéros de téléphone masqués. Aucun nom de famille, adresse ni nom
  de serveur réel dans un guide suivi par git (les prénoms des mainteneurs sont permis).
- On ne touche pas à la liste « Ne bougent jamais » de `CONVENTIONS.md` (section 8).
- **On ne touche pas** à `codeVersion.json`.

### 3. S'il faut changer la base de données
- On ajoute **un fichier** dans `src/updatejson/migrations/`, nommé `AAAAMMJJ-HHMM-description.sql`
  (par exemple `20261127-1030-champ-delai.sql`).
- On ne modifie **jamais** un fichier de migration déjà fusionné : on en crée un nouveau.
- La migration doit rester valide même si une autre migration, écrite par quelqu'un d'autre, s'applique avant ou
  après la sienne.
- Une instruction SQL par fichier, ajouts seulement, tout `NOT NULL` avec un `DEFAULT` (`CONVENTIONS.md`, section 7).

### 4. Lancer le banc d'essai
```bash
SwitchBoard/tests/banc/lancer.sh
```
Docker est requis, compter environ 5 minutes. **Il doit être vert** avant toute fusion.

### 5. Pousser la branche
```bash
git push -u origin nom-court
```
Les serveurs de production ne voient rien : ils suivent la dernière release publiée.

### 6. Essayer dans l'env de test avec la mise à jour automatique
Une seule fois, dans le `.htaccess` de l'env de test : `SetEnv SB_UPDATE_BRANCH nom-court`.
Ensuite, à chaque `git push` :
1. Recharger le portail. La bannière apparaît toute seule dès que la branche a un nouveau commit.
2. Cliquer sur « Oui, mettre à jour ».
3. Vérifier à la main ce qu'on a changé.

Avec une migration SQL : faire d'abord une **copie de la base de test**. Une migration appliquée ne se défait pas toute
seule, et la mise à jour refuse un fichier de migration modifié après son application. Pour réessayer une migration
corrigée : restaurer la copie, ou défaire à la main ce qu'elle a fait et retirer sa ligne de la table
`migrations_appliquees`.

Une fois l'essai terminé : **retirer la ligne `SetEnv`**. Elle ne doit jamais rester, sinon le portail suit encore la
branche.

### 7. Se mettre à jour sur `main` avant de fusionner
Pendant ce temps, d'autres ont peut-être fusionné. Dans sa branche :
```bash
git fetch origin && git merge origin/main
```
On règle les conflits dans sa branche, puis on **reteste** (étapes 4 et 6) avec le code des autres dedans. C'est
l'étape qu'on oublie le plus, et la plus utile. Avec une migration : on recrée la base de test à l'état de `main`
avant de tester.

### 8. Relire le diff
```bash
git diff origin/main
```
On relit tout ce qui sera fusionné : rien de trop, aucun secret, aucun fichier qui n'a rien à faire là.

### 9. Fusionner dans `main`
**Seulement à la demande de Pierre.** Une fusion dans `main` n'est jamais faite par réflexe.
Une fusion dans `main` ne déclenche pas la bannière chez les serveurs : seule la publication d'une release le fait.
Tant qu'aucune release n'est publiée, une fusion fait encore apparaître la bannière : pas de fusion pendant une minute 0
(le cron de sonnerie bloque la mise à jour).

### 10. Donner le numéro officiel et installer
Une seule personne, à tour de rôle, sur un `main` à jour :
- elle écrit le numéro de version (dernier numéro + 1) dans `codeVersion.json`, et nulle part ailleurs, puis commite et pousse ;
- elle publie la release sur ce commit, avant toute autre fusion (`ReadmeMajAuto.md`, « Les releases »), pas pendant une minute 0 ;
- une release mauvaise ne se retire jamais : on en publie une plus récente ;
- l'installation se fait d'abord sur le **serveur pilote**, puis sur le serveur principal.

## Les règles d'or

- **Jamais** de commit ni de push sans que la personne responsable de la branche l'ait décidé.
- **Jamais** de poussée forcée sur `main` : elle est refusée par le dépôt.
- Une branche, un sujet, quelques jours.
- Une branche ne touche pas aux numéros de version.
- Banc vert avant toute fusion.
- En cas de doute sur le téléphone de garde : on s'arrête et on demande.

## Ce qui change par rapport à aujourd'hui

| Sujet | Avant le chantier (jusqu'à la v139) | Depuis le chantier |
|---|---|---|
| Numéro de version | Monté dans chaque branche (`codeVersion.json` et `dbVersion.json` ensemble) | Donné une seule fois, à la publication de la release (`codeVersion.json` seulement) |
| Test par le bouton du portail | Il faut un numéro plus haut sur la branche | La bannière suit l'empreinte du commit (SHA) |
| Migration SQL | Entrée numérotée dans `dbVersion.json` | Fichier daté, suivi dans une table de la base |
| Bannière chez les serveurs | À chaque fusion dans `main` | À chaque release publiée |
