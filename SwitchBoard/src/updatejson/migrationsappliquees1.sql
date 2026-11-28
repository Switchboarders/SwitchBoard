-- La table des migrations par nom (voir modules/systeme/Migrations.php). Deux chemins la créent, avec ce même SQL :
-- la version « pont » de dbVersion.json, appliquée par l'ancien moteur aux serveurs existants, et l'installation neuve.
-- IF NOT EXISTS : un essai du pont interrompu après la création se relance sans erreur.
CREATE TABLE IF NOT EXISTS migrations_appliquees (
  nom varchar(190) NOT NULL,
  empreinte char(64) NOT NULL DEFAULT '',
  version_code varchar(20) NOT NULL DEFAULT '',
  date_application datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (nom)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_bin;
