<?php
/**
 * Telnyx : TeXML (le XML de Twilio) pour les appels, API v2 pour les textos. Le compte s'identifie par sa clé d'API.
 *
 * La signature des requêtes d'appel TeXML n'est pas documentée : seule la clé de l'adresse appel.php les protège.
 *
 * Documentation : https://developers.telnyx.com/docs/voice/programmable-voice/texml-setup
 */
class ClientTelnyx extends ClientTwilio {
	const API = 'https://api.telnyx.com/v2';

	protected function optionsApi(): array {
		return ['porteur' => $this->comite->voipmsapipassword];
	}

	public function envoyerSms(string $numeroDestination, string $message) {
		[$code, $corps] = $this->requete('sendSMS', 'POST', self::API.'/messages', $this->optionsApi() + ['json' => [
			'from' => Fournisseur::e164($this->comite->didnumber),
			'to' => Fournisseur::e164($numeroDestination),
			'text' => $message,
		]], false);
		$donnees = json_decode($corps, true);
		if ($code !== 200 || !is_array($donnees) || empty($donnees['data']['id'])) {
			return $this->refuser('sendSMS', $code, $corps);
		}
		return ['status' => 'success', 'id' => $donnees['data']['id']];
	}

	public function diagnostiquer(): string {
		$url = self::API.'/phone_numbers?'.http_build_query(['filter' => ['phone_number' => Fournisseur::e164($this->comite->didnumber)]]);
		[$code, $corps] = $this->requete('diagnostic', 'GET', $url, $this->optionsApi());
		if ($code === 401) {
			return $this->refusDesIdentifiants();
		}
		$donnees = json_decode($corps, true);
		if ($code !== 200 || !is_array($donnees) || !isset($donnees['data'])) {
			return htmlspecialchars($this->refuser('diagnostic', $code, $corps));
		}
		if ($donnees['data'] === []) {
			return $this->diagnosticBon().'<br>'.sprintf(_("Mais le numéro de la ligne n'est pas dans ce compte %s."), $this->nom());
		}
		return $this->diagnosticBon().'<br>'._("Vérifiez chez Telnyx que le numéro est relié à l'application TeXML qui appelle SwitchBoard : ce test ne peut pas le voir.");
	}

	public function signatureValide(RequeteAppel $requete): bool {
		return true;
	}

	protected function attributsEnregistrement(): string {
		return ' channels="single" format="mp3"';
	}

	/**
	 * L'adresse reçue est signée et temporaire (10 minutes) : la clé d'API n'est envoyée qu'à api.telnyx.com.
	 */
	public function telechargerEnregistrement(string $url): ?string {
		$options = strtolower((string)parse_url($url, PHP_URL_HOST)) === 'api.telnyx.com' ? $this->optionsApi() : [];
		return $this->telecharger($url, ['.telnyx.com', '.amazonaws.com'], $options);
	}

	protected function urlEnregistrement(string $idEnregistrement, string $idCompte): string {
		return self::API.'/texml/Accounts/'.rawurlencode($idCompte).'/Recordings/'.$idEnregistrement.'.json';
	}
}
