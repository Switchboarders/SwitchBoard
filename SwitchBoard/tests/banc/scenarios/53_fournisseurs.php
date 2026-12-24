#!/usr/bin/env php
<?php
// Les fournisseurs autres que voip.ms (Twilio, SignalWire, Telnyx, Plivo) de bout en bout : le vrai cron garde la liste
// des répondants, le faux opérateur appelle appel.php et exécute le XML reçu, les rappels partent chez le fournisseur.
// Les API sont simulées d'après la documentation (faux/fournisseurs.php) : aucune n'a été essayée pour vrai.
require_once '/banc/commun/banc.php';
require_once '/banc/commun/operateur.php';
require_once '/banc/donnees/fournisseurs.php';

const AUTONOME = 2;
const MEMBRE1 = 4;
const JEAN = '+15145550111';
const MARIE = '+15145550112';
const LIGNE = '+15145550101';
const APPELANT = '+14385550199';
const CLE = '0123456789abcdef0123456789abcdef';
const BASE_APPEL = 'https://switchboard.banc.test/SwitchBoard/SwitchBoard/src/appel.php';
const HOTES = ['twilio' => 'api.twilio.com', 'signalwire' => 'banc.signalwire.com', 'telnyx' => 'api.telnyx.com', 'plivo' => 'api.plivo.com'];
const NOMS = ['twilio' => 'Twilio', 'signalwire' => 'SignalWire', 'telnyx' => 'Telnyx', 'plivo' => 'Plivo'];

function adresseAppel(): string {
	return AppelEntrant::adresse(BASE_APPEL, AUTONOME, CLE);
}

// Une BD neuve où le comité autonome utilise ce fournisseur. Retourne le compte.
function choisirFournisseur(string $fournisseur, int $pressone = 1): array {
	repartirAZero();
	sonnerieSeulementPour([AUTONOME]);
	$compte = COMPTES_SERVIS[$fournisseur];
	$crypto = new Chiffrement();
	$secret = $crypto->encrypt($compte['secret']);
	$cle = $crypto->encrypt(CLE);
	$verification = $compte['cleverification'] === '' ? '' : $crypto->encrypt($compte['cleverification']);
	// La connexion doit rester ouverte tant que la requête préparée sert
	$bd = connexionBD();
	$requete = $bd->prepare('UPDATE userinfo SET fournisseur = ?, fournisseurespace = ?, voipmsusername = ?, voipmsapipassword = ?, cleappel = ?,'
		.' cleverification = ?, pressone = ?, ringtime = 20 WHERE iduser = '.AUTONOME);
	$requete->bind_param('ssssssi', $fournisseur, $compte['espace'], $compte['identifiant'], $secret, $cle, $verification, $pressone);
	$requete->execute();
	return $compte;
}

function quart(string $nom, string $telephone, int $debut, int $fin): array {
	return ['nom' => $nom, 'description' => $telephone, 'debut' => $debut, 'fin' => $fin];
}
function agendaDeGarde(string ...$numeros): void {
	$quarts = [];
	foreach ($numeros as $i => $numero) {
		$quarts[] = quart("Répondant $i", $numero, time() - 3600, time() + 3600);
	}
	ecrireAgenda('autonome', $quarts);
}
function passageDuCron(): array {
	viderJournalFaux();
	return lancerCron('refreshallringgroups.php');
}
function listeGardee(): array {
	ob_start();
	$liste = (new DatabaseManager())->getListeConservee(AUTONOME);
	ob_end_clean();
	return array_column($liste['membres'] ?? [], 'phonenumber');
}
function requetesVers(string $hote, string $methode, string $motif = ''): array {
	return array_values(array_filter(journalFaux($hote), fn($r) => $r['methode'] === $methode && str_contains($r['chemin'], $motif)));
}
// La pièce jointe d'un courriel, décodée
function pieceJointe(string $courriel): ?string {
	$partie = preg_split('/Content-Disposition: attachment; filename="message-[\d-]+\.mp3"\s*\n/', $courriel);
	if (count($partie) !== 2) {
		return null;
	}
	return base64_decode(preg_replace('/\s+/', '', strtok($partie[1], '-')), true) ?: null;
}
function journalDesAppels(): string {
	return implode('', array_map('file_get_contents', glob(APPLI.'/logs/*appels*')));
}
function genres(FauxOperateur $operateur): array {
	return array_column($operateur->faits, 0);
}

// --- Les signatures de l'application sont celles des SDK officiels ---
repartirAZero();
$ecarts = ['twilio' => 0, 'plivo' => 0];
$alea = function (string $alphabet, int $longueur): string {
	$texte = '';
	for ($i = 0; $i < $longueur; $i++) {
		$texte .= $alphabet[random_int(0, strlen($alphabet) - 1)];
	}
	return $texte;
};
for ($essai = 0; $essai < 500; $essai++) {
	$champs = [];
	for ($i = random_int(1, 6); $i > 0; $i--) {
		$champs[$alea('ABCDEFabcdef', random_int(1, 8))] = $alea('abc XYZ0123456789+-_:/.?&=', random_int(0, 20));
	}
	$url = AppelEntrant::adresse(BASE_APPEL, random_int(1, 99), $alea('0123456789abcdef', 32), random_int(0, 1) ? ['e' => 'suite', 'tour' => random_int(0, 9)] : []);
	$cle = $alea('0123456789abcdef', 32);
	if (ClientTwilio::signature($url, $champs, $cle) !== (new \Twilio\Security\RequestValidator($cle))->computeSignature($url, $champs)) {
		$ecarts['twilio']++;
	}
	if (ClientPlivo::signature('POST', $url, $champs, '12345', $cle) !== FauxOperateur::signaturePlivo($url, $champs, '12345', $cle)) {
		$ecarts['plivo']++;
	}
}
verifie($ecarts === ['twilio' => 0, 'plivo' => 0], "signatures : identiques à celles des SDK de Twilio et de Plivo sur 500 requêtes au hasard (".json_encode($ecarts).")");

foreach (array_keys(HOTES) as $fournisseur) {
	$nom = NOMS[$fournisseur];
	$hote = HOTES[$fournisseur];
	$signe = $fournisseur !== 'telnyx';
	echo "\n--- $nom ---\n";
	$compte = choisirFournisseur($fournisseur);

	// --- Le cron garde la liste, sans rien envoyer ---
	agendaDeGarde('514-555-0111', '514-555-0112');
	$cron = passageDuCron();
	verifie(listeGardee() === ['5145550111', '5145550112'], "$nom, cron : les deux répondants de garde sont dans la liste (".implode(',', listeGardee()).")");
	verifie(journalFaux('voip.ms') === [] && journalFaux($hote) === [], "$nom, cron : aucune requête à voip.ms ni au fournisseur");
	verifie(str_contains($cron['sortie'], 'success') && courriels() === [], "$nom, cron : réussi, sans courriel");
	verifie(pingsSignalDeVie('ringgroup') === ['/banc-ringgroup'], "$nom, cron : le signal de vie part");
	passageDuCron();
	verifie(listeGardee() === ['5145550111', '5145550112'], "$nom, cron : un second passage ne change rien");

	// --- Les deux sonnent ; Jean accepte ---
	$operateur = new FauxOperateur($fournisseur, $compte, [JEAN => 'accepte', MARIE => 'absent']);
	$operateur->appeler(adresseAppel(), APPELANT);
	$sonneries = $operateur->faitsDe('sonne');
	verifie(array_unique($operateur->codes) === [200], "$nom, appel : toutes les réponses sont 200 (".implode(',', $operateur->codes).")");
	verifie(count($sonneries) === 1 && $sonneries[0][1] === [JEAN, MARIE], "$nom, appel : Jean et Marie sonnent ensemble");
	verifie(($sonneries[0][2] ?? '') === LIGNE && ($sonneries[0][3] ?? 0) === 20, "$nom, appel : le numéro de la ligne comme afficheur, 20 s de sonnerie");
	verifie(array_column($operateur->faitsDe('relie'), 1) === [JEAN], "$nom, appel : Jean fait le 1 et prend l'appel");
	verifie(str_contains($operateur->faitsDe('annonce')[0][2] ?? '', 'Faites le 1'), "$nom, appel : l'annonce demande de faire le 1");
	verifie(!in_array('enregistre', genres($operateur), true), "$nom, appel pris : pas de boîte vocale");

	// --- La messagerie de Jean décroche ; Marie accepte ---
	$operateur = new FauxOperateur($fournisseur, $compte, [JEAN => 'decroche', MARIE => 'accepte']);
	$operateur->appeler(adresseAppel(), APPELANT);
	verifie(array_column($operateur->faitsDe('relie'), 1) === [MARIE], "$nom, messagerie de Jean : Marie prend quand même l'appel");
	$attendu = $fournisseur === 'plivo' ? [[JEAN, MARIE]] : [[JEAN, MARIE], [MARIE]];
	verifie(array_column($operateur->faitsDe('sonne'), 1) === $attendu, "$nom, messagerie de Jean : sonneries ".json_encode(array_column($operateur->faitsDe('sonne'), 1)));
	verifie(!in_array('enregistre', genres($operateur), true), "$nom, messagerie de Jean : pas de boîte vocale");

	// --- Deux messageries : boîte vocale de la ligne, envoyée par courriel puis effacée ---
	viderJournalFaux();
	oublierCourriels();
	$operateur = new FauxOperateur($fournisseur, $compte, [JEAN => 'decroche', MARIE => 'decroche']);
	$operateur->appeler(adresseAppel(), APPELANT);
	verifie($operateur->faitsDe('relie') === [] && in_array('enregistre', genres($operateur), true), "$nom, deux messageries : l'appelant arrive à la boîte vocale de la ligne");
	verifie(count($operateur->faitsDe('sonne')) <= 3, "$nom, deux messageries : pas de sonneries sans fin (".count($operateur->faitsDe('sonne')).")");
	$recus = courrielsA('autonome@banc.test');
	verifie(count($recus) === 1 && pieceJointe($recus[0]) === SON_DU_BANC, "$nom, message vocal : reçu en pièce jointe, identique");
	verifie(count($recus) === 1 && str_contains($recus[0], 'De : '.($fournisseur === 'plivo' ? ltrim(APPELANT, '+') : APPELANT)), "$nom, message vocal : le courriel donne le numéro de l'appelant");
	verifie(count(array_filter(journalFaux(), fn($r) => $r['methode'] === 'DELETE' && str_contains($r['chemin'], '/Recording'))) === 1, "$nom, message vocal : effacé chez le fournisseur");

	// --- Personne ne répond ; l'appelant raccroche sans message ---
	oublierCourriels();
	$operateur = new FauxOperateur($fournisseur, $compte, []);
	$operateur->appeler(adresseAppel(), APPELANT, false);
	verifie(count($operateur->faitsDe('sonne')) === 1 && str_contains($operateur->faitsDe('dit')[0][1] ?? '', 'Laissez un message'), "$nom, personne ne répond : une sonnerie puis la boîte vocale");
	verifie(($operateur->faitsDe('dit')[0][2] ?? '') === 'fr-CA' && courriels() === [], "$nom, raccroché sans message : aucun courriel, annonce en français");

	// --- Courriel en panne : le message reste chez le fournisseur ---
	viderJournalFaux();
	touch(ETAT_BANC.'/panne-msmtp');
	$operateur = new FauxOperateur($fournisseur, $compte, []);
	$operateur->appeler(adresseAppel(), APPELANT);
	unlink(ETAT_BANC.'/panne-msmtp');
	verifie(array_filter(journalFaux(), fn($r) => $r['methode'] === 'DELETE') === [], "$nom, courriel en panne : le message n'est pas effacé");
	verifie(str_contains(journalDesAppels(), "il reste dans le compte $nom"), "$nom, courriel en panne : le journal le dit");

	// --- Sans filtrage, celui qui décroche est relié directement ---
	$compte = choisirFournisseur($fournisseur, 0);
	agendaDeGarde('514-555-0111', '514-555-0112');
	passageDuCron();
	$operateur = new FauxOperateur($fournisseur, $compte, [MARIE => 'accepte']);
	$operateur->appeler(adresseAppel(), APPELANT);
	verifie(array_column($operateur->faitsDe('relie'), 1) === [MARIE] && $operateur->faitsDe('annonce') === [] && !in_array('enregistre', genres($operateur), true),
		"$nom, sans « faire le 1 » : Marie est reliée sans annonce, pas de boîte vocale");

	// --- Personne de garde : directement la boîte vocale ---
	$compte = choisirFournisseur($fournisseur);
	agendaDeGarde();
	passageDuCron();
	$operateur = new FauxOperateur($fournisseur, $compte, [JEAN => 'accepte']);
	$operateur->appeler(adresseAppel(), APPELANT);
	verifie($operateur->faitsDe('sonne') === [] && in_array('enregistre', genres($operateur), true), "$nom, personne de garde : aucun numéro ne sonne, boîte vocale");

	// --- Refus ---
	agendaDeGarde('514-555-0111');
	passageDuCron();
	$refuse = function (string $url, string $signature = 'bonne') use ($fournisseur, $compte): int {
		$operateur = new FauxOperateur($fournisseur, $compte);
		$operateur->signature = $signature;
		return $operateur->envoyer($url, ['CallSid' => 'CAx', 'CallUUID' => 'x', 'From' => APPELANT])['code'];
	};
	verifie($refuse(AppelEntrant::adresse(BASE_APPEL, AUTONOME, str_repeat('0', 32))) === 403, "$nom, mauvaise clé : refusé");
	verifie($refuse(BASE_APPEL.'?u='.AUTONOME) === 403, "$nom, sans clé : refusé");
	verifie($refuse(AppelEntrant::adresse(BASE_APPEL, MEMBRE1, CLE)) === 403, "$nom, clé d'un autre comité : refusé");
	verifie($refuse(AppelEntrant::adresse(BASE_APPEL, 999, CLE)) === 403 && ligneDeLaBd('SELECT COUNT(*) n FROM userinfo WHERE iduser = 999')['n'] == 0,
		"$nom, comité inexistant : refusé, aucune ligne créée");
	if ($signe) {
		verifie($refuse(adresseAppel(), 'fausse') === 403, "$nom, signature d'un autre secret : refusé");
		verifie($refuse(adresseAppel(), 'absente') === 403, "$nom, sans signature : refusé");
	}
	verifie($refuse(adresseAppel()) === 200, "$nom, bonne clé".($signe ? " et bonne signature" : "")." : accepté");

	// --- Aucun numéro complet dans les journaux des appels ---
	verifie(preg_match('/514555011\d|4385550199/', journalDesAppels()) === 0, "$nom : aucun numéro dans le journal des appels");

	// --- Le rappel par texto la veille ---
	$midiDemain = strtotime('tomorrow noon');
	ecrireAgenda('autonome', [quart('*Jean', '514-555-0111', $midiDemain, $midiDemain + 3600)]);
	viderJournalFaux();
	$cron = lancerCron('sendnotificationsmss.php "daybefore"');
	$envois = requetesVers($hote, 'POST', 'essage');
	verifie(count($envois) === 1 && journalFaux('voip.ms') === [], "$nom, rappel : un seul texto, chez $nom");
	$corps = $envois[0]['corps'] ?? '';
	if (in_array($fournisseur, ['twilio', 'signalwire'], true)) {
		parse_str($corps, $champs);
		[$de, $vers, $texte] = [$champs['From'] ?? '', $champs['To'] ?? '', $champs['Body'] ?? ''];
	} else {
		$champs = json_decode($corps, true) ?? [];
		[$de, $vers, $texte] = $fournisseur === 'plivo'
			? [$champs['src'] ?? '', $champs['dst'] ?? '', $champs['text'] ?? '']
			: [$champs['from'] ?? '', $champs['to'] ?? '', $champs['text'] ?? ''];
	}
	verifie($de === LIGNE && $vers === JEAN && str_starts_with($texte, 'Jean vous êtes cédulé demain'), "$nom, rappel : de la ligne vers Jean, le bon texte ($texte)");
	simulerPanne($hote, [502]);
	viderJournalFaux();
	lancerCron('sendnotificationsmss.php "daybefore"');
	verifie(count(requetesVers($hote, 'POST', 'essage')) === 1, "$nom, rappel et panne 502 : pas repris (le texto est peut-être parti)");

	// --- Les rapports restent propres à voip.ms : le secret n'y part jamais ---
	// Seul ce comité reçoit les rapports : aucune requête à voip.ms n'est alors attendue
	connexionBD()->query('UPDATE userservice SET sendstats = (iduser = '.AUTONOME.'), mainaccount = (iduser = '.AUTONOME.')');
	viderJournalFaux();
	$statistiques = lancerCron('genstatistics.php');
	$couts = lancerCron('gendidcostreport.php');
	verifie(journalFaux('voip.ms') === [], "$nom, rapports : aucune requête à voip.ms");
	$journaux = $statistiques['sortie'].$couts['sortie'].implode('', array_map('file_get_contents', glob(APPLI.'/logs/*.txt')));
	verifie(str_contains($journaux, "qu'avec voip.ms (ce compte utilise $nom)"), "$nom, rapports : le cron dit qu'ils sont propres à voip.ms");

	// --- Les pages du portail ---
	connecterAuPortail('autonome');
	viderJournalFaux();
	$page = requetePortail(urlPortail('mainpage'))['page'];
	verifie(str_contains($page, "Répondants que les appels font sonner ($nom)") && !str_contains($page, 'liste blanche'), "$nom, page principale : la liste des répondants, sans liste blanche d'adresses IP");
	verifie(journalFaux('voip.ms') === [] && journalFaux('ipecho.net') === [], "$nom, page principale : ni voip.ms ni service d'adresse IP");
	$liste = explode('Journaux', explode('Répondants que les appels font sonner', $page)[1] ?? '')[0];
	$absents = array_filter(listeGardee(), fn($numero) => !str_contains($liste, $numero));
	verifie(listeGardee() !== [] && $absents === [] && !str_contains($liste, 'Personne de garde'),
		"$nom, page principale : la personne connectée voit les répondants de garde (absents : ".implode(',', $absents).")");
	verifie(str_contains($page, 'Appels reçus :') && str_contains($page, 'répondant(s) sonnent'), "$nom, page principale : le journal des appels reçus");
	$page = requetePortail(urlPortail('userinfo'))['page'];
	// L'hôte de l'adresse est celui par lequel on consulte le portail : ici 127.0.0.1
	$aInscrire = AppelEntrant::adresse(str_replace('switchboard.banc.test', '127.0.0.1', BASE_APPEL), AUTONOME, CLE);
	verifie(str_contains(html_entity_decode($page), $aInscrire), "$nom, informations du compte : l'adresse à inscrire chez le fournisseur");
	verifie(str_contains(html_entity_decode($page, ENT_QUOTES), "$nom (non testé avec l'API réelle)"), "$nom, informations du compte : « non testé avec l'API réelle »");
	verifie(!str_contains($page, $compte['secret']), "$nom, informations du compte : le secret n'est pas dans la page");

	connecterAuPortail('admin');
	file_put_contents(ETAT_BANC.'/adresse-inscrite', adresseAppel());
	$page = html_entity_decode(requetePortail(urlPortail('userdiagnostic', AUTONOME))['page'], ENT_QUOTES);
	verifie(str_contains($page, "$nom accepte les identifiants"), "$nom, diagnostic : les identifiants sont acceptés");
	if (in_array($fournisseur, ['twilio', 'signalwire'], true)) {
		verifie(str_contains($page, 'renvoie bien ses appels'), "$nom, diagnostic : le numéro renvoie bien ses appels à SwitchBoard");
		file_put_contents(ETAT_BANC.'/adresse-inscrite', 'https://ailleurs.example/appel.php?u=2&cle=autre');
		$page = html_entity_decode(requetePortail(urlPortail('userdiagnostic', AUTONOME))['page'], ENT_QUOTES);
		verifie(str_contains($page, "n'appelle pas SwitchBoard"), "$nom, diagnostic : une autre adresse inscrite est signalée");
	}
	$mauvais = (new Chiffrement())->encrypt('mauvais-secret');
	connexionBD()->query("UPDATE userinfo SET voipmsapipassword = '".connexionBD()->real_escape_string($mauvais)."' WHERE iduser = ".AUTONOME);
	$page = html_entity_decode(requetePortail(urlPortail('userdiagnostic', AUTONOME))['page'], ENT_QUOTES);
	verifie(str_contains($page, "$nom refuse l'identifiant ou le secret"), "$nom, diagnostic : un mauvais secret est dit clairement");
}

// --- Plivo sans le numéro appelé dans sa demande d'annonce : l'appel finit quand même à la boîte vocale ---
$compte = choisirFournisseur('plivo');
agendaDeGarde('514-555-0111', '514-555-0112');
passageDuCron();
$operateur = new FauxOperateur('plivo', $compte, [JEAN => 'decroche', MARIE => 'decroche']);
$operateur->plivoNommeLAppele = false;
$operateur->appeler(adresseAppel(), APPELANT);
verifie(in_array('enregistre', genres($operateur), true) && count($operateur->faitsDe('sonne')) <= 3, "Plivo, appelé inconnu : l'appel finit à la boîte vocale, sans boucle");

// --- Plus de 10 répondants : 10 sonnent ---
$compte = choisirFournisseur('twilio');
agendaDeGarde(...array_map(fn($i) => sprintf('514-555-01%02d', $i), range(20, 31)));
$cron = passageDuCron();
$operateur = new FauxOperateur('twilio', $compte);
$operateur->appeler(adresseAppel(), APPELANT, false);
verifie(count($operateur->faitsDe('sonne')[0][1] ?? []) === 10 && str_contains($cron['sortie'], 'ne sonneront pas'), "12 répondants : 10 sonnent, et le cron le dit");

// --- Enregistrer le formulaire ne vide pas la liste ; changer de fournisseur efface le secret ---
$compte = choisirFournisseur('twilio');
agendaDeGarde('514-555-0111');
passageDuCron();
connecterAuPortail('autonome');
$adresse = PORTAIL.'?page=userinfo';
$champs = ['fournisseur' => 'twilio', 'voipmsusername' => $compte['identifiant'], 'voipmsapipassword' => '', 'fournisseurespace' => '', 'cleverification' => '',
	'calendarurl' => 'https://agendas.banc.test/c/autonome.ics', 'calendartype' => 'secreturl', 'calendarusername' => '', 'calendarpassword' => '',
	'validationfeedbackemail' => 'autonome@banc.test', 'ringgroupname' => 'Groupe autonome', 'didnumber' => '514-555-0101', 'ringtime' => '20', 'pressone' => '1', 'language' => 'fr'];
$enregistrer = function (array $changes) use ($adresse, $champs): void {
	requetePortail($adresse, $changes + $champs + ['csrf_token' => jetonDuFormulaire($adresse)]);
};
$compteEnBase = function (): array {
	$ligne = ligneDeLaBd('SELECT fournisseur, fournisseurespace, voipmsusername, voipmsapipassword, cleappel, cleverification FROM userinfo WHERE iduser = '.AUTONOME);
	$crypto = new Chiffrement();
	foreach (['voipmsapipassword', 'cleappel', 'cleverification'] as $secret) {
		$ligne[$secret] = (string)($crypto->decrypt($ligne[$secret]) ?? '');
	}
	return $ligne;
};
$enregistrer([]);
verifie(listeGardee() === ['5145550111'], "formulaire enregistré : la liste des répondants reste (".implode(',', listeGardee()).")");
verifie($compteEnBase()['voipmsapipassword'] === $compte['secret'] && $compteEnBase()['cleappel'] === CLE, "formulaire : secret laissé vide, il reste, et la clé de l'adresse ne change pas");

$enregistrer(['fournisseur' => 'signalwire', 'voipmsusername' => COMPTES_SERVIS['signalwire']['identifiant']]);
$ligne = $compteEnBase();
verifie($ligne['fournisseur'] === 'signalwire' && $ligne['voipmsapipassword'] === '', "changement de fournisseur : l'ancien secret est effacé");
$enregistrer(['fournisseur' => 'signalwire', 'voipmsusername' => COMPTES_SERVIS['signalwire']['identifiant'], 'voipmsapipassword' => 'PTnouveau',
	'fournisseurespace' => 'https://Banc.SignalWire.com/', 'cleverification' => 'PSKnouvelle']);
$ligne = $compteEnBase();
verifie($ligne['fournisseurespace'] === 'banc.signalwire.com' && $ligne['voipmsapipassword'] === 'PTnouveau' && $ligne['cleverification'] === 'PSKnouvelle',
	"SignalWire : l'espace est ramené à son nom d'hôte, les secrets sont chiffrés en base");
$enregistrer(['fournisseur' => 'signalwire', 'voipmsusername' => 'a/../b', 'fournisseurespace' => 'mechant.example']);
$ligne = $compteEnBase();
verifie($ligne['voipmsusername'] === '' && $ligne['fournisseurespace'] === '', "identifiant ou espace non valide : refusé (le secret ne peut pas partir ailleurs)");
$page = requetePortail($adresse)['page'];
$enregistrer(['fournisseur' => 'voipms', 'voipmsusername' => 'compte@banc.test', 'voipmsapipassword' => 'mot-de-passe-voip']);
$ligne = $compteEnBase();
verifie($ligne['fournisseur'] === 'voipms' && $ligne['voipmsusername'] === 'compte@banc.test' && $ligne['cleverification'] === '', "retour à voip.ms : les champs redeviennent ceux de voip.ms");
verifie((new FauxOperateur('signalwire', COMPTES_SERVIS['signalwire']))->envoyer(adresseAppel(), ['CallSid' => 'CAx'])['code'] === 403,
	"retour à voip.ms : appel.php refuse l'ancienne adresse");

// --- La liaison avec SwitchBoard Chat transmet le fournisseur sous ses propres champs ---
$compte = choisirFournisseur('signalwire');
$crypto = new Chiffrement();
$jeton = $crypto->encrypt('jeton-banc-autonome');
$bd = connexionBD();
$requete = $bd->prepare('INSERT INTO sbchat (iduser, sbchatapitoken, sbchatcalendarurl, sbchatdidnumber, sbchatserveraddress) VALUES (2, ?, "", "5145550101", "https://sbchat.banc.test")');
$requete->bind_param('s', $jeton);
$requete->execute();
connecterAuPortail('autonome');
$page = html_entity_decode(requetePortail(urlPortail('sbchatinfo'))['page'], ENT_QUOTES);
verifie(str_contains($page, 'https://sbchat.banc.test/sms_api/signalwire?sbchatapikey=') && !str_contains($page, 'Tester le hook'),
	"SwitchBoard Chat : l'adresse des textos reçus est celle du fournisseur, sans lien d'essai");
viderJournalFaux();
$adresse = PORTAIL.'?page=userinfo';
requetePortail($adresse, ['fournisseur' => 'signalwire', 'voipmsusername' => $compte['identifiant'], 'voipmsapipassword' => '', 'fournisseurespace' => $compte['espace'],
	'cleverification' => ''] + $champs + ['csrf_token' => jetonDuFormulaire($adresse)]);
$demandes = array_map(fn($r) => json_decode($r['corps'], true), journalFaux('sbchat.banc.test'));
$majs = array_values(array_filter($demandes, fn($d) => ($d['command'] ?? '') === 'update_call_center'));
$maj = $majs[0] ?? [];
verifie(($maj['provider'] ?? '') === 'signalwire' && ($maj['provider_secret'] ?? '') === $compte['secret'] && ($maj['provider_space'] ?? '') === $compte['espace']
	&& ($maj['provider_verification_key'] ?? '') === $compte['cleverification'] && ($maj['voip_ms_username'] ?? null) === '' && ($maj['voip_ms_api_password'] ?? null) === '',
	"SwitchBoard Chat : le compte du fournisseur part sous ses propres champs, les champs voip.ms restent vides");

finDuScenario();
