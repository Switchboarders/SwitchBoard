<?php
/**
 * Les fournisseurs de téléphonie qu'un comité peut choisir, et ce qui les distingue.
 *
 * voip.ms tient lui-même le groupe de sonnerie (GroupeSonnerie). Les autres sont « servis » : à chaque appel, ils
 * demandent à SwitchBoard qui faire sonner (GroupeSonnerieServi garde la liste, AppelEntrant répond par appel.php).
 */
class Fournisseur {
	const VOIPMS = 'voipms';
	const TWILIO = 'twilio';
	const SIGNALWIRE = 'signalwire';
	const TELNYX = 'telnyx';
	const PLIVO = 'plivo';

	// Les clés sont les valeurs de userinfo.fournisseur ; les valeurs, les noms affichés
	const NOMS = [
		self::VOIPMS => 'voip.ms',
		self::TWILIO => 'Twilio',
		self::SIGNALWIRE => 'SignalWire',
		self::TELNYX => 'Telnyx',
		self::PLIVO => 'Plivo',
	];

	// voip.ms pour toute valeur inconnue : c'est ce que SwitchBoard a toujours fait
	public static function lire(?string $valeur): string {
		return isset(self::NOMS[(string)$valeur]) ? (string)$valeur : self::VOIPMS;
	}

	public static function nom(string $fournisseur): string {
		return self::NOMS[self::lire($fournisseur)];
	}

	public static function estServi(string $fournisseur): bool {
		return self::lire($fournisseur) !== self::VOIPMS;
	}

	public static function aEteEssaye(string $fournisseur): bool {
		return !in_array(self::lire($fournisseur), FOURNISSEURS_NON_TESTES, true);
	}

	public static function nomAvecMention(string $fournisseur): string {
		$nom = self::nom($fournisseur);
		return self::aEteEssaye($fournisseur) ? $nom : sprintf(_("%s (non testé avec l'API réelle)"), $nom);
	}

	// Telnyx s'identifie par sa seule clé d'API
	public static function identifiantRequis(string $fournisseur): bool {
		return self::lire($fournisseur) !== self::TELNYX;
	}

	// Le compte du fournisseur est-il rempli (sans le numéro de la ligne) ?
	public static function compteRempli(string $fournisseur, string $identifiant, string $secret): bool {
		return $secret !== '' && ($identifiant !== '' || !self::identifiantRequis($fournisseur));
	}

	// Tout ce qu'il faut pour parler à l'API et vérifier ses requêtes (sans le numéro de la ligne)
	public static function compteComplet(InformationsUtilisateur $comite): bool {
		if (!self::compteRempli($comite->fournisseur, $comite->voipmsusername, $comite->voipmsapipassword)) {
			return false;
		}
		return self::lire($comite->fournisseur) !== self::SIGNALWIRE
			|| (self::espaceSignalWire($comite->fournisseurespace) !== '' && $comite->cleverification !== '');
	}

	public static function messageSansRapports(string $fournisseur): string {
		return sprintf(_("Les statistiques d'appels et les rapports de coûts ne sont offerts qu'avec voip.ms (ce compte utilise %s)."), self::nom($fournisseur));
	}

	// L'identifiant va dans l'adresse des requêtes à l'API : lettres, chiffres, tiret et soulignement seulement
	public static function identifiantValide(string $identifiant): bool {
		return preg_match('/^[A-Za-z0-9_-]{1,100}$/', $identifiant) === 1;
	}

	/**
	 * L'hôte d'un espace SignalWire, à partir de « monespace », « monespace.signalwire.com » ou son adresse ; vide si
	 * ce n'en est pas un. Le secret du compte part vers cet hôte : rien d'autre que signalwire.com n'est accepté.
	 */
	public static function espaceSignalWire(string $saisie): string {
		$nom = strtolower(trim($saisie));
		$nom = preg_replace('#^https://#', '', rtrim($nom, '/'));
		$nom = preg_replace('/\.signalwire\.com$/', '', $nom);
		return preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $nom) === 1 ? $nom.'.signalwire.com' : '';
	}

	// Un numéro nord-américain de 10 ou 11 chiffres au format international (+1...)
	public static function e164(string $numero): string {
		$chiffres = preg_replace('/\D/', '', $numero);
		return (strlen($chiffres) === 10 ? '+1' : '+').$chiffres;
	}

	// Pour les journaux : seuls les quatre derniers chiffres d'un numéro restent
	public static function masquerNumeros(string $texte): string {
		return preg_replace_callback('/\+?\d{7,15}/', fn(array $trouve) => '…'.substr($trouve[0], -4), $texte);
	}
}
