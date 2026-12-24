<?php
/**
 * SignalWire : la même API et le même XML que Twilio (« Compatibility API »), sur l'hôte de l'espace du compte. Les
 * requêtes sont signées avec la « Signing Key » du projet, pas avec le jeton de l'API.
 *
 * Documentation : https://signalwire.com/docs/compatibility-api
 */
class ClientSignalWire extends ClientTwilio {

	protected function urlCompte(): string {
		// Revérifié ici : le secret part vers cet hôte
		return 'https://'.Fournisseur::espaceSignalWire($this->comite->fournisseurespace)
			.'/api/laml/2010-04-01/Accounts/'.$this->comite->voipmsusername;
	}

	protected function suffixe(): string {
		return '';
	}

	protected function enteteSignature(RequeteAppel $requete): string {
		return $requete->entete('x-signalwire-signature') ?: $requete->entete('x-twilio-signature');
	}

	protected function cleSignature(): string {
		return $this->comite->cleverification;
	}

	protected function hotesEnregistrement(): array {
		return ['.signalwire.com'];
	}
}
