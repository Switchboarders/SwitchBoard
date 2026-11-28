CREATE TABLE migrations_appliquees (
  nom varchar(190) NOT NULL,
  empreinte char(64) NOT NULL DEFAULT '',
  version_code varchar(20) NOT NULL DEFAULT '',
  date_application datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (nom)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_bin;
