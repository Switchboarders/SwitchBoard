<?php 
require_once SRC_DIRECTORY.'utils/isHttps.php';
if(!isHttps())
{
    header("Location: https://" . $_SERVER["HTTP_HOST"] . $_SERVER["REQUEST_URI"]);
    exit();
}

// Le lien de validation sans authentification (cherche ou crée le jeton du comité) : préparé ici, la vue ne fait que l'afficher
ob_start();
$this->webpageparent->tokenaccess->getusertokenlink($currentuserid);
$lienDeValidation = ob_get_clean();

// L'adresse à inscrire chez un fournisseur autre que voip.ms, une fois le compte enregistré
$compte = $this->webpageparent->userinformations;
$adresseAppel = '';
if (Fournisseur::estServi($compte->fournisseur) && $compte->cleappel !== '') {
	$base = 'https://'.$_SERVER['HTTP_HOST'].rtrim(dirname($_SERVER['SCRIPT_NAME']), '/').'/appel.php';
	$adresseAppel = AppelEntrant::adresse($base, intval($currentuserid), $compte->cleappel);
}

// La vue : ce que la personne voit, à partir des variables ci-dessus
include PORTAIL_DIRECTORY.'pages/utilisateur/userinfoform/userinfoform.vue.php';
