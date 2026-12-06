# Guide du développeur : modifier SwitchBoard

> **Statut : en vigueur** (depuis la v145, le 2026-12-04 : les serveurs suivent la dernière **release** publiée).
> En cas de doute, `PASSATION.md`, `CONVENTIONS.md` et `ReadmeMajAuto.md` font foi.

## Avant de commencer

- **Prévenir les autres sur Signal** : sur quoi on travaille. Deux personnes sur les mêmes fichiers, c'est une fusion
  pénible assurée.
- **Avec Claude** (ou un autre assistant) : lui demander, au début de chaque séance, de lire ce guide, `PASSATION.md` et
  `CONVENTIONS.md`. Il ne les lit pas tout seul.

## Les environnements

Deux dossiers sur son poste, chacun son rôle :

| Dossier | Ce que c'est | Ce qu'on y fait |
|---|---|---|
| **Env de dev** | Le clone git du dépôt. Pas de `config.php` : le portail n'y tourne pas | Écrire le code, lancer le banc, commiter, pousser |
| **Env de test** | Une installation servie par le serveur web (Apache ou Docker), avec sa propre base | Voir le portail tourner ; il reçoit le code **par la mise à jour automatique**, comme un vrai serveur |

**Un seul dossier qui sert aux deux** (le clone servi directement par le serveur web) : possible, mais **ne jamais y
cliquer « mettre à jour »** ni y lancer `miseajour.php`. La mise à jour déplace `src/` dans `backups/` et met l'archive
de GitHub à sa place : le travail non commité quitte le dossier de git, et les vieilles sauvegardes finissent effacées.
Dans ce cas, l'étape 6 se fait en regardant son propre code tourner, sans la mise à jour, et une migration s'applique à
la main sur sa base. Deux dossiers restent plus sûrs : ils essaient aussi la mise à jour elle-même.

### Monter son env de test

Le détail de l'installation est dans `README.md` (« Installer »). Pour un env de test, on suit ces étapes avec quelques
différences :

1. **Le clone git reste à part.** Les étapes 1 et 4 du README le disent déjà : on prend le code dans un dossier de travail, puis on
   envoie le contenu de `SwitchBoard/` dans le dossier servi par le serveur web. Ce dossier servi n'est **pas** un dépôt git :
   la mise à jour y remplace `src/`.
2. **Une base à soi**, avec son propre utilisateur. Une base vide suffit : les tables se créent à la première visite du portail
   (README, étape 3).
3. **`config/config.php`** copié de `configempty.php`, avec une clé de chiffrement (`$appencryptionkey`) : à garder avec la base,
   sans elle les secrets chiffrés sont perdus.
4. **HTTPS obligatoire** : sur son poste, `https://localhost` suffit.
5. **Apache : `AllowOverride All`** pour ce dossier, sinon la ligne `SetEnv SB_UPDATE_BRANCH` du `.htaccess` est ignorée (voir
   l'étape 6 plus bas).
6. **Aucun cron**, même si la console propose de les ajouter (README, étape 6) : l'env de test ne doit rien faire tout seul. Si la
   base vient d'une copie d'un vrai serveur, elle contient de vrais identifiants voip.ms : un cron lancé par erreur toucherait le vrai
   groupe de sonnerie.
7. **Le courriel de test** n'est pas obligatoire. Sans relais, les erreurs ne partent pas par courriel : on les lit dans `logs/`.

Une fois monté : ouvrir le portail, créer le compte administrateur, puis suivre l'étape 6 (`SetEnv`, push, « mettre à jour »).

## Le chemin d'une modification

```mermaid
flowchart TD
    A["1 à 3. Env de dev : branche nom-court<br/>code, test, migration datée<br/>jamais codeVersion.json"]
    B["4. Banc d'essai<br/>doit être vert"]
    C["5. GitHub : la branche<br/>git push"]
    D["6. Env de test<br/>SetEnv SB_UPDATE_BRANCH nom-court<br/>bouton « mettre à jour » à chaque push"]
    E["7. Se mettre à jour sur main<br/>git merge origin/main, retester"]
    F["8. Relire le diff<br/>git diff origin/main"]
    G["9. Fusion dans main<br/>décidée par un mainteneur<br/>les serveurs ne voient rien"]
    H["10. Sur main : codeVersion.json + 1<br/>commit, push"]
    I["10. Release vN publiée sur ce commit<br/>la bannière apparaît sur TOUS les serveurs"]
    J["11. Serveur pilote<br/>clic « mettre à jour »"]
    K["11. Serveur principal<br/>clic « mettre à jour »<br/>surveiller le prochain changement de garde"]
    M["11. PASSATION.md à jour<br/>branche supprimée"]
    A --> B --> C --> D
    D -- "un problème" --> A
    D -- "ça marche" --> E --> F --> G --> H --> I --> J --> K --> M
    classDef poste fill:#e8f1fb,stroke:#2e6da4
    classDef github fill:#eef7ee,stroke:#3c8d3c
    classDef serveurs fill:#fdecea,stroke:#c0392b,stroke-width:2px
    class A,B,D,F poste
    class C,E,G,H,M github
    class I,J,K serveurs
```

Les numéros sont ceux des étapes décrites plus bas. En bleu : sur son poste, personne d'autre ne voit rien. En vert : sur GitHub, visible des autres développeurs, sans
effet sur les serveurs. **En rouge : ce qui touche les vrais serveurs.** La publication de la release (10) est le seul
geste qui fait apparaître la bannière, et n'importe quel admin peut alors cliquer.

## L'idée en trois phrases

1. On travaille toujours dans une **branche à soi**, jamais directement dans `main`.
2. Une branche ne touche **jamais** au numéro de version : il est donné au moment de publier la release, par une seule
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
- Une phrase nouvelle ou retouchée à l'écran : sa traduction anglaise s'ajoute à la main dans
  `src/languages/locale/en_US/LC_MESSAGES/switchboard.po`, puis `msgfmt --check -o switchboard.mo switchboard.po`.
  On ne lance pas `updatelangscript.sh` pour l'instant (`CONVENTIONS.md`, section 11).

### 3. S'il faut changer la base de données
- On ajoute **un fichier** dans `src/updatejson/migrations/`, nommé `AAAAMMJJ-HHMM-description.sql`
  (par exemple `20261127-1030-champ-delai.sql`). La date et l'heure viennent de l'horloge au moment de créer le
  fichier (`date +%Y%m%d-%H%M`), jamais d'une valeur devinée.
- **Le nom est le rang du fichier** : les migrations s'appliquent dans l'ordre alphabétique des noms, pas dans l'ordre
  des envois. Plusieurs migrations d'une même branche s'appliquent donc dans l'ordre où on les a créées. Une migration qui
  dépend d'une autre porte un nom plus tardif que la sienne.
- On ne modifie **jamais** un fichier de migration déjà fusionné : on en crée un nouveau.
- La migration doit rester valide même si une autre migration, écrite par quelqu'un d'autre, s'applique avant ou
  après la sienne : l'ordre est sûr à l'intérieur de sa propre suite, mais seulement approximatif entre développeurs
  (leurs horloges ne sont pas synchronisées).
- Une instruction SQL par fichier, ajouts seulement, tout `NOT NULL` avec un `DEFAULT` (`CONVENTIONS.md`, section 7).

### 4. Lancer le banc d'essai
```bash
SwitchBoard/tests/banc/lancer.sh
```
Docker est requis, compter environ 6 minutes. Si la modification contient du SQL, ajouter `--mariadb 10.11` (la version
du serveur pilote). **Il doit être vert** avant toute fusion. On lit son résultat avant de
commiter.

### 5. Pousser la branche
```bash
git push -u origin nom-court
```
À faire tôt et souvent : une branche qui n'existe que sur son poste disparaît avec lui, et personne ne peut la
reprendre. Les serveurs ne voient rien : ils suivent la dernière release publiée.

### 6. Essayer dans l'env de test avec la mise à jour automatique
On ajoute une ligne dans le `.htaccess` de l'env de test : `SetEnv SB_UPDATE_BRANCH nom-court` (le nom de sa branche). Elle
reste en place d'un push à l'autre, jusqu'à la fin de l'essai (voir plus bas). Ensuite, à chaque `git push` :
1. Recharger la console d'administration. La bannière apparaît dès que la branche a un nouveau commit ; une ligne
   « Mode de développement » rappelle que la ligne `SetEnv` est là.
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
**Sur décision d'un mainteneur** (Pierre ou Carl), jamais par réflexe.
```bash
git switch main && git pull && git merge --ff-only nom-court && git push origin main
```
(Si `--ff-only` refuse, c'est que `main` a bougé : revenir à l'étape 7.) La fusion ne déclenche rien chez les serveurs.
Plusieurs branches peuvent être fusionnées avant une même release.

### 10. Publier la release
Une seule personne à la fois, **après l'avoir annoncé sur Signal**, sur un `main` à jour. Avant de commencer : le banc
est vert sur ce `main`, et la version a été essayée dans l'env de test (`ReadmeMajAuto.md`).
1. Monter le numéro dans `src/updatejson/codeVersion.json` (dernier + 1), et nulle part ailleurs ; commiter, pousser.
2. Publier la release **sur ce commit, avant toute autre fusion**, pas pendant une minute 0 (le cron de sonnerie
   bloque la mise à jour) :
   ```bash
   gh release create vN --target main --title "vN" --notes "Ce qui change, en une phrase"
   ```
   Ou sur GitHub : « Releases », « Draft a new release », tag `vN`, « Publish release ».
3. La bannière apparaît sur **tous** les serveurs. Un brouillon ou une pré-release ne déclenche rien.

### 11. Installer, puis faire le ménage
- Le **serveur pilote** d'abord, puis le serveur principal : clic « mettre à jour » dans la console (pas pendant une
  minute 0), puis « Version N : à jour » doit s'afficher. Regarder les journaux d'erreurs.
- Sur le principal, surveiller le prochain changement de garde.
- Mettre à jour `PASSATION.md` (« Où on en est », le tableau des versions).
- Supprimer la branche fusionnée : `git branch -d nom-court && git push origin --delete nom-court`.

## En urgence

Un problème en production qui ne peut pas attendre :
- **Revenir en arrière** (le plus rapide) : sur le serveur, `php src/utils/jobRestore.php` remet le code d'avant la
  dernière mise à jour ; `--avec-bd` remet aussi la base (`ReadmeMajAuto.md`, « Retour arrière »).
- **Livrer une correction** : la même voie que d'habitude, en raccourci : branche, correction, banc vert, fusion,
  numéro + 1, release (étapes 1, 2, 4, 9 et 10). Compter 15 minutes, banc compris.
- **Ce qui ne marche pas** :
  - fusionner dans `main` et attendre la bannière : rien n'arrive sans release ;
  - lancer `miseajour.php` : il installe la dernière release, pas `main` ;
  - corriger les fichiers directement sur le serveur : la prochaine mise à jour efface la correction ;
  - supprimer une release : la mise à jour ne fait jamais reculer un serveur, rien ne se passe.

## Les règles d'or

- **Jamais** de commit ni de push sans que la personne responsable de la branche l'ait décidé.
- **Jamais** de poussée forcée sur `main` : elle est refusée par le dépôt.
- Une branche, un sujet, quelques jours, poussée tôt.
- Une branche ne touche pas au numéro de version.
- Banc vert avant toute fusion.
- On s'annonce sur Signal avant de publier une release. Une release mauvaise ne se supprime pas : on en publie une
  plus récente.
- En cas de doute sur le téléphone de garde : on s'arrête et on demande.

## Ce qui a changé avec le Chantier Versions

| Sujet | Avant (jusqu'à la v139) | Depuis (v140 à v145) |
|---|---|---|
| Numéro de version | Monté dans chaque branche (`codeVersion.json` et `dbVersion.json` ensemble) | Donné une seule fois, à la publication de la release (`codeVersion.json` seulement) |
| Test par le bouton du portail | Il faut un numéro plus haut sur la branche | La bannière suit l'empreinte du commit (SHA) |
| Migration SQL | Entrée numérotée dans `dbVersion.json` | Fichier daté, suivi dans une table de la base |
| Bannière chez les serveurs | À chaque fusion dans `main` | À chaque release publiée |
| Release plus ancienne que la version installée | — | Aucune bannière ; la mise à jour refuse de reculer |
