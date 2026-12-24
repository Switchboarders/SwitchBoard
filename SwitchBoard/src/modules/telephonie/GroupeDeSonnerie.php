<?php
/**
 * La mise à jour des répondants de garde d'un comité : chez voip.ms (GroupeSonnerie), ou dans la liste que
 * SwitchBoard sert lui-même à chaque appel (GroupeSonnerieServi).
 */
interface GroupeDeSonnerie {
	public function mettreAJour($iduser, $participantslist, $phonenumberlist, array $reglageslist = [], bool $forcerResynchronisation = false);

	// Vrai si mettreAJour() a été appelée : un agenda illisible ne tente rien
	public function aTente(): bool;

	// Pourquoi le dernier mettreAJour() a échoué, ou null s'il n'est pas en échec
	public function echec(): ?string;

	// Comment le dernier mettreAJour() s'est passé, pour le journal
	public function modePassage(): string;

	// Numéros qui ne sont pas dans le groupe malgré l'agenda
	public function renvoisManquants(): array;

	// Les numéros actuellement inscrits : [['phone_number' => ...]], ou null si la lecture a échoué
	public function lireRenvoisDuComite(): ?array;
}
