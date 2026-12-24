<?php
/**
 * L'équivalent du groupe de sonnerie chez un fournisseur « servi » : la liste des répondants de garde est gardée dans
 * la BD (ringgroupstate et ringgroupmember), et AppelEntrant la fait sonner à chaque appel. Rien n'est envoyé au
 * fournisseur.
 *
 * Comme GroupeSonnerie, la classe n'écrit pas à l'écran : elle passe par $dire.
 */
class GroupeSonnerieServi implements GroupeDeSonnerie {
	// Le plus que les fournisseurs font sonner à la fois
	const MEMBRES_MAX = 10;

	private InformationsUtilisateur $comite;
	private DatabaseManager $bd;
	/** @var callable(string): void */
	private $dire;
	private bool $aTente = false;
	private ?string $echec = null;
	private string $modePassage = "";

	public function __construct(InformationsUtilisateur $comite, DatabaseManager $bd, callable $dire) {
		$this->comite = $comite;
		$this->bd = $bd;
		$this->dire = $dire;
	}

	public function mettreAJour($iduser, $participantslist, $phonenumberlist, array $reglageslist = [], bool $forcerResynchronisation = false) {
		$this->aTente = true;
		$membres = [];
		$reglageslist = array_values($reglageslist);
		foreach (array_values($phonenumberlist) as $i => $numero) {
			// Le même numéro deux fois dans l'agenda ne sonne qu'une fois
			$membres[(string)$numero] ??= [
				'phonenumber' => (string)$numero,
				'forwardingid' => '',
				'ringtime' => intval($reglageslist[$i]['ringtime'] ?? GroupeSonnerie::DUREE_SONNERIE_DEFAUT),
				'pressone' => intval($reglageslist[$i]['pressone'] ?? GroupeSonnerie::FAIRE_LE_1_DEFAUT),
			];
		}
		$membres = array_values($membres);
		$enTrop = array_slice($membres, self::MEMBRES_MAX);
		$membres = array_slice($membres, 0, self::MEMBRES_MAX);
		// La liste est gardée même si le compte est incomplet : elle sert dès qu'il est rempli
		$this->echec = $this->configurationIncomplete();

		$conservee = $this->bd->getListeConservee($iduser);
		if (!$forcerResynchronisation && $conservee !== null && $this->memesRepondants($conservee['membres'], $membres)) {
			$this->modePassage = _("aucun changement de répondants");
			$this->bd->purgerAppelsServis();
			return $this->echec ?? _("aucun changement");
		}
		$this->modePassage = _("liste des répondants enregistrée pour les prochains appels");
		if (!$this->bd->enregistrerListeConservee($iduser, $this->comite->voipmsusername, $this->comite->ringgroupname, $membres, true, false)) {
			$this->echec = _("la liste des répondants n'a pas pu être enregistrée");
		}
		$this->bd->purgerAppelsServis();
		if ($this->echec !== null) {
			($this->dire)($this->echec."<br>\n");
			return $this->echec;
		}
		if ($enTrop !== []) {
			$caches = array_map(fn(array $membre) => "…".substr($membre['phonenumber'], -4), $enTrop);
			return "success ".sprintf(_("(%d numéros au plus sonnent : %s ne sonneront pas)"), self::MEMBRES_MAX, implode(", ", $caches));
		}
		return "success";
	}

	private function configurationIncomplete(): ?string {
		$complet = Fournisseur::compteComplet($this->comite) && $this->comite->didnumber !== '' && $this->comite->cleappel !== '';
		return $complet ? null : sprintf(_("Compte %s incomplet : les appels ne peuvent pas être servis. Remplissez « Informations du compte »."),
			Fournisseur::nom($this->comite->fournisseur));
	}

	private function memesRepondants(array $conserves, array $membres): bool {
		$cle = fn(array $un) => $un['phonenumber'].",".intval($un['ringtime']).",".intval($un['pressone']);
		return array_map($cle, $conserves) === array_map($cle, $membres);
	}

	public function aTente(): bool {
		return $this->aTente;
	}

	public function echec(): ?string {
		return $this->echec;
	}

	public function modePassage(): string {
		return $this->modePassage;
	}

	// Aucun renvoi d'appel à créer chez ces fournisseurs
	public function renvoisManquants(): array {
		return [];
	}

	public function lireRenvoisDuComite(): ?array {
		$conservee = $this->bd->getListeConservee($this->comite->idComite());
		return array_map(fn(array $membre) => ['phone_number' => $membre['phonenumber']], $conservee['membres'] ?? []);
	}
}
