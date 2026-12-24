<?php
/**
 * La requête HTTP d'un fournisseur « servi » vers appel.php, telle que reçue : la signature porte sur l'adresse et le
 * corps exacts.
 */
class RequeteAppel {
	/**
	 * @param string $url l'adresse appelée, avec sa requête : https://hote/chemin/appel.php?u=2&cle=...
	 * @param array $entetes noms en minuscules => valeur
	 * @param array $champs le corps d'un POST de formulaire : nom => valeur, ou liste de valeurs d'un nom répété
	 * @param array $adresse les paramètres de l'adresse
	 */
	public function __construct(
		public readonly string $methode,
		public readonly string $url,
		public readonly array $entetes,
		public readonly array $champs,
		public readonly array $adresse,
	) {}

	public static function depuis(array $serveur, string $corps): self {
		$entetes = [];
		foreach ($serveur as $nom => $valeur) {
			if (str_starts_with($nom, 'HTTP_')) {
				$entetes[strtolower(str_replace('_', '-', substr($nom, 5)))] = (string)$valeur;
			}
		}
		// Toujours https : c'est l'adresse publique, celle que le fournisseur a appelée, même derrière un proxy
		$url = 'https://'.($serveur['HTTP_HOST'] ?? '').($serveur['REQUEST_URI'] ?? '');
		return new self(
			strtoupper($serveur['REQUEST_METHOD'] ?? 'GET'),
			$url,
			$entetes,
			self::lireFormulaire($corps),
			self::lireFormulaire($serveur['QUERY_STRING'] ?? ''),
		);
	}

	// Sans parse_str(), qui change les noms : la signature porte sur les noms tels qu'envoyés
	private static function lireFormulaire(string $texte): array {
		$champs = [];
		foreach (explode('&', $texte) as $paire) {
			if ($paire === '') {
				continue;
			}
			[$nom, $valeur] = array_pad(explode('=', $paire, 2), 2, '');
			$nom = urldecode($nom);
			$valeur = urldecode($valeur);
			if (!array_key_exists($nom, $champs)) {
				$champs[$nom] = $valeur;
			} else {
				$champs[$nom] = [...(array)$champs[$nom], $valeur];
			}
		}
		return $champs;
	}

	// Un paramètre du fournisseur : dans le corps d'un POST, ou dans l'adresse d'un GET
	public function parametre(string $nom): string {
		$valeur = $this->champs[$nom] ?? $this->adresse[$nom] ?? '';
		return is_array($valeur) ? (string)reset($valeur) : $valeur;
	}

	// Un paramètre que SwitchBoard a mis dans l'adresse : jamais lu dans le corps
	public function deLAdresse(string $nom): string {
		$valeur = $this->adresse[$nom] ?? '';
		return is_array($valeur) ? '' : $valeur;
	}

	public function entete(string $nom): string {
		return $this->entetes[strtolower($nom)] ?? '';
	}
}
