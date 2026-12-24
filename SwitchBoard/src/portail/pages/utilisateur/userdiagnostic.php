<?php
// Diagnostic d'un comité : on fait les tests ici (voip.ms, téléchargement de l'agenda), la vue ne fait qu'afficher les résultats
$infos = $this->webpageparent->userinformations;
// Adresse sans iduser, ou utilisateur disparu : un message plutôt qu'une erreur 500
if (!$this->webpageparent->databasemanager->getuserbyid($_GET['iduser'] ?? 0)) {
	echo boutonRetourConsole()."<p>"._("Utilisateur introuvable")."</p>";
	return;
}
$ligneNomUtilisateur = ligneNomUtilisateur($this->webpageparent->databasemanager,$_GET['iduser']);
$infos->getUserinfofromdatabase($_GET['iduser']);
$lienInfosUtilisateur = "<a href='?page=userinfo&iduser=".intval($_GET['iduser'])."'>"._("Éditer informations utilisateur")."</a>";

// Tester la connexion vers le fournisseur (sans identifiants, inutile de l'interroger : la vue dit quoi remplir)
$telephonie = FabriqueTelephonie::client($infos);
$estServi = Fournisseur::estServi($infos->fournisseur);
$identifiantsVides = $estServi ? !Fournisseur::compteComplet($infos) : ($infos->voipmsusername === "" || $infos->voipmsapipassword === "");
$diagnostic = $identifiantsVides ? '' : $telephonie->diagnostiquer();

// Même téléchargement que le cron (TraitementComite::telechargerAgenda()) : le diagnostic
// montre exactement ce que le cron rencontrera, pour une URL secrète comme pour CalDAV.
$agendaVide = ($infos->calendarurl === "");
$erreurAgenda = null; // le message de l'exception si le téléchargement échoue
if (!$agendaVide) {
	$calendarmanager = new TraitementComite($infos,new Courriel(""),$telephonie);
	try {
		$calendarmanager->telechargerAgenda();
	} catch (Exception $e) {
		$erreurAgenda = $e->getMessage();
	}
}

// La vue : ce que la personne voit, à partir des variables ci-dessus
include PORTAIL_DIRECTORY.'pages/utilisateur/userdiagnostic.vue.php';
