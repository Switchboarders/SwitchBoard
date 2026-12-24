<?php 
require_once SRC_DIRECTORY.'utils/isHttps.php';
function hashToken($token) {
    // Use SHA-256 and return hexadecimal string
    return hash('sha256', $token);
}
if(!isHttps())
{
    header("Location: https://" . $_SERVER["HTTP_HOST"] . $_SERVER["REQUEST_URI"]);
    exit();
}
$sbchatinfo = $dbmanager->getSbchatinfobyId($currentuserid);
if ($sbchatinfo == false) {
	$sbchatapitoken = "";
	$sbchathashedtoken = "";
	$sbchatcalendarurl = "";
	$sbchatserveraddress = "";
	$masurl = "";
	$masclientid = "";
	$massecret = "";
}else{
	$sbchatapitoken = $sbchatinfo['sbchatapitoken'];
	$sbchathashedtoken = hashToken($sbchatapitoken);
	$sbchatcalendarurl = $sbchatinfo['sbchatcalendarurl'];
	$sbchatserveraddress = $sbchatinfo['sbchatserveraddress'] ?? '';
	$masurl = $sbchatinfo['masurl'] ?? ''; // colonne vide : NULL, refusé par htmlspecialchars()
	$masclientid = $sbchatinfo['masclientid'];
	$massecret = $sbchatinfo['massecret'];

}

// Ce que la vue montre en plus : le droit de demander un jeton, et les deux liens du hook SMS (seulement s'il y a un jeton)
$peutDemanderUnJeton = $dbmanager->getcurrentuserprivilegelevel() <= 0;
$voipmshook = $voipmshooktest = '';
$fournisseurDuComite = $dbmanager->lireAccesAppel((int)$currentuserid)['fournisseur'] ?? Fournisseur::VOIPMS;
if(!empty($sbchathashedtoken) && Fournisseur::estServi($fournisseurDuComite)){
	// Les autres fournisseurs signent leurs requêtes : pas de lien d'essai à ouvrir dans le navigateur
	$voipmshook = $sbchatserveraddress."/sms_api/".$fournisseurDuComite."?sbchatapikey=".$sbchathashedtoken;
} elseif(!empty($sbchathashedtoken)){
	$voipmshook =  $sbchatserveraddress. "/voip_api?to={TO}&from={FROM}&message={MESSAGE}&files={MEDIA}&id={ID}&date={TIMESTAMP}&sbchatapikey=".$sbchathashedtoken;
	$userinfo = $dbmanager->getuserinfobyid($currentuserid);
	$voipmshooktest = $sbchatserveraddress. "/voip_api?to=".$userinfo['didnumber']. "&from=0000000000&message=".urlencode(_("Ceci est un test"))."&files=none&id=".random_int(1,100000)."&date=251200&sbchatapikey=".$sbchathashedtoken;
}

// Sites Web reliés au comité (clavardage Web, WP Chat) et la chaîne de jumelage qui vient d'être demandée (montrée
// une seule fois)
$sitesWeb = null;
if ($sbchatapitoken !== '' && $sbchatserveraddress !== '') {
	$sitesWeb = (new ClientSwitchBoardChat($sbchatserveraddress))->list_web_sites($sbchatapitoken);
}
$chaineJumelage = $_SESSION['sbchat_chaine_jumelage'] ?? null;
unset($_SESSION['sbchat_chaine_jumelage']);

// L'agenda que SwitchBoard Chat peut tenir pour le comité : null s'il ne répond pas ou ne le connaît pas
$agendaIntegre = !empty($sbchatinfo['sbchatagendaintegre']);
$etatAgenda = null;
if ($sbchatapitoken !== '' && $sbchatserveraddress !== '') {
	$etatAgenda = (new ClientSwitchBoardChat($sbchatserveraddress))->etatAgenda($sbchatapitoken);
}

// Le guide des administrateurs de la cédule, dans la langue de la personne qui regarde
$langueGuide = ($dbmanager->getuserinfobyid($dbmanager->getcurrentuserid())['language'] ?? '') === 'en' ? 'en' : 'fr';

// La vue : ce que la personne voit, à partir des variables ci-dessus
include PORTAIL_DIRECTORY.'pages/utilisateur/sbchatinfo/sbchatinfoform.vue.php';
