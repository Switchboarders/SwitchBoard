<?php
// Les API de Twilio, SignalWire, Telnyx et Plivo, d'après leur documentation : identifiants vérifiés, réponses du même
// format. Les demandes sont déjà au journal (routeur.php). Un chemin non prévu répond 404.
require_once '/banc/donnees/fournisseurs.php';

$methode = $_SERVER['REQUEST_METHOD'];
$repondre = function (int $code, ?array $corps = null) {
	http_response_code($code);
	if ($corps !== null) {
		header('Content-Type: application/json');
		echo json_encode($corps);
	}
};
$son = function () {
	header('Content-Type: audio/mpeg');
	echo SON_DU_BANC;
};
$basic = fn(array $compte) => ($_SERVER['PHP_AUTH_USER'] ?? '') === $compte['identifiant'] && ($_SERVER['PHP_AUTH_PW'] ?? '') === $compte['secret'];
// Le numéro que « possède » chaque compte, et l'adresse qu'un scénario lui a fait inscrire
$numeros = function (string $demande) {
	$adresse = trim((string)@file_get_contents(ETAT.'/adresse-inscrite'));
	return $demande === '+15145550101' ? [['phone_number' => $demande, 'voice_url' => $adresse]] : [];
};

// Les enregistrements servis hors de l'API : sans identifiants
if ($hote === 'media.plivo.com' || $hote === 'banc-telnyx.s3.amazonaws.com') {
	$son();
	return;
}

if ($hote === 'api.twilio.com' || $hote === 'banc.signalwire.com') {
	$fournisseur = $hote === 'api.twilio.com' ? 'twilio' : 'signalwire';
	$compte = COMPTES_SERVIS[$fournisseur];
	if (!$basic($compte)) {
		$repondre(401, ['code' => 20003, 'message' => 'Authentication Error - invalid username', 'status' => 401]);
		return;
	}
	$prefixe = ($fournisseur === 'signalwire' ? '/api/laml' : '').'/2010-04-01/Accounts/'.$compte['identifiant'].'/';
	$suffixe = $fournisseur === 'twilio' ? '.json' : '';
	$reste = str_starts_with($chemin, $prefixe) ? substr($chemin, strlen($prefixe)) : '';
	if ($methode === 'GET' && $reste === "IncomingPhoneNumbers$suffixe") {
		$repondre(200, ['incoming_phone_numbers' => $numeros($_GET['PhoneNumber'] ?? '')]);
	} elseif ($methode === 'POST' && $reste === "Messages$suffixe") {
		$repondre(201, ['sid' => 'SM'.bin2hex(random_bytes(8)), 'status' => 'queued']);
	} elseif ($methode === 'DELETE' && preg_match('#^Recordings/RE\w+'.preg_quote($suffixe).'$#', $reste)) {
		$repondre(204);
	} elseif ($methode === 'GET' && preg_match('#^Recordings/RE\w+\.mp3$#', $reste)) {
		$son();
	} else {
		$repondre(404, ['message' => "chemin inconnu $chemin"]);
	}
	return;
}

if ($hote === 'api.telnyx.com') {
	if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer '.COMPTES_SERVIS['telnyx']['secret']) {
		$repondre(401, ['errors' => [['code' => '10009', 'title' => 'Authentication failed']]]);
		return;
	}
	if ($methode === 'POST' && $chemin === '/v2/messages') {
		$repondre(200, ['data' => ['id' => bin2hex(random_bytes(8)), 'record_type' => 'message']]);
	} elseif ($methode === 'GET' && $chemin === '/v2/phone_numbers') {
		$repondre(200, ['data' => $numeros($_GET['filter']['phone_number'] ?? '')]);
	} elseif ($methode === 'DELETE' && preg_match('#^/v2/texml/Accounts/[\w-]+/Recordings/[\w-]+\.json$#', $chemin)) {
		$repondre(204);
	} else {
		$repondre(404, ['errors' => [['title' => "chemin inconnu $chemin"]]]);
	}
	return;
}

if ($hote === 'api.plivo.com') {
	$compte = COMPTES_SERVIS['plivo'];
	if (!$basic($compte)) {
		$repondre(401, ['error' => 'authentication credentials not provided']);
		return;
	}
	$prefixe = '/v1/Account/'.$compte['identifiant'].'/';
	$reste = str_starts_with($chemin, $prefixe) ? substr($chemin, strlen($prefixe)) : null;
	if ($methode === 'GET' && $reste === '') {
		$repondre(200, ['auth_id' => $compte['identifiant']]);
	} elseif ($methode === 'POST' && $reste === 'Message/') {
		$repondre(202, ['message' => 'message(s) queued', 'message_uuid' => [bin2hex(random_bytes(8))]]);
	} elseif ($methode === 'DELETE' && preg_match('#^Recording/[\w-]+/$#', (string)$reste)) {
		$repondre(204);
	} else {
		$repondre(404, ['error' => "chemin inconnu $chemin"]);
	}
	return;
}
$repondre(501, ['error' => "hôte non prévu $hote"]);
