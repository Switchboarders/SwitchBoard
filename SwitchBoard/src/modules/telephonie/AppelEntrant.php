<?php
/**
 * Un appel chez un fournisseur « servi » : à chaque étape, le fournisseur demande à appel.php quoi faire.
 *
 * 1. L'appel arrive : tous les répondants de garde sonnent en même temps.
 * 2. Celui qui décroche entend une annonce et fait le 1 pour accepter (si le réglage le demande).
 * 3. La sonnerie finie sans que personne n'ait accepté : si quelqu'un a décroché sans faire le 1 (souvent sa propre
 *    messagerie, qui fait alors taire les autres téléphones chez certains fournisseurs), les autres sont essayés un à un.
 * 4. Sinon, l'appelant laisse un message, envoyé par courriel au comité puis effacé chez le fournisseur.
 *
 * La classe ne lit pas $_GET ni $_POST et n'affiche rien : elle reçoit une RequeteAppel et retourne une ReponseAppel.
 */
class AppelEntrant {
	private DatabaseManager $bd;
	private InformationsUtilisateur $comite;
	private ClientServi $client;
	private RequeteAppel $requete;

	public function __construct(DatabaseManager $bd) {
		$this->bd = $bd;
	}

	/**
	 * L'adresse à inscrire chez le fournisseur ($etape vide), ou celle d'une étape de l'appel.
	 */
	public static function adresse(string $base, int $iduser, string $cle, array $etape = []): string {
		return $base.'?'.http_build_query(['u' => $iduser, 'cle' => $cle] + $etape);
	}

	public function traiter(RequeteAppel $requete): ReponseAppel {
		$refus = new ReponseAppel(403, 'Refusé', 'text/plain; charset=utf-8');
		$iduser = (int)$requete->deLAdresse('u');
		$cle = $requete->deLAdresse('cle');
		$acces = $iduser > 0 ? $this->bd->lireAccesAppel($iduser) : null;
		if ($acces === null || !Fournisseur::estServi($acces['fournisseur']) || $acces['cleappel'] === ''
			|| !hash_equals($acces['cleappel'], $cle)) {
			return $refus;
		}
		$this->requete = $requete;
		$this->comite = new InformationsUtilisateur($iduser, true);
		Langue::appliquer($this->comite->language);
		$client = FabriqueTelephonie::client($this->comite);
		if (!$client instanceof ClientServi || !$client->signatureValide($requete)) {
			$this->noter(_("Requête refusée : signature absente ou fausse."));
			return $refus;
		}
		$this->client = $client;

		return match ($requete->deLAdresse('e')) {
			'' => $this->arrivee(),
			'filtrer' => $this->filtrer(),
			'passer' => $this->passer(),
			'choix' => $this->choisir(),
			'suite' => $this->suite(),
			'message' => $this->messageVocal(),
			'merci' => $this->xml($this->client->xmlMerci(_("Merci, au revoir."), $this->langueParlee())),
			default => $refus,
		};
	}

	private function arrivee(): ReponseAppel {
		$appel = $this->client->lireAppel($this->requete);
		if ($appel['idappel'] === '' || strlen($appel['idappel']) > 100) {
			return new ReponseAppel(400, 'Appel sans identifiant', 'text/plain; charset=utf-8');
		}
		$this->bd->noterAppelServi($this->iduser(), $appel['idappel'], $appel['appelant']);
		$membres = $this->membres();
		if ($membres === []) {
			$this->noter(_("Appel reçu, personne de garde : boîte vocale."));
			return $this->messagerie($appel['idappel']);
		}
		$this->noter(sprintf(_("Appel reçu : %d répondant(s) sonnent."), count($membres)));
		return $this->sonner($membres, array_keys($membres), 0, $appel['idappel']);
	}

	/**
	 * Les répondants de garde, dans l'ordre de l'agenda.
	 */
	private function membres(): array {
		return $this->bd->getListeConservee($this->iduser())['membres'] ?? [];
	}

	// Faux si personne n'a à faire le 1 : le fournisseur relie alors directement celui qui décroche
	private function filtrage(array $membres): bool {
		return in_array(1, array_column($membres, 'pressone'), true);
	}

	/**
	 * Fait sonner les membres de ces rangs ensemble. $tour : 0 pour tous ; N pour le seul membre de rang N-1.
	 */
	private function sonner(array $membres, array $rangs, int $tour, string $idappel): ReponseAppel {
		$filtrage = $this->filtrage($membres);
		$destinataires = [];
		$duree = 0;
		foreach ($rangs as $rang) {
			$membre = $membres[$rang];
			$urlFiltre = null;
			if ($filtrage) {
				$etape = ($membre['pressone'] || $this->client->confirmationNative()) ? 'filtrer' : 'passer';
				$urlFiltre = $this->urlEtape(['e' => $etape, 'appel' => $idappel, 'm' => $rang]);
			}
			$destinataires[] = ['numero' => Fournisseur::e164($membre['phonenumber']), 'urlfiltre' => $urlFiltre];
			// Une seule durée pour une sonnerie commune : la plus longue
			$duree = max($duree, $membre['ringtime']);
		}
		$duree = max(5, min(GroupeSonnerie::DUREE_SONNERIE_MAX, $duree));
		return $this->xml($this->client->xmlSonner($destinataires, Fournisseur::e164($this->comite->didnumber), $duree,
			$this->urlEtape(['e' => 'suite', 'appel' => $idappel, 'tour' => $tour])));
	}

	// Un répondant décroche : l'annonce, puis le 1
	private function filtrer(): ReponseAppel {
		$this->bd->noterDecroche($this->iduser(), $this->requete->deLAdresse('appel'), $this->rangFiltre());
		return $this->xml($this->client->xmlFiltrer(_("Appel de la ligne d'aide. Faites le 1 pour accepter."), $this->langueParlee(),
			$this->urlEtape(['e' => 'choix', 'appel' => $this->requete->deLAdresse('appel')])));
	}

	/**
	 * Le rang du répondant qui a décroché. Plivo n'a qu'une adresse pour tous : on le reconnaît au numéro appelé s'il
	 * est donné, sinon null.
	 */
	private function rangFiltre(): ?int {
		if (!$this->client->confirmationNative()) {
			return (int)$this->requete->deLAdresse('m');
		}
		$appele = $this->requete->parametre('DialBLegTo') ?: $this->requete->parametre('To');
		foreach ($this->membres() as $rang => $membre) {
			if (Fournisseur::e164($membre['phonenumber']) === Fournisseur::e164($appele)) {
				return $rang;
			}
		}
		return null;
	}

	// Un répondant qui n'a pas à faire le 1, pendant qu'un autre le doit
	private function passer(): ReponseAppel {
		$this->bd->noterAccepte($this->iduser(), $this->requete->deLAdresse('appel'));
		return $this->xml($this->client->xmlAccepter());
	}

	private function choisir(): ReponseAppel {
		if ($this->client->lireAppel($this->requete)['chiffre'] !== '1') {
			return $this->xml($this->client->xmlRaccrocher());
		}
		$this->bd->noterAccepte($this->iduser(), $this->requete->deLAdresse('appel'));
		return $this->xml($this->client->xmlAccepter());
	}

	// La sonnerie d'un tour est finie
	private function suite(): ReponseAppel {
		$idappel = $this->requete->deLAdresse('appel');
		$tour = max(0, (int)$this->requete->deLAdresse('tour'));
		$etat = $this->bd->lireAppelServi($this->iduser(), $idappel);
		$membres = $this->membres();
		// Sans filtrage fait par SwitchBoard, on se fie au fournisseur
		$seFierAuFournisseur = $this->client->confirmationNative() || !$this->filtrage($membres);
		if (($etat['accepte'] ?? false) || ($seFierAuFournisseur && $this->client->aRepondu($this->requete))) {
			return $this->xml($this->client->xmlRaccrocher());
		}
		if (($etat['decroche'] ?? false) && count($membres) > 1) {
			foreach (array_keys($membres) as $rang) {
				if ($rang >= $tour && !in_array($rang, $etat['ecartes'], true)) {
					return $this->sonner($membres, [$rang], $rang + 1, $idappel);
				}
			}
		}
		$this->noter(_("Personne n'a pris l'appel : boîte vocale."));
		return $this->messagerie($idappel);
	}

	private function messagerie(string $idappel): ReponseAppel {
		return $this->xml($this->client->xmlMessagerie(
			_("Personne n'est disponible pour le moment. Laissez un message après le signal sonore, puis raccrochez."),
			$this->langueParlee(),
			$this->urlEtape(['e' => 'merci']),
			$this->urlEtape(['e' => 'message', 'appel' => $idappel])
		));
	}

	/**
	 * Le message enregistré : envoyé en pièce jointe, puis effacé chez le fournisseur. S'il ne peut pas être envoyé, il
	 * y reste.
	 */
	private function messageVocal(): ReponseAppel {
		$fait = new ReponseAppel(204, '', 'text/plain; charset=utf-8');
		$idappel = $this->requete->deLAdresse('appel');
		$appel = $this->client->lireAppel($this->requete);
		$etat = $this->bd->lireAppelServi($this->iduser(), $idappel);
		if (($etat['messageenvoye'] ?? false) || $appel['urlenregistrement'] === ''
			|| !in_array($appel['etatenregistrement'], ['', 'completed'], true)) {
			return $fait;
		}
		$son = $this->client->telechargerEnregistrement($appel['urlenregistrement']);
		if ($son === null) {
			$this->noter(sprintf(_("Message vocal non récupéré : il reste dans le compte %s."), $this->client->nom()));
			return $fait;
		}
		if (!$this->envoyerMessage($son, $etat['appelant'] ?? '', $appel['duree'])) {
			$this->noter(sprintf(_("Message vocal non envoyé par courriel : il reste dans le compte %s."), $this->client->nom()));
			return $fait;
		}
		if ($etat !== null) {
			$this->bd->noterMessageEnvoye($this->iduser(), $idappel);
		}
		$this->noter($this->client->effacerEnregistrement($appel['idenregistrement'], $appel['idcompte'])
			? _("Message vocal envoyé par courriel.")
			: sprintf(_("Message vocal envoyé par courriel, mais pas effacé du compte %s."), $this->client->nom()));
		return $fait;
	}

	private function envoyerMessage(string $son, string $appelant, int $duree): bool {
		$courriel = new Courriel($this->comite->validationfeedbackemail);
		$lignes = [
			sprintf(_("Un message vocal a été laissé sur la ligne du comité %s."), $this->comite->username),
			sprintf(_("De : %s"), $appelant === '' ? _("numéro inconnu") : $appelant),
			sprintf(_("Reçu le : %s"), date('d-m-Y H:i')),
		];
		if ($duree > 0) {
			$lignes[] = sprintf(_("Durée : %d secondes"), $duree);
		}
		return $courriel->envoyerAvecPieceJointe(_("Message vocal"), implode("\n", $lignes)."\n",
			'message-'.date('Ymd-His').'.mp3', $son, 'audio/mpeg');
	}

	private function urlEtape(array $etape): string {
		$base = strtok($this->requete->url, '?');
		return self::adresse($base, $this->iduser(), $this->comite->cleappel, $etape);
	}

	private function langueParlee(): string {
		return $this->comite->language === 'en' ? 'en-US' : 'fr-CA';
	}

	private function iduser(): int {
		return intval($this->comite->iduser);
	}

	private function xml(string $corps): ReponseAppel {
		return new ReponseAppel(200, $corps);
	}

	// Le journal des appels du comité ; jamais de numéro
	private function noter(string $message): void {
		(new Journal("appels", $this->iduser(), (string)$this->comite->username))->ecrire(date('d-m-Y H:i:s')." : ".$message);
	}
}
