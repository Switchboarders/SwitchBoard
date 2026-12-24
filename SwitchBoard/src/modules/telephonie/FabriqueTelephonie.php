<?php
/**
 * Le client du fournisseur choisi par un comité.
 */
class FabriqueTelephonie {
	public static function client(InformationsUtilisateur $comite): ClientTelephonie {
		return match (Fournisseur::lire($comite->fournisseur)) {
			Fournisseur::TWILIO => new ClientTwilio($comite),
			Fournisseur::SIGNALWIRE => new ClientSignalWire($comite),
			Fournisseur::TELNYX => new ClientTelnyx($comite),
			Fournisseur::PLIVO => new ClientPlivo($comite),
			default => new ClientVoipms($comite),
		};
	}
}
