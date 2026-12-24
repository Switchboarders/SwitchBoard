<?php
/**
 * Twilio : API REST et TwiML. SignalWire et Telnyx reprennent ce XML, avec leurs différences.
 *
 * Documentation : https://www.twilio.com/docs/voice/twiml et https://www.twilio.com/docs/usage/webhooks/webhooks-security
 */
class ClientTwilio extends ClientServi {

	protected function urlCompte(): string {
		return 'https://api.twilio.com/2010-04-01/Accounts/'.$this->comite->voipmsusername;
	}

	protected function suffixe(): string {
		return '.json';
	}

	protected function auth(): array {
		return [$this->comite->voipmsusername, $this->comite->voipmsapipassword];
	}

	public function envoyerSms(string $numeroDestination, string $message) {
		[$code, $corps] = $this->requete('sendSMS', 'POST', $this->urlCompte().'/Messages'.$this->suffixe(), [
			'auth' => $this->auth(),
			'formulaire' => [
				'From' => Fournisseur::e164($this->comite->didnumber),
				'To' => Fournisseur::e164($numeroDestination),
				'Body' => $message,
			],
		], false);
		$donnees = json_decode($corps, true);
		if (($code !== 200 && $code !== 201) || !is_array($donnees) || empty($donnees['sid'])) {
			return $this->refuser('sendSMS', $code, $corps);
		}
		return ['status' => 'success', 'id' => $donnees['sid']];
	}

	public function diagnostiquer(): string {
		$numero = Fournisseur::e164($this->comite->didnumber);
		$url = $this->urlCompte().'/IncomingPhoneNumbers'.$this->suffixe().'?PhoneNumber='.rawurlencode($numero);
		[$code, $corps] = $this->requete('diagnostic', 'GET', $url, ['auth' => $this->auth()]);
		if ($code === 401) {
			return $this->refusDesIdentifiants();
		}
		$donnees = json_decode($corps, true);
		if ($code !== 200 || !is_array($donnees) || !isset($donnees['incoming_phone_numbers'])) {
			return htmlspecialchars($this->refuser('diagnostic', $code, $corps));
		}
		$fiche = $donnees['incoming_phone_numbers'][0] ?? null;
		if ($fiche === null) {
			return $this->diagnosticBon().'<br>'.sprintf(_("Mais le numéro de la ligne n'est pas dans ce compte %s."), $this->nom());
		}
		return $this->diagnosticBon().'<br>'.($this->estAdresseDuComite((string)($fiche['voice_url'] ?? ''))
			? _("Le numéro de la ligne renvoie bien ses appels à SwitchBoard.")
			: sprintf(_("Mais le numéro de la ligne n'appelle pas SwitchBoard : inscrivez chez %s l'adresse affichée dans « Éditer informations utilisateur »."), $this->nom()));
	}

	protected function estAdresseDuComite(string $url): bool {
		parse_str((string)parse_url($url, PHP_URL_QUERY), $requete);
		return str_ends_with((string)parse_url($url, PHP_URL_PATH), '/appel.php')
			&& (string)($requete['u'] ?? '') === (string)$this->comite->idComite()
			&& (string)($requete['cle'] ?? '') === $this->comite->cleappel;
	}

	// --- Requêtes reçues ---

	protected function enteteSignature(RequeteAppel $requete): string {
		return $requete->entete('x-twilio-signature');
	}

	protected function cleSignature(): string {
		return $this->comite->voipmsapipassword;
	}

	/**
	 * base64(HMAC-SHA1(adresse + noms et valeurs du corps, triés par nom)). Le fournisseur signe l'adresse avec ou
	 * sans le port par défaut : on essaie les deux, comme son SDK.
	 */
	public static function signature(string $url, array $champs, string $cle): string {
		ksort($champs);
		foreach ($champs as $nom => $valeur) {
			$valeurs = array_unique((array)$valeur);
			sort($valeurs);
			foreach ($valeurs as $une) {
				$url .= $nom.$une;
			}
		}
		return base64_encode(hash_hmac('sha1', $url, $cle, true));
	}

	public function signatureValide(RequeteAppel $requete): bool {
		$recue = $this->enteteSignature($requete);
		$cle = $this->cleSignature();
		if ($recue === '' || $cle === '') {
			return false;
		}
		$champs = $requete->methode === 'POST' ? $requete->champs : [];
		$avecPort = preg_replace('#^(https://[^/:]+)(?=[/?]|$)#', '$1:443', $requete->url);
		return hash_equals(self::signature($requete->url, $champs, $cle), $recue)
			|| hash_equals(self::signature($avecPort, $champs, $cle), $recue);
	}

	public function lireAppel(RequeteAppel $requete): array {
		return [
			'idappel' => $requete->parametre('CallSid'),
			'appelant' => $requete->parametre('From'),
			'chiffre' => $requete->parametre('Digits'),
			'urlenregistrement' => $requete->parametre('RecordingUrl'),
			'idenregistrement' => $requete->parametre('RecordingSid'),
			'etatenregistrement' => $requete->parametre('RecordingStatus'),
			'duree' => (int)$requete->parametre('RecordingDuration'),
			'idcompte' => $requete->parametre('AccountSid'),
		];
	}

	public function aRepondu(RequeteAppel $requete): bool {
		return in_array($requete->parametre('DialCallStatus'), ['completed', 'answered'], true);
	}

	// --- TwiML ---

	public function xmlSonner(array $destinataires, string $afficheur, int $duree, string $urlSuite): string {
		$numeros = '';
		foreach ($destinataires as $un) {
			$filtre = $un['urlfiltre'] === null ? '' : ' url="'.self::echapper($un['urlfiltre']).'" method="POST"';
			$numeros .= '<Number'.$filtre.'>'.self::echapper($un['numero']).'</Number>';
		}
		// answerOnBridge : l'appelant entend sonner tant que personne n'a pris l'appel
		return self::xml('<Dial callerId="'.self::echapper($afficheur).'" timeout="'.$duree.'" answerOnBridge="true" action="'
			.self::echapper($urlSuite).'" method="POST">'.$numeros.'</Dial>');
	}

	protected function xmlDire(string $texte, string $langue): string {
		return '<Say language="'.self::echapper($langue).'">'.self::echapper($texte).'</Say>';
	}

	public function xmlFiltrer(string $annonce, string $langue, string $urlChoix): string {
		return self::xml('<Gather numDigits="1" timeout="'.self::DELAI_FAIRE_LE_1.'" action="'.self::echapper($urlChoix).'" method="POST">'
			.$this->xmlDire($annonce, $langue).'</Gather><Hangup/>');
	}

	protected function attributsEnregistrement(): string {
		return '';
	}

	public function xmlMessagerie(string $annonce, string $langue, string $urlMerci, string $urlMessage): string {
		return self::xml($this->xmlDire($annonce, $langue).'<Record action="'.self::echapper($urlMerci).'" method="POST" maxLength="'
			.self::DUREE_MAX_MESSAGE.'" timeout="'.self::SILENCE_FIN_MESSAGE.'" playBeep="true" recordingStatusCallback="'
			.self::echapper($urlMessage).'" recordingStatusCallbackMethod="POST" recordingStatusCallbackEvent="completed"'
			.$this->attributsEnregistrement().'/>');
	}

	public function xmlMerci(string $texte, string $langue): string {
		return self::xml($this->xmlDire($texte, $langue).'<Hangup/>');
	}

	// --- Enregistrements ---

	protected function hotesEnregistrement(): array {
		return ['api.twilio.com'];
	}

	public function telechargerEnregistrement(string $url): ?string {
		// Sans extension, l'adresse donne un WAV, bien plus lourd
		if (!str_ends_with($url, '.mp3')) {
			$url .= '.mp3';
		}
		return $this->telecharger($url, $this->hotesEnregistrement(), ['auth' => $this->auth()]);
	}

	protected function urlEnregistrement(string $idEnregistrement, string $idCompte): string {
		return $this->urlCompte().'/Recordings/'.$idEnregistrement.$this->suffixe();
	}

	protected function optionsApi(): array {
		return ['auth' => $this->auth()];
	}

	public function effacerEnregistrement(string $idEnregistrement, string $idCompte): bool {
		if (!Fournisseur::identifiantValide($idEnregistrement)) {
			return false;
		}
		[$code, $corps] = $this->requete('effacerEnregistrement', 'DELETE',
			$this->urlEnregistrement($idEnregistrement, $idCompte), $this->optionsApi());
		if ($code !== 204 && $code !== 200) {
			$this->refuser('effacerEnregistrement', $code, $corps);
			return false;
		}
		return true;
	}
}
