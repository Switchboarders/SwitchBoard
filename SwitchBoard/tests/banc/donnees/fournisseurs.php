<?php
// Les comptes inventés du banc chez les fournisseurs « servis ». faux/fournisseurs.php refuse tout autre secret.
const COMPTES_SERVIS = [
	'twilio' => ['identifiant' => 'AC00000000000000000000000000000001', 'secret' => 'banc-jeton-twilio', 'espace' => '', 'cleverification' => ''],
	'signalwire' => ['identifiant' => '11111111-2222-3333-4444-555555555555', 'secret' => 'PTbanc-jeton-signalwire', 'espace' => 'banc.signalwire.com',
		'cleverification' => 'PSKbanc-cle-de-signature'],
	'telnyx' => ['identifiant' => '', 'secret' => 'KEYbanc-cle-telnyx', 'espace' => '', 'cleverification' => ''],
	'plivo' => ['identifiant' => 'MABANC00000000000001', 'secret' => 'banc-jeton-plivo', 'espace' => '', 'cleverification' => ''],
];
// Ce que rend le téléchargement d'un message vocal
const SON_DU_BANC = "ID3\x04\x00\x00\x00\x00\x00\x00banc-son-d-un-message-vocal\xff\xfb\x90\x00";
