<?php

/**
 * Choix de l'agenda des répondants d'un comité : celui que SwitchBoard Chat tient, ou son adresse (URL).
 *
 * La case n'est enregistrée qu'une fois l'agenda du robot prêt : un agenda vide pris pour le bon retirerait tous les
 * répondants au passage suivant du cron.
 */
class AgendaSbchat {
	public function __construct(private ClientSwitchBoardChat $client, private DatabaseManager $bd) {}

	/**
	 * Ne fait quelque chose que si la case change : réenregistrer la page ne touche jamais à l'agenda.
	 *
	 * @param array $sbchat la ligne de la table sbchat du comité, jeton déchiffré
	 * @param bool $utiliser la case cochée
	 * @param bool $copier copier dans l'agenda du robot les événements de l'adresse actuelle
	 * @return string[] ce qu'il faut dire à la personne
	 */
	public function choisir(int $iduser, array $sbchat, string $nom, bool $utiliser, bool $copier): array {
		if ($utiliser === !empty($sbchat['sbchatagendaintegre'])) {
			return [];
		}
		$jeton = (string)$sbchat['sbchatapitoken'];
		if (!$utiliser) {
			// Revenir à l'URL ne dépend pas du robot : c'est justement quand il est en panne qu'on peut le vouloir
			$this->client->utiliserAgenda($jeton, false);
			$this->bd->definirAgendaIntegre($iduser, false);
			return [_("SwitchBoard lit de nouveau l'URL de l'agenda.")];
		}
		$etat = $this->client->etatAgenda($jeton);
		if ($etat === null) {
			return [_("SwitchBoard Chat ne répond pas : le choix de l'agenda n'a pas changé.")];
		}
		$adresse = (string)($sbchat['sbchatcalendarurl'] ?? '');
		// Une copie demandée sans URL laisserait un agenda vide, et personne de garde
		if ($copier && $adresse === '' && (int)($etat['stored'] ?? 0) === 0) {
			return [_("Aucune URL à copier : indiquez-la, ou décochez la copie pour commencer avec un agenda vide. Le choix de l'agenda n'a pas changé.")];
		}
		if (!$this->client->utiliserAgenda($jeton, true, $nom)) {
			return [_("SwitchBoard Chat n'a pas pu préparer l'agenda : le choix n'a pas changé.")];
		}
		$messages = [];
		if ($copier && $adresse !== '') {
			$copie = $this->client->importerAgenda($jeton, $adresse);
			if ($copie === null || !$copie['ok']) {
				// L'agenda créé à l'instant et resté vide est refermé : personne ne doit s'y céduler pour rien
				if (empty($etat['provider'])) {
					$this->client->utiliserAgenda($jeton, false);
				}
				return [sprintf(_("La copie de l'agenda a échoué : %s SwitchBoard continue de lire l'URL."), $this->raison($copie['message'] ?? ''))];
			}
			$messages = $this->bilanDeLaCopie((array)json_decode($copie['message'], true), (string)parse_url($adresse, PHP_URL_HOST));
		}
		$this->bd->definirAgendaIntegre($iduser, true);
		$messages[] = _("SwitchBoard lit maintenant l'agenda de SwitchBoard Chat.");
		return $messages;
	}

	/**
	 * Les administrateurs de la cédule du comité, tels que tapés. Le robot refuse la liste entière si un nom n'est
	 * pas un compte : une faute de frappe ne doit pas passer pour enregistrée.
	 *
	 * @return string[] ce qu'il faut dire à la personne
	 */
	public function nommerAdmins(array $sbchat, string $saisie): array {
		$noms = preg_split('/[\s,;]+/', $saisie, -1, PREG_SPLIT_NO_EMPTY);
		$reponse = $this->client->definirAdmins((string)$sbchat['sbchatapitoken'], $noms);
		if ($reponse === null) {
			return [_("SwitchBoard Chat ne répond pas : les administrateurs n'ont pas changé.")];
		}
		if (!$reponse['ok']) {
			[$code, $inconnus] = array_pad(explode(':', $reponse['message'], 2), 2, '');
			return [$code === 'unknown_account'
				? sprintf(_("Aucun compte de ce nom : %s. Les administrateurs n'ont pas changé."), $inconnus)
				: _("SwitchBoard Chat a refusé la liste : les administrateurs n'ont pas changé.")];
		}
		$retenus = (array)json_decode($reponse['message'], true);
		return [$retenus === []
			? _("La cédule de ce comité n'a plus d'administrateur.")
			: sprintf(_("Administrateurs de la cédule : %s"), implode(', ', $retenus))];
	}

	/** @return string[] */
	private function bilanDeLaCopie(array $bilan, string $source): array {
		$messages = [sprintf(_("Événements copiés de %s : %d."), $source, (int)($bilan['events'] ?? 0))];
		if (!empty($bilan['skipped_total'])) {
			$titres = implode(', ', array_map(fn($laisse) => (string)$laisse['title'], (array)($bilan['skipped'] ?? [])));
			$messages[] = sprintf(_("Laissés de côté, car le titre n'est pas un nom de répondant (%d) : %s"), (int)$bilan['skipped_total'], $titres);
		}
		return $messages;
	}

	// Les codes viennent de switchboard-chat (src/schedule/import.rs)
	private function raison(string $code): string {
		return match ($code) {
			'bad_address' => _("l'URL doit commencer par https://."),
			'private_address' => _("l'URL mène à un réseau privé."),
			'unreachable' => _("l'URL ne répond pas."),
			'not_a_calendar' => _("l'URL ne donne pas un agenda."),
			'nothing_found' => _("aucun événement n'a pour titre un nom de répondant."),
			'too_large' => _("l'agenda est trop gros."),
			default => _("SwitchBoard Chat a refusé la demande."),
		};
	}
}
