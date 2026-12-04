<?php
// Test du calcul des coûts par DID (CoutsDid::buildReport()), étape des transactions : un crédit
// (recharge par carte ou PayPal, solde d'un ancien compte versé au compte principal) n'est jamais
// un coût. Bogue corrigé le 2026-12-04 : seul le type « CC » était ignoré, et abs() faisait de tout
// autre crédit un frais partagé entre les DID (170.48 $ de crédits répartis sur 7 DID en novembre 2026).
//
// Usage : php coutsdid_test.php (aucun réseau, aucune BD)

require_once dirname(__FILE__,2).'/src/commun/lesconstantes.php';
require_once __DIR__.'/verifie.php';

// buildReport() ne lit pas les informations de l'utilisateur : un objet vide suffit
$utilisateur = (new ReflectionClass(InformationsUtilisateur::class))->newInstanceWithoutConstructor();

$dids = [
	['did' => '5145550101', 'description' => 'Ligne 1'],
	['did' => '5145550102', 'description' => 'Ligne 2'],
];
// Montants comme voip.ms les donne : frais en négatif, crédits en positif
$transactions = [
	['type' => 'DID5145550101', 'description' => 'Frais mensuel de DID', 'ammount' => '-1.1000'],
	['type' => 'DID5145550102', 'description' => 'Frais mensuel de DID', 'ammount' => '-1.1000'],
	['type' => 'FAX', 'description' => 'Frais du compte', 'ammount' => '-1.0000'],
	['type' => 'CC', 'description' => 'Recharge', 'ammount' => '25.0000'],
	['type' => 'PAYPAL', 'description' => 'Paypal Payment', 'ammount' => '30.0000'],
	['type' => 'CREDIT', 'description' => 'other', 'ammount' => '107.0100'],
	['type' => 'CREDIT', 'description' => 'other', 'ammount' => '63.4700'],
];

$rapport = (new CoutsDid($utilisateur, $dids, [], $transactions))->buildReport();
$typesPartages = array_column($rapport['shared']['otherAccountFees'], 'type');

verifie(abs($rapport['perDid']['5145550101']['rentalFees'] - 1.10) < 0.0001, "un frais mensuel de DID (négatif) va à la location de son DID, en positif");
verifie($typesPartages === ['FAX'], "seul le vrai frais (négatif) est dans les frais partagés (".implode(', ', $typesPartages).")");
verifie(!in_array('CREDIT', $typesPartages, true) && !in_array('PAYPAL', $typesPartages, true) && !in_array('CC', $typesPartages, true),
	"aucun crédit (CC, PAYPAL, CREDIT) dans les frais partagés");
verifie(abs($rapport['shared']['otherAccountFeesTotal'] - 1.00) < 0.0001, "frais partagés : 1.00 $, sans les crédits");
verifie(abs($rapport['shared']['perDidShare'] - 0.50) < 0.0001, "part de chaque DID : 0.50 $ (1.00 $ sur 2 DID)");
verifie(abs($rapport['grandTotal'] - 3.20) < 0.0001, "coût total du compte : 3.20 $ (2 locations et le frais partagé), sans les crédits");

// Un compte sans aucun frais, seulement des crédits : rien à partager
$rapport = (new CoutsDid($utilisateur, $dids, [], [['type' => 'CREDIT', 'description' => 'other', 'ammount' => '50.0000']]))->buildReport();
verifie($rapport['shared']['otherAccountFees'] === [] && $rapport['grandTotal'] == 0.0, "seulement un crédit : aucun frais, coût total nul");

echo $echecs === 0 ? "\nTous les tests passent.\n" : "\n$echecs test(s) en échec.\n";
exit($echecs === 0 ? 0 : 1);
