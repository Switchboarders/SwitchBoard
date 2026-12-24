<?php
/**
 * Plivo : API REST et « Plivo XML ». « Faire le 1 » est géré par Plivo (confirmKey), pour tous les numéros d'une même
 * sonnerie.
 *
 * Documentation : https://www.plivo.com/docs/voice/xml/dial/ et https://www.plivo.com/docs/voice/concepts/signature-validation
 */
class ClientPlivo extends ClientServi {

	private function urlCompte(): string {
		return 'https://api.plivo.com/v1/Account/'.$this->comite->voipmsusername;
	}

	private function options(): array {
		return ['auth' => [$this->comite->voipmsusername, $this->comite->voipmsapipassword]];
	}

	public function envoyerSms(string $numeroDestination, string $message) {
		[$code, $corps] = $this->requete('sendSMS', 'POST', $this->urlCompte().'/Message/', $this->options() + ['json' => [
			'src' => Fournisseur::e164($this->comite->didnumber),
			'dst' => Fournisseur::e164($numeroDestination),
			'text' => $message,
		]], false);
		$donnees = json_decode($corps, true);
		if ($code < 200 || $code > 202 || !is_array($donnees) || empty($donnees['message_uuid'][0])) {
			return $this->refuser('sendSMS', $code, $corps);
		}
		return ['status' => 'success', 'id' => $donnees['message_uuid'][0]];
	}

	public function diagnostiquer(): string {
		[$code, $corps] = $this->requete('diagnostic', 'GET', $this->urlCompte().'/', $this->options());
		if ($code === 401) {
			return $this->refusDesIdentifiants();
		}
		if ($code !== 200) {
			return htmlspecialchars($this->refuser('diagnostic', $code, $corps));
		}
		return $this->diagnosticBon().'<br>'._("Vérifiez chez Plivo que le numéro est relié à l'application qui appelle SwitchBoard : ce test ne peut pas le voir.");
	}

	// --- Requêtes reçues ---

	/**
	 * La signature V3, construite comme le fait le SDK de Plivo (plivo-php, v3SignatureValidation).
	 */
	public static function signature(string $methode, string $url, array $champs, string $nonce, string $cle): string {
		return base64_encode(hash_hmac('sha256', self::chaineSignee($methode, $url, $champs, $nonce), $cle, true));
	}

	private static function chaineSignee(string $methode, string $url, array $champs, string $nonce): string {
		$parties = parse_url($url);
		$base = ($parties['scheme'] ?? '').'://'.($parties['host'] ?? '').(isset($parties['port']) ? ':'.$parties['port'] : '').($parties['path'] ?? '');
		$requete = self::requeteTriee($parties['query'] ?? '');
		$aDesChamps = $methode === 'POST' && $champs !== [];
		if ($requete !== '' || $aDesChamps) {
			$base .= '?'.$requete;
		}
		if ($requete !== '' && $aDesChamps) {
			$base .= '.';
		}
		if ($aDesChamps) {
			ksort($champs, SORT_NATURAL);
			foreach ($champs as $nom => $valeur) {
				$valeurs = (array)$valeur;
				sort($valeurs, SORT_NATURAL);
				foreach ($valeurs as $une) {
					$base .= $nom.$une;
				}
			}
		}
		return $base.'.'.$nonce;
	}

	// La requête de l'adresse, paires triées par nom puis par valeur, sans décodage
	private static function requeteTriee(string $requete): string {
		$paires = [];
		foreach (explode('&', $requete) as $paire) {
			if ($paire === '') {
				continue;
			}
			[$nom, $valeur] = array_pad(explode('=', $paire, 2), 2, '');
			$paires[$nom][] = $valeur;
		}
		ksort($paires, SORT_NATURAL);
		$triees = [];
		foreach ($paires as $nom => $valeurs) {
			sort($valeurs, SORT_NATURAL);
			foreach ($valeurs as $valeur) {
				$triees[] = $nom.'='.$valeur;
			}
		}
		return implode('&', $triees);
	}

	public function signatureValide(RequeteAppel $requete): bool {
		$recues = $requete->entete('x-plivo-signature-v3');
		$nonce = $requete->entete('x-plivo-signature-v3-nonce');
		if ($recues === '' || $nonce === '' || $this->comite->voipmsapipassword === '') {
			return false;
		}
		$cle = $this->comite->voipmsapipassword;
		$chaine = self::chaineSignee($requete->methode, $requete->url, $requete->champs, $nonce);
		// Le SDK PHP de Plivo encode la chaîne une seconde fois en UTF-8, les autres la signent telle quelle : on ne
		// sait pas lequel leur serveur suit pour un texte accentué, les deux sont acceptés (chacun exige le jeton)
		$attendues = [
			base64_encode(hash_hmac('sha256', $chaine, $cle, true)),
			base64_encode(hash_hmac('sha256', mb_convert_encoding($chaine, 'UTF-8', 'ISO-8859-1'), $cle, true)),
		];
		// Plusieurs jetons actifs : plusieurs signatures, séparées par des virgules
		foreach (explode(',', $recues) as $recue) {
			if (hash_equals($attendues[0], trim($recue)) || hash_equals($attendues[1], trim($recue))) {
				return true;
			}
		}
		return false;
	}

	public function lireAppel(RequeteAppel $requete): array {
		return [
			'idappel' => $requete->parametre('CallUUID'),
			'appelant' => $requete->parametre('From'),
			'chiffre' => $requete->parametre('Digits'),
			'urlenregistrement' => $requete->parametre('RecordUrl'),
			'idenregistrement' => $requete->parametre('RecordingID'),
			'etatenregistrement' => '',
			'duree' => (int)$requete->parametre('RecordingDuration'),
			'idcompte' => '',
		];
	}

	public function aRepondu(RequeteAppel $requete): bool {
		return $requete->parametre('DialStatus') === 'completed' && $requete->parametre('DialBLegUUID') !== '';
	}

	public function confirmationNative(): bool {
		return true;
	}

	// --- Plivo XML ---

	public function xmlSonner(array $destinataires, string $afficheur, int $duree, string $urlSuite): string {
		$numeros = '';
		$filtre = null;
		foreach ($destinataires as $un) {
			$numeros .= '<Number>'.self::echapper($un['numero']).'</Number>';
			$filtre ??= $un['urlfiltre'];
		}
		$confirmation = $filtre === null ? '' : ' confirmSound="'.self::echapper($filtre).'" confirmKey="1"';
		return self::xml('<Dial callerId="'.self::echapper($afficheur).'" timeout="'.$duree.'" action="'.self::echapper($urlSuite)
			.'" method="POST" redirect="true"'.$confirmation.'>'.$numeros.'</Dial>');
	}

	private function xmlDire(string $texte, string $langue): string {
		return '<Speak language="'.self::echapper($langue).'" voice="WOMAN">'.self::echapper($texte).'</Speak>';
	}

	public function xmlFiltrer(string $annonce, string $langue, string $urlChoix): string {
		return self::xml($this->xmlDire($annonce, $langue));
	}

	public function xmlMessagerie(string $annonce, string $langue, string $urlMerci, string $urlMessage): string {
		return self::xml($this->xmlDire($annonce, $langue).'<Record action="'.self::echapper($urlMerci).'" method="POST" redirect="true" maxLength="'
			.self::DUREE_MAX_MESSAGE.'" timeout="'.self::SILENCE_FIN_MESSAGE.'" playBeep="true" callbackUrl="'.self::echapper($urlMessage)
			.'" callbackMethod="POST"/>');
	}

	public function xmlMerci(string $texte, string $langue): string {
		return self::xml($this->xmlDire($texte, $langue).'<Hangup/>');
	}

	// --- Enregistrements ---

	// Le secret n'est envoyé qu'à un hôte de Plivo
	public function telechargerEnregistrement(string $url): ?string {
		$hote = strtolower((string)parse_url($url, PHP_URL_HOST));
		$options = self::hotePermis($hote, ['.plivo.com']) ? $this->options() : [];
		return $this->telecharger($url, ['.plivo.com', '.amazonaws.com'], $options);
	}

	public function effacerEnregistrement(string $idEnregistrement, string $idCompte): bool {
		if (!Fournisseur::identifiantValide($idEnregistrement)) {
			return false;
		}
		[$code, $corps] = $this->requete('effacerEnregistrement', 'DELETE', $this->urlCompte().'/Recording/'.$idEnregistrement.'/', $this->options());
		if ($code !== 204 && $code !== 200) {
			$this->refuser('effacerEnregistrement', $code, $corps);
			return false;
		}
		return true;
	}
}
