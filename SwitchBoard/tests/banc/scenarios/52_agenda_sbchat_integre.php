#!/usr/bin/env php
<?php
// La case « Utiliser l'agenda de SwitchBoard Chat » : SwitchBoard demande au robot son agenda au lieu de lire l'URL.
// La case ne s'enregistre que si le robot est prêt (sinon les répondants seraient retirés), la copie de l'ancien
// agenda se fait à la demande, et la décocher revient à l'URL. La page cache ce qui ne sert pas, et les
// administrateurs de la cédule s'y nomment.
require_once '/banc/commun/banc.php';

const CHAT = 6;

repartirAZero();
connecterAuPortail('chat');
$adresse = PORTAIL.'?page=sbchatinfo';
$champs = ['sbchatserveraddress' => 'https://sbchat.banc.test', 'sbchatcalendarurl' => 'https://agendas.banc.test/c/chat-sbchat.ics',
	'masurl' => '', 'sbchatapitoken' => '', 'masclientid' => '', 'massecret' => ''];
$enregistrer = function (array $case) use ($adresse, $champs): array {
	$envoi = requetePortail($adresse, $champs + $case + ['csrf_token' => jetonDuFormulaire($adresse)]);
	verifie($envoi['code'] === 303, "envoi du formulaire accepté (code {$envoi['code']})");
	return requetePortail($adresse);
};
$coche = fn(): int => (int)ligneDeLaBd('SELECT sbchatagendaintegre FROM sbchat WHERE iduser = '.CHAT)['sbchatagendaintegre'];
$commandes = fn(string $nom): array => array_values(array_filter(
	array_map(fn($appel) => json_decode($appel['corps'], true), journalFaux('sbchat.banc.test')),
	fn($commande) => ($commande['command'] ?? '') === $nom));
$lecturesUrl = fn(): int => count(array_filter(journalFaux('agendas.banc.test'), fn($appel) => $appel['chemin'] === '/c/chat-sbchat.ics'));
$mode = fn(string $valeur) => file_put_contents(ETAT_BANC.'/robot-mode', $valeur);
// Les répondants que le cron envoie au robot
$repondants = function () use ($commandes): array {
	viderJournalFaux();
	lancerCron('refreshsbchat.php');
	$envois = $commandes('change_respondents');
	return count($envois) === 1 ? $envois[0]['respondent'] : ['aucun envoi'];
};

$maintenant = time();
ecrireAgenda('chat-sbchat', [['nom' => '@url:banc.test', 'description' => '', 'debut' => $maintenant - 3600, 'fin' => $maintenant + 3600]]);
ecrireAgenda('robot', [['nom' => '@robot:banc.test', 'description' => '', 'debut' => $maintenant - 3600, 'fin' => $maintenant + 3600]]);

verifie($coche() === 0, "comité existant : la case n'est pas cochée après la migration");
verifie($repondants() === ['@url:banc.test'], "case non cochée : les répondants viennent de l'URL");

// --- Le robot trop ancien : pas de case ---
$mode('sans-agenda');
verifie(!str_contains(requetePortail($adresse)['page'], 'name="agendaintegre"'), "robot sans agenda : la case n'est pas offerte");
$mode('');

// --- La page propose la case ---
$page = requetePortail($adresse)['page'];
verifie(str_contains($page, 'name="agendaintegre" value="1" >') || str_contains($page, 'name="agendaintegre" value="1">'), "la page offre la case, décochée");
verifie(str_contains($page, 'name="importeragenda" value="1" checked'), "la copie de l'URL est proposée d'avance pour un agenda neuf");
$cache = fn(string $page, string $bloc): bool => preg_match('/<div id="'.$bloc.'" hidden>/', $page) === 1;
$montre = fn(string $page, string $bloc): bool => preg_match('/<div id="'.$bloc.'">/', $page) === 1;
verifie($montre($page, 'champ-url') && $cache($page, 'champ-agenda'), "case décochée : l'URL est montrée, le reste est caché");

// --- Une copie demandée sans URL : rien ne change ---
viderJournalFaux();
$vide = requetePortail($adresse, ['sbchatcalendarurl' => ''] + $champs + ['agendaintegreoffert' => '1', 'agendaintegre' => '1',
	'importeragenda' => '1', 'csrf_token' => jetonDuFormulaire($adresse)]);
$page = requetePortail($adresse)['page'];
verifie($vide['code'] === 303 && $coche() === 0 && $commandes('use_calendar') === [] && str_contains($page, 'Aucune URL à copier'),
	"copie demandée sans URL : refusée, aucun agenda créé");

// --- La copie échoue : rien ne change ---
$mode('refus');
viderJournalFaux();
$page = $enregistrer(['agendaintegreoffert' => '1', 'agendaintegre' => '1', 'importeragenda' => '1'])['page'];
verifie($coche() === 0, "copie refusée : la case n'est pas enregistrée");
verifie(str_contains($page, 'La copie de l&#039;agenda a échoué'), "copie refusée : la page dit pourquoi");
$usages = array_column($commandes('use_calendar'), 'use');
verifie($usages === [true, false], "copie refusée : l'agenda créé pour rien est refermé (".json_encode($usages).")");
$mode('');

// --- Cocher, avec la copie ---
viderJournalFaux();
$page = $enregistrer(['agendaintegreoffert' => '1', 'agendaintegre' => '1', 'importeragenda' => '1'])['page'];
verifie($coche() === 1, "cochée et copiée : la case est enregistrée");
$copies = $commandes('import_calendar');
verifie(count($copies) === 1 && $copies[0]['url'] === $champs['sbchatcalendarurl'], "le robot reçoit l'URL à copier");
verifie(str_contains($page, 'Événements copiés de agendas.banc.test : 2.'), "la page dit combien d'événements sont copiés, et d'où");
verifie(str_contains($page, '&lt;b&gt;Réunion&lt;/b&gt;') && !str_contains($page, '<b>Réunion</b>'), "les titres laissés de côté sont montrés, échappés");
verifie(str_contains($page, 'SwitchBoard lit maintenant'), "la page dit quel agenda est lu");
verifie(!str_contains($page, 'type="checkbox" name="importeragenda"'), "case cochée : la copie n'est plus proposée");
verifie(str_contains($page, 'Dernière copie : 2 événements pris de agendas.banc.test le '), "la page garde d'où et quand vient la copie");
verifie(str_contains($page, 'https://sbchat.banc.test/cedule/feed/adresse-de-lecture.ics'), "la page donne l'adresse ICS de l'agenda");
verifie($cache($page, 'champ-url') && $montre($page, 'champ-agenda'), "case cochée : l'URL est cachée, le reste est montré");
verifie(str_contains($page, 'name="adminsagenda" value=""'), "case cochée : le champ des administrateurs est là, vide");
verifie(str_contains($page, 'href="https://sbchat.banc.test/cedule/aide"') && !str_contains($page, '/cedule/help'),
	"case cochée : le lien vers le guide de l'administrateur, dans la langue de la personne");
verifie(ligneDeLaBd('SELECT sbchatcalendarurl FROM sbchat WHERE iduser = '.CHAT)['sbchatcalendarurl'] === $champs['sbchatcalendarurl'],
	"l'URL cachée reste enregistrée");

// --- Les administrateurs de la cédule ---
$admins = fn(string $saisie, string $avant): string => $enregistrer(['agendaintegreoffert' => '1', 'agendaintegre' => '1',
	'adminsagenda' => $saisie, 'adminsavant' => $avant])['page'];
viderJournalFaux();
$page = $admins(' cleo, @amy ', '');
verifie(array_column($commandes('set_calendar_admins'), 'admins') === [['cleo', '@amy']], "les noms tapés sont envoyés au robot");
verifie(str_contains($page, 'Administrateurs de la cédule : @cleo:banc.test, @amy:banc.test'), "la page confirme les noms retenus");
verifie(str_contains($page, 'name="adminsagenda" value="@cleo:banc.test, @amy:banc.test"'), "le champ les montre");
viderJournalFaux();
$admins('@cleo:banc.test, @amy:banc.test', '@cleo:banc.test, @amy:banc.test');
verifie($commandes('set_calendar_admins') === [], "champ inchangé : rien n'est envoyé");
$page = $admins('<inconnu>', '@cleo:banc.test, @amy:banc.test');
verifie(str_contains($page, 'Aucun compte de ce nom : @&lt;inconnu&gt;:banc.test'), "nom inconnu : la page le dit, échappé");
verifie(str_contains($page, 'value="@cleo:banc.test, @amy:banc.test"'), "nom inconnu : la liste ne change pas");
$page = $admins('', '@cleo:banc.test, @amy:banc.test');
verifie(str_contains($page, 'n&#039;a plus d&#039;administrateur') && str_contains($page, 'name="adminsagenda" value=""'), "champ vidé : plus d'administrateur");

// --- Enregistrer de nouveau ne recopie pas ---
viderJournalFaux();
$page = $enregistrer(['agendaintegreoffert' => '1', 'agendaintegre' => '1'])['page'];
verifie($coche() === 1 && $commandes('import_calendar') === [] && !str_contains($page, 'SwitchBoard lit maintenant'), "réenregistrer : ni copie ni message");

// --- Le cron lit le robot ---
verifie($repondants() === ['@robot:banc.test'], "case cochée : les répondants viennent du robot");
verifie($lecturesUrl() === 0, "case cochée : l'URL n'est plus lue");

// --- Le robot ne donne pas son agenda : sa dernière copie sert, jamais celle de l'URL ---
unlink(ETAT_BANC.'/agenda-robot.ics');
verifie($repondants() === ['@robot:banc.test'], "robot en panne : les répondants ne changent pas");
verifie($lecturesUrl() === 0, "robot en panne : on ne retombe pas sur l'URL");

// --- Robot sans agenda pour ce comité : réenregistrer n'en crée pas un vide ---
unlink(ETAT_BANC.'/agenda-robot.json');
viderJournalFaux();
$page = $enregistrer(['agendaintegreoffert' => '1', 'agendaintegre' => '1'])['page'];
verifie($coche() === 1 && $commandes('use_calendar') === [], "agenda disparu du robot : réenregistrer n'en crée pas un autre");
verifie(str_contains($page, 'plus d&#039;agenda') || str_contains($page, "plus d'agenda"), "agenda disparu du robot : la page le dit");

// --- Robot muet : on peut quand même revenir à l'URL ---
$mode('sans-agenda');
$page = requetePortail($adresse)['page'];
verifie(str_contains($page, 'name="agendaintegre" value="1" checked'), "robot muet : la case reste offerte, cochée");

// --- L'adresse du serveur est saisie par le comité : un faux robot ne fait pas poser n'importe quel lien ---
$mode('');
ecrireAgenda('robot', [['nom' => '@robot:banc.test', 'description' => '', 'debut' => $maintenant - 3600, 'fin' => $maintenant + 3600]]);
file_put_contents(ETAT_BANC.'/agenda-robot.json', json_encode(['provider' => 'built-in', 'stored' => 1, 'upcoming' => 1, 'page_enabled' => true,
	'guide_url' => ['fr' => 'javascript:alert(1)']]));
verifie(!str_contains(requetePortail($adresse)['page'], 'javascript:alert'), "adresse de guide qui n'est pas Web : aucun lien");
$mode('sans-agenda');

// --- Décocher ---
viderJournalFaux();
$page = $enregistrer(['agendaintegreoffert' => '1'])['page'];
verifie($coche() === 0, "décochée : enregistré");
verifie(!$cache($page, 'champ-url') && str_contains($page, 'name="sbchatcalendarurl"') && !str_contains($page, 'adresse-de-lecture'), "décochée : l'URL revient, l'adresse ICS disparaît");
verifie(array_column($commandes('use_calendar'), 'use') === [false], "décochée : le robot est averti");
verifie(str_contains($page, 'SwitchBoard lit de nouveau'), "décochée : la page le dit");
verifie($repondants() === ['@url:banc.test'], "décochée : les répondants viennent de nouveau de l'URL");
$mode('');

// --- Sans jeton CSRF : rien ---
viderJournalFaux();
$sansJeton = requetePortail($adresse, $champs + ['agendaintegreoffert' => '1', 'agendaintegre' => '1']);
verifie($sansJeton['code'] === 403 && $coche() === 0 && $commandes('use_calendar') === [], "sans jeton CSRF : refusé, le robot ne reçoit rien");

finDuScenario();
