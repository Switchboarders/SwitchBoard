# Migrations de la base de données

Chaque changement de structure de la BD est un fichier `.sql` de ce dossier. La mise à jour applique, dans l'ordre
des noms, chaque fichier absent de la table `migrations_appliquees`, puis l'y inscrit avec l'empreinte SHA-256 de son
contenu et la version du code qui l'a appliqué.

- **Nom** : `AAAAMMJJ-HHMM-description.sql`, en minuscules, sans accents, mots séparés par des tirets (par exemple
  `20261130-0900-champ-delai.sql`). La date et l'heure sont celles de l'écriture de la migration : elles donnent
  l'ordre. Un `.sql` mal nommé arrête la mise à jour.
- **Jamais modifié une fois appliqué** quelque part : la mise à jour refuse un fichier dont l'empreinte a changé.
  Pour corriger une migration publiée, on en ajoute une nouvelle.
- **Indépendante des autres branches** : deux migrations écrites en même temps peuvent s'appliquer dans n'importe
  quel ordre (une migration plus ancienne qui arrive après une plus récente s'applique aussi).
- Les règles de `CONVENTIONS.md` (section 7) s'appliquent : ajouts seulement, tout `NOT NULL` reçoit un `DEFAULT`.

Ce dossier existe toujours, même vide (ce README le garde dans Git) : son absence dans une archive arrête la mise à jour.
