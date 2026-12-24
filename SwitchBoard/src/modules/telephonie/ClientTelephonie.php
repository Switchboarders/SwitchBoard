<?php
/**
 * Ce que SwitchBoard demande au fournisseur de téléphonie d'un comité, quel qu'il soit (voir FabriqueTelephonie).
 * ClientVoipms en fait bien plus : le groupe de sonnerie et les rapports n'existent que chez voip.ms.
 */
interface ClientTelephonie {
	/**
	 * Envoie un SMS depuis le numéro du comité. Retourne un tableau avec la clé « status » (« success » si le
	 * fournisseur l'a accepté), ou un message d'erreur (string).
	 */
	public function envoyerSms(string $numeroDestination, string $message);

	// Teste les identifiants du comité et retourne un message pour la page de diagnostic (du HTML sûr)
	public function diagnostiquer(): string;

	// Les erreurs vont dans ce journal plutôt que dans celui du comité
	public function journaliserDans(JournalDeTache $journal): void;

	public function noterErreur(string $message): void;

	public function nbRequetes(): int;

	public function ecrireMesuresAuJournal(JournalDeTache $journal, float $secondesTotalComite): void;
}
