<?php
/**
 * Ce que les fournisseurs « servis » (Twilio, SignalWire, Telnyx, Plivo) ont en commun : les requêtes à leur API, avec
 * reprises et journal. Comme ClientVoipms, un client n'écrit jamais à l'écran.
 *
 * Chaque fournisseur dit aussi comment il signe ses requêtes et comment il veut ses réponses XML (voir AppelEntrant).
 */
abstract class ClientServi implements ClientTelephonie {
	const TENTATIVES_MAX = 3;
	const PREFIXE_ERREUR = 'telephonie-';
	// Au-delà, un message vocal n'est pas téléchargé : trois minutes de son pèsent bien moins
	const TAILLE_MAX_ENREGISTREMENT = 10485760;
	// Durée maximale d'un message vocal, et silence qui le termine, en secondes
	const DUREE_MAX_MESSAGE = 180;
	const SILENCE_FIN_MESSAGE = 10;
	// Temps laissé pour faire le 1 après l'annonce
	const DELAI_FAIRE_LE_1 = 8;

	protected InformationsUtilisateur $comite;
	protected ?JournalDeTache $journalOperation = null;
	protected int $nbRequetes = 0;
	protected array $lignesMesures = [];
	protected float $secondes = 0.0;

	public function __construct(InformationsUtilisateur $comite) {
		$this->comite = $comite;
	}

	public function nom(): string {
		return Fournisseur::nom($this->comite->fournisseur);
	}

	// --- Ce que chaque fournisseur fait à sa façon ---

	abstract public function envoyerSms(string $numeroDestination, string $message);
	abstract public function diagnostiquer(): string;

	// Vrai si la requête vient bien du fournisseur
	abstract public function signatureValide(RequeteAppel $requete): bool;

	/**
	 * Les renseignements de la requête, sous les mêmes noms pour tous : idappel, appelant, chiffre (touche enfoncée),
	 * urlenregistrement, idenregistrement, etatenregistrement, duree, idcompte.
	 */
	abstract public function lireAppel(RequeteAppel $requete): array;

	// Après une sonnerie : vrai si quelqu'un a répondu, selon le fournisseur
	abstract public function aRepondu(RequeteAppel $requete): bool;

	// Vrai si « faire le 1 » est géré par le fournisseur : SwitchBoard ne sait alors pas qui l'a fait
	public function confirmationNative(): bool {
		return false;
	}

	/**
	 * @param array $destinataires [['numero' => '+1...', 'urlfiltre' => adresse à interroger quand il décroche, ou null]]
	 */
	abstract public function xmlSonner(array $destinataires, string $afficheur, int $duree, string $urlSuite): string;
	abstract public function xmlFiltrer(string $annonce, string $langue, string $urlChoix): string;
	abstract public function xmlMessagerie(string $annonce, string $langue, string $urlMerci, string $urlMessage): string;
	abstract public function xmlMerci(string $texte, string $langue): string;

	// Réponse vide : l'appel du répondant est relié à l'appelant
	public function xmlAccepter(): string {
		return self::xml('');
	}

	public function xmlRaccrocher(): string {
		return self::xml('<Hangup/>');
	}

	// Le son d'un enregistrement (MP3), ou null
	abstract public function telechargerEnregistrement(string $url): ?string;
	abstract public function effacerEnregistrement(string $idEnregistrement, string $idCompte): bool;

	// --- XML ---

	protected static function xml(string $contenu): string {
		return '<?xml version="1.0" encoding="UTF-8"?><Response>'.$contenu.'</Response>';
	}

	protected static function echapper(string $texte): string {
		return htmlspecialchars($texte, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}

	// --- Requêtes à l'API ---

	/**
	 * Une requête, avec ses reprises. $options : 'auth' => [identifiant, secret], 'porteur' => clé, 'formulaire' =>
	 * champs, 'json' => données. $repriseSure : faux pour un texto, repris seulement si la demande n'est pas partie
	 * (sinon il pourrait partir deux fois). Retourne [code HTTP (0 sans réponse), corps ou message d'erreur cURL].
	 */
	protected function requete(string $operation, string $methode, string $url, array $options = [], bool $repriseSure = true): array {
		for ($tentative = 1; ; $tentative++) {
			$ch = $this->preparer($methode, $url, $options);
			$debut = microtime(true);
			$corps = curl_exec($ch);
			$duree = microtime(true) - $debut;
			$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			$this->nbRequetes++;
			$this->secondes += $duree;
			$resultat = ($corps === false) ? "erreur cURL : ".curl_error($ch) : "HTTP ".$code;
			$this->lignesMesures[] = "Requête ".$this->nom()." | $operation | tentative $tentative/".self::TENTATIVES_MAX." | "
				.number_format($duree, 2, '.', '')." s | $resultat";

			$jamaisPartie = $corps === false && (in_array(curl_errno($ch), [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true)
				|| curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME) == 0);
			$passager = $code === 429 || $jamaisPartie || ($repriseSure && ($corps === false || in_array($code, [502, 503, 504], true)));
			if (!$passager || $tentative >= self::TENTATIVES_MAX) {
				return [$corps === false ? 0 : $code, $corps === false ? $resultat : (string)$corps];
			}
			sleep($code === 429 ? 8 : 3);
		}
	}

	private function preparer(string $methode, string $url, array $options): \CurlHandle {
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_CUSTOMREQUEST => $methode,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_CONNECTTIMEOUT => 10,
		]);
		$entetes = ['Accept: application/json'];
		if (isset($options['auth'])) {
			curl_setopt($ch, CURLOPT_USERPWD, $options['auth'][0].':'.$options['auth'][1]);
		}
		if (isset($options['porteur'])) {
			$entetes[] = 'Authorization: Bearer '.$options['porteur'];
		}
		if (isset($options['formulaire'])) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($options['formulaire']));
		}
		if (isset($options['json'])) {
			$entetes[] = 'Content-Type: application/json';
			curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($options['json'], JSON_UNESCAPED_UNICODE));
		}
		curl_setopt($ch, CURLOPT_HTTPHEADER, $entetes);
		return $ch;
	}

	/**
	 * L'erreur d'une réponse refusée, telle qu'on la journalise : le code HTTP et ce que le fournisseur en dit, numéros
	 * masqués.
	 */
	protected function refuser(string $operation, int $code, string $corps): string {
		$donnees = json_decode($corps, true);
		$detail = $code === 0 ? $corps : '';
		if (is_array($donnees)) {
			$detail = $donnees['message'] ?? $donnees['errors'][0]['detail'] ?? $donnees['errors'][0]['title'] ?? $donnees['error'] ?? '';
		}
		$message = self::PREFIXE_ERREUR.$this->comite->fournisseur." $operation : HTTP $code";
		if (is_string($detail) && $detail !== '') {
			$message .= " (".Fournisseur::masquerNumeros(mb_substr($detail, 0, 200)).")";
		}
		$this->noterErreur($message);
		return $message;
	}

	protected function refusDesIdentifiants(): string {
		return sprintf(_("%s refuse l'identifiant ou le secret. Vérifiez-les dans « Éditer informations utilisateur »."), $this->nom());
	}

	protected function diagnosticBon(): string {
		return sprintf(_("La configuration est valide : %s accepte les identifiants."), $this->nom());
	}

	/**
	 * Télécharge un enregistrement, en https, depuis un hôte du fournisseur seulement. Le secret n'est envoyé qu'à
	 * un hôte qui l'attend (cURL ne le transmet pas à un autre hôte lors d'une redirection).
	 */
	protected function telecharger(string $url, array $hotesPermis, array $options = []): ?string {
		$parties = parse_url($url);
		$hote = strtolower($parties['host'] ?? '');
		if (($parties['scheme'] ?? '') !== 'https' || !self::hotePermis($hote, $hotesPermis)) {
			$this->noterErreur(self::PREFIXE_ERREUR.$this->comite->fournisseur." enregistrement : adresse refusée (hôte $hote)");
			return null;
		}
		$son = '';
		$ch = $this->preparer('GET', $url, $options);
		curl_setopt_array($ch, [
			CURLOPT_HTTPHEADER => isset($options['porteur']) ? ['Authorization: Bearer '.$options['porteur']] : [],
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_WRITEFUNCTION => function ($ch, string $morceau) use (&$son): int {
				$son .= $morceau;
				// Une longueur différente de celle reçue arrête le transfert
				return strlen($son) > self::TAILLE_MAX_ENREGISTREMENT ? 0 : strlen($morceau);
			},
		]);
		$reussi = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$this->nbRequetes++;
		if ($reussi === false || $code !== 200 || $son === '') {
			$this->noterErreur(self::PREFIXE_ERREUR.$this->comite->fournisseur." enregistrement : téléchargement raté (HTTP $code)");
			return null;
		}
		return $son;
	}

	// « .signalwire.com » permet tout sous-domaine ; « api.twilio.com » cet hôte seul
	protected static function hotePermis(string $hote, array $permis): bool {
		foreach ($permis as $motif) {
			if ($hote === $motif || (str_starts_with($motif, '.') && str_ends_with($hote, $motif))) {
				return true;
			}
		}
		return false;
	}

	// --- Journal et mesures ---

	public function journaliserDans(JournalDeTache $journal): void {
		$this->journalOperation = $journal;
	}

	public function noterErreur(string $message): void {
		$ligne = date('d-m-Y H:i:s')." : ".$message;
		if ($this->journalOperation !== null) {
			$this->journalOperation->writelinetolog($ligne);
			return;
		}
		(new Journal("appels", $this->comite->idComite(), (string)$this->comite->username))->ecrire($ligne);
	}

	public function nbRequetes(): int {
		return $this->nbRequetes;
	}

	public function ecrireMesuresAuJournal(JournalDeTache $journal, float $secondesTotalComite): void {
		foreach ($this->lignesMesures as $ligne) {
			$journal->writelinetolog($ligne);
		}
		$journal->writelinetolog("Nbre de requêtes vers ".$this->nom()." pour ce comité= ".$this->nbRequetes);
		$journal->writelinetolog("Temps dans ".$this->nom()." : ".number_format($this->secondes, 2, '.', '')
			." s | Temps total du comité : ".number_format($secondesTotalComite, 2, '.', '')." s");
	}
}
