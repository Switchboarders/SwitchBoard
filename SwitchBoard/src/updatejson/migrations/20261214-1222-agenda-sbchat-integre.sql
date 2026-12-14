-- Case « Utiliser l'agenda de SwitchBoard Chat » : SwitchBoard lit alors l'agenda que tient le robot, au lieu de
-- sbchatcalendarurl. 0 pour les comités existants : rien ne change tant qu'on ne coche pas.
ALTER TABLE sbchat ADD COLUMN sbchatagendaintegre tinyint(1) NOT NULL DEFAULT 0;
