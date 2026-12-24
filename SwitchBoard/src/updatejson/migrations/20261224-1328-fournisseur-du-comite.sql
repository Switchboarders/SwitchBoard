-- Autres fournisseurs que voip.ms : le fournisseur du comité et ce qu'il lui faut. 'voipms' pour les comités existants :
-- rien ne change tant qu'on ne choisit pas autre chose. voipmsusername et voipmsapipassword servent d'identifiant et de
-- secret au fournisseur choisi.
ALTER TABLE userinfo ADD COLUMN fournisseur varchar(20) NOT NULL DEFAULT 'voipms', ADD COLUMN fournisseurespace varchar(100) NOT NULL DEFAULT '', ADD COLUMN cleappel varchar(500) NOT NULL DEFAULT '', ADD COLUMN cleverification varchar(500) NOT NULL DEFAULT '';
