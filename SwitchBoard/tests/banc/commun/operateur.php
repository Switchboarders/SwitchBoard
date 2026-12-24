<?php
// Le faux opérateur : il appelle appel.php comme le fait le fournisseur (signature calculée par son SDK officiel, installé
// dans l'image du banc seulement) et exécute le XML reçu, du début à la fin de l'appel.
//
// Comportement de chaque répondant : 'accepte' (décroche et fait le 1), 'decroche' (décroche sans faire le 1, comme une
// messagerie) ou 'absent'. L'ordre de la liste est l'ordre dans lequel ils décrochent.
// Le SDK de Plivo appelle utf8_encode(), dépréciée : ses avis ne sont pas les nôtres
error_reporting(E_ALL & ~E_DEPRECATED);
require_once '/opt/sdk/vendor/autoload.php';

class FauxOperateur {
	// Ce qui s'est passé, dans l'ordre : ['sonne', numéros, afficheur, durée], ['annonce', numéro, texte],
	// ['relie', numéro], ['dit', texte], ['enregistre'], ['raccroche']
	public array $faits = [];
	// Les codes HTTP reçus
	public array $codes = [];
	public string $idappel;
	// Pour les scénarios de sécurité : 'fausse' signe avec un autre secret, 'absente' n'envoie pas de signature
	public string $signature = 'bonne';
	// Plivo ne documente pas les paramètres de sa demande « confirmSound » : avec ou sans le numéro appelé
	public bool $plivoNommeLAppele = true;

	public function __construct(private string $fournisseur, private array $compte, private array $repondants = []) {
		$this->idappel = ($fournisseur === 'plivo' ? '' : 'CA').bin2hex(random_bytes(12));
	}

	public function repondants(array $repondants): void {
		$this->repondants = $repondants;
	}

	// $message : vrai si l'appelant laisse un message quand on le lui demande
	public function appeler(string $adresse, string $appelant = '+14385550199', bool $message = true): void {
		$params = $this->fournisseur === 'plivo'
			? ['CallUUID' => $this->idappel, 'From' => ltrim($appelant, '+'), 'To' => '15145550101', 'CallStatus' => 'ringing', 'Direction' => 'inbound']
			: ['CallSid' => $this->idappel, 'AccountSid' => $this->compte['identifiant'], 'From' => $appelant, 'To' => '+15145550101', 'CallStatus' => 'ringing'];
		$xml = $this->demander($adresse, $params);
		for ($etapes = 0; $xml !== null && $etapes < 20; $etapes++) {
			$xml = $this->executer($xml, $params, $message);
		}
	}

	// Une requête signée. Retourne le XML reçu, ou null.
	public function demander(string $url, array $params): ?SimpleXMLElement {
		$reponse = $this->envoyer($url, $params);
		if ($reponse['code'] !== 200) {
			return null;
		}
		$xml = simplexml_load_string($reponse['corps']);
		if ($xml === false) {
			$this->faits[] = ['xml illisible', $reponse['corps']];
			return null;
		}
		return $xml;
	}

	public function envoyer(string $url, array $params): array {
		$parties = parse_url($url);
		// nginx du banc écoute en HTTP ; comme derrière le proxy, l'application voit l'adresse publique en https
		$locale = 'http://127.0.0.1'.$parties['path'].(isset($parties['query']) ? '?'.$parties['query'] : '');
		$entetes = array_merge(['Host: '.$parties['host'], 'X-Forwarded-Proto: https'], $this->signer($url, $params));
		$c = curl_init($locale);
		curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => http_build_query($params),
			CURLOPT_HTTPHEADER => $entetes, CURLOPT_TIMEOUT => 60]);
		$corps = (string)curl_exec($c);
		$code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
		$this->codes[] = $code;
		return ['code' => $code, 'corps' => $corps, 'type' => (string)curl_getinfo($c, CURLINFO_CONTENT_TYPE)];
	}

	private function signer(string $url, array $params): array {
		if ($this->signature === 'absente' || $this->fournisseur === 'telnyx') {
			return [];
		}
		$secret = $this->fournisseur === 'signalwire' ? $this->compte['cleverification'] : $this->compte['secret'];
		if ($this->signature === 'fausse') {
			$secret .= 'x';
		}
		if ($this->fournisseur === 'plivo') {
			$nonce = (string)random_int(1000000000, 9999999999);
			return ['X-Plivo-Signature-V3: '.self::signaturePlivo($url, $params, $nonce, $secret), 'X-Plivo-Signature-V3-Nonce: '.$nonce];
		}
		$nom = $this->fournisseur === 'signalwire' ? 'X-SignalWire-Signature' : 'X-Twilio-Signature';
		return [$nom.': '.(new \Twilio\Security\RequestValidator($secret))->computeSignature($url, $params)];
	}

	// Les méthodes du SDK de Plivo qui calculent la signature sont privées
	public static function signaturePlivo(string $url, array $params, string $nonce, string $secret): string {
		$appeler = fn(string $methode, array $arguments) =>
			(new ReflectionMethod(\Plivo\Util\v3SignatureValidation::class, $methode))->invokeArgs(null, $arguments);
		return $appeler('getSignatureV3', [$secret, $appeler('constructPostUrl', [$url, $params]), $nonce]);
	}

	// Exécute une réponse XML. Retourne le XML de l'étape suivante, ou null à la fin de l'appel.
	private function executer(SimpleXMLElement $xml, array $params, bool $message): ?SimpleXMLElement {
		foreach ($xml->children() as $verbe) {
			switch ($verbe->getName()) {
				case 'Dial':
					return $this->composer($verbe, $params);
				case 'Say':
				case 'Speak':
					$this->faits[] = ['dit', (string)$verbe, (string)$verbe['language']];
					break;
				case 'Record':
					return $this->enregistrer($verbe, $params, $message);
				case 'Hangup':
					$this->faits[] = ['raccroche'];
					return null;
				default:
					$this->faits[] = ['verbe inconnu', $verbe->getName()];
					return null;
			}
		}
		return null;
	}

	private function composer(SimpleXMLElement $dial, array $params): ?SimpleXMLElement {
		$numeros = [];
		$filtres = [];
		foreach ($dial->Number as $numero) {
			$numeros[] = (string)$numero;
			$filtres[(string)$numero] = (string)($numero['url'] ?? '');
		}
		$this->faits[] = ['sonne', $numeros, (string)$dial['callerId'], (int)$dial['timeout']];
		$decrochent = array_keys(array_filter($this->repondants, fn($c) => $c !== 'absent'));
		$decrochent = array_values(array_intersect($decrochent, $numeros));
		$plivo = $this->fournisseur === 'plivo';
		$relie = null;
		foreach ($decrochent as $numero) {
			$filtre = $plivo ? (string)($dial['confirmSound'] ?? '') : $filtres[$numero];
			if ($filtre === '' || $this->filtrer($filtre, $numero, $params)) {
				$relie = $numero;
			}
			// Chez Twilio (et ses variantes), le premier qui décroche fait taire les autres, même s'il n'accepte pas.
			// Chez Plivo, ici, les autres continuent de sonner.
			if ($relie !== null || !$plivo) {
				break;
			}
		}
		if ($relie !== null) {
			$this->faits[] = ['relie', $relie];
		}
		$fin = $plivo
			? ['DialStatus' => $relie !== null ? 'completed' : 'no-answer', 'DialBLegUUID' => $relie !== null ? bin2hex(random_bytes(12)) : '']
			// Après un filtrage refusé, le pire cas : « completed »
			: ['DialCallStatus' => $decrochent !== [] ? 'completed' : 'no-answer'];
		return $this->demander((string)$dial['action'], $params + $fin);
	}

	// Vrai si le répondant accepte l'appel
	private function filtrer(string $url, string $numero, array $params): bool {
		if ($this->fournisseur === 'plivo' && $this->plivoNommeLAppele) {
			$params = ['CallUUID' => $this->idappel, 'From' => $params['From'], 'To' => ltrim($numero, '+')];
		}
		$xml = $this->demander($url, $params);
		if ($xml === null) {
			return false;
		}
		if ($this->fournisseur === 'plivo') {
			// confirmKey est géré par Plivo : la réponse n'est que l'annonce
			if (isset($xml->Speak)) {
				$this->faits[] = ['annonce', $numero, (string)$xml->Speak];
				return $this->repondants[$numero] === 'accepte';
			}
			return true;
		}
		if (!isset($xml->Gather)) {
			// Réponse vide : l'appel est relié. Sinon, raccroché.
			return count($xml->children()) === 0;
		}
		$this->faits[] = ['annonce', $numero, (string)$xml->Gather->Say];
		if ($this->repondants[$numero] !== 'accepte') {
			// Aucune touche : la suite de la réponse s'exécute (Hangup)
			return false;
		}
		$choix = $this->demander((string)$xml->Gather['action'], $params + ['Digits' => '1']);
		return $choix !== null && count($choix->children()) === 0;
	}

	private function enregistrer(SimpleXMLElement $record, array $params, bool $message): ?SimpleXMLElement {
		if (!$message) {
			$this->faits[] = ['raccroche'];
			return null;
		}
		$this->faits[] = ['enregistre'];
		$id = 'RE'.bin2hex(random_bytes(8));
		if ($this->fournisseur === 'plivo') {
			$this->envoyer((string)$record['callbackUrl'], ['CallUUID' => $this->idappel, 'RecordingID' => $id, 'RecordingDuration' => '12',
				'RecordUrl' => "https://media.plivo.com/v1/Account/{$this->compte['identifiant']}/Recording/$id.mp3"]);
			return $this->demander((string)$record['action'], $params + ['RecordingID' => $id]);
		}
		$this->envoyer((string)$record['recordingStatusCallback'], [
			'AccountSid' => $this->compte['identifiant'] !== '' ? $this->compte['identifiant'] : 'compte-telnyx',
			'CallSid' => $this->idappel, 'RecordingSid' => $id, 'RecordingStatus' => 'completed', 'RecordingDuration' => '12',
			'RecordingUrl' => $this->urlEnregistrement($id),
		]);
		return $this->demander((string)$record['action'], $params + ['RecordingSid' => $id]);
	}

	private function urlEnregistrement(string $id): string {
		return match ($this->fournisseur) {
			'twilio' => "https://api.twilio.com/2010-04-01/Accounts/{$this->compte['identifiant']}/Recordings/$id",
			'signalwire' => "https://banc.signalwire.com/api/laml/2010-04-01/Accounts/{$this->compte['identifiant']}/Recordings/$id",
			'telnyx' => "https://banc-telnyx.s3.amazonaws.com/$id.mp3?X-Amz-Expires=600",
		};
	}

	// Les faits d'un genre
	public function faitsDe(string $genre): array {
		return array_values(array_filter($this->faits, fn($fait) => $fait[0] === $genre));
	}
}
