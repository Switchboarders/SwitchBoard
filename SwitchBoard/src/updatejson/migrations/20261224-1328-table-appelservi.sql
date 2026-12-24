-- Les appels en cours chez les fournisseurs « servis » : qui a décroché, quelqu'un a-t-il fait le 1, et le numéro de
-- l'appelant (chiffré) pour le courriel du message vocal. Une ligne vit au plus un jour.
CREATE TABLE IF NOT EXISTS appelservi (
	iduser int(11) NOT NULL,
	idappel varchar(100) NOT NULL,
	appelant varchar(500) NOT NULL DEFAULT '',
	decroche tinyint(1) NOT NULL DEFAULT 0,
	accepte tinyint(1) NOT NULL DEFAULT 0,
	ecartes varchar(100) NOT NULL DEFAULT '',
	messageenvoye tinyint(1) NOT NULL DEFAULT 0,
	creele datetime NOT NULL,
	PRIMARY KEY (iduser, idappel)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
