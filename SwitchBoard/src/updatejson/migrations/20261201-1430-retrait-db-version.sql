-- Retire les restes de l'ancien système de migrations (Chantier Versions, tâche 2e) : le compteur 'db version' et sa
-- date, dans parameters. Plus rien ne les lit depuis la version « pont » (v140). Sans effet sur une installation neuve.
DELETE FROM parameters WHERE paramname IN ('db version', 'date maj version');
