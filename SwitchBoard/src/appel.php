<?php
// Point d'arrivée des fournisseurs de téléphonie « servis » (Twilio, SignalWire, Telnyx, Plivo) : à chaque appel, ils
// demandent ici qui faire sonner. Pas de session : la clé de l'adresse et la signature du fournisseur font foi.
require_once dirname(__FILE__,1).'/commun/lesconstantes.php';

// Rien d'autre que la réponse ne doit sortir : un avertissement casserait le XML
ob_start();
try {
	$requete = RequeteAppel::depuis($_SERVER, (string)file_get_contents('php://input', false, null, 0, 65536));
	$reponse = (new AppelEntrant(new DatabaseManager()))->traiter($requete);
} catch (\Throwable $erreur) {
	// Une réponse 500 fait passer le fournisseur à son adresse de secours
	error_log('appel.php : '.Fournisseur::masquerNumeros($erreur->getMessage()));
	$reponse = new ReponseAppel(500, 'Erreur', 'text/plain; charset=utf-8');
}
ob_end_clean();

http_response_code($reponse->code);
header('Content-Type: '.$reponse->type);
header('Cache-Control: no-store');
echo $reponse->corps;
