<?php
// Faux serveur SwitchBoard Chat : les commandes arrivent en JSON, et le routeur les a déjà notées au
// journal. MAS n'est pas simulé.
header('Content-Type: application/json');
$demande = json_decode($corps, true) ?? [];
$commande = $demande['command'] ?? '';
if ($chemin !== '/sbchat_api') {
	http_response_code(501);
	echo json_encode(['querystatus' => 'non simule']);
	return;
}
switch ($commande) {
	case 'change_respondents':
	case 'send_message':
		echo json_encode(['querystatus' => 'success', 'message' => implode(',', (array)($demande['respondent'] ?? []))]);
		return;
	// Les pages des macros et de l'entente (userpages/sbchatmacros, sbchatagreement) : réponses fixes, seul le journal compte
	case 'list_macros':
		// macros-mode (écrit par le scénario 46) : « vide » = un centre d'appel sans macro ; « panne » = jeton refusé
		$mode = trim((string)@file_get_contents(ETAT.'/macros-mode'));
		if ($mode === 'vide') {
			echo json_encode(['querystatus' => 'Success', 'message' => '[]']);
			return;
		}
		if ($mode === 'panne') {
			echo json_encode(['querystatus' => 'Error', 'message' => 'Invalid token']);
			return;
		}
		if ($mode === 'pieges') {
			echo json_encode(['querystatus' => 'Success', 'message' => json_encode([
				['id_macro' => '7', 'id_call_center' => '1', 'macro_name' => '<b>gras</b>', 'macro_text' => '<script>alert(1)</script>', 'macro_tags' => 'newcomer', 'macro_tags_config' => null],
			])]);
			return;
		}
		echo json_encode(['querystatus' => 'Success', 'message' => json_encode([
			['id_macro' => '1', 'id_call_center' => '1', 'macro_name' => 'accueil', 'macro_text' => 'Bonjour', 'macro_tags' => '', 'macro_tags_config' => null],
		])]);
		return;
	case 'update_macro':
		echo json_encode(['querystatus' => 'Success', 'message' => 'Macro enregistrée (banc)']);
		return;
	case 'list_agreement_signatures':
		echo json_encode(['querystatus' => 'Success', 'message' => json_encode([
			'configured' => true, 'version' => 'banc-1', 'sha256' => str_repeat('0', 64),
			'respondents' => [['signed_current' => true, 'respondent' => '@lita:banc.test']],
		])]);
		return;
	case 'send_agreement':
		echo json_encode(['querystatus' => 'Success', 'message' => json_encode(['sent' => 3])]);
		return;
	// L'agenda que tient le robot : son état est dans agenda-robot.json, son contenu dans agenda-robot.ics.
	// robot-mode (écrit par le scénario 52) : « refus » = la copie ne trouve rien ; « sans-agenda » = robot ancien
	case 'calendar_status':
	case 'use_calendar':
	case 'get_calendar':
	case 'import_calendar':
	case 'set_calendar_admins':
		$mode = trim((string)@file_get_contents(ETAT.'/robot-mode'));
		$repondre = function (bool $ok, string $message): void {
			echo json_encode(['querystatus' => $ok ? 'Success' : 'Error', 'message' => $message]);
		};
		if ($mode === 'sans-agenda') {
			$repondre(false, 'Unknown command');
			return;
		}
		$etat = json_decode((string)@file_get_contents(ETAT.'/agenda-robot.json'), true)
			?: ['provider' => null, 'name' => null, 'upcoming' => null, 'stored' => 0, 'page_enabled' => true];
		$garder = function (array $etat): void {
			file_put_contents(ETAT.'/agenda-robot.json.tmp', json_encode($etat));
			rename(ETAT.'/agenda-robot.json.tmp', ETAT.'/agenda-robot.json');
		};
		if ($commande === 'calendar_status') {
			if (($etat['provider'] ?? null) === 'built-in') {
				$etat['feed_url'] = 'https://sbchat.banc.test/cedule/feed/adresse-de-lecture.ics';
				$etat['imported'] ??= null;
			}
			$etat['admins'] ??= [];
			$etat['guide_url'] ??= ['fr' => 'https://sbchat.banc.test/cedule/aide', 'en' => 'https://sbchat.banc.test/cedule/help'];
			$repondre(true, json_encode($etat));
			return;
		}
		if ($commande === 'set_calendar_admins') {
			$noms = array_map(fn($nom) => '@'.ltrim((string)$nom, '@').':banc.test', (array)($demande['admins'] ?? []));
			$inconnus = array_filter($noms, fn($nom) => str_contains($nom, 'inconnu'));
			if ($inconnus !== []) {
				$repondre(false, 'unknown_account:'.implode(', ', $inconnus));
				return;
			}
			$etat['admins'] = $noms;
			$garder($etat);
			$repondre(true, json_encode($noms));
			return;
		}
		if ($commande === 'use_calendar') {
			$etat['provider'] = !empty($demande['use']) ? ($etat['provider'] ?? 'built-in') : null;
			$etat['upcoming'] = $etat['provider'] === null ? null : $etat['stored'];
			$garder($etat);
			$repondre(true, 'ok');
			return;
		}
		if ($commande === 'get_calendar') {
			$ics = @file_get_contents(ETAT.'/agenda-robot.ics');
			$etat['provider'] === null || $ics === false ? $repondre(false, 'calendar_unavailable') : $repondre(true, $ics);
			return;
		}
		if ($mode === 'refus') {
			$repondre(false, 'nothing_found');
			return;
		}
		$etat['stored'] += 2;
		$etat['imported'] = ['source' => (string)parse_url((string)($demande['url'] ?? ''), PHP_URL_HOST), 'events' => 2, 'at' => time()];
		$garder($etat);
		$repondre(true, json_encode(['events' => 2, 'upcoming' => 2, 'respondents' => 1,
			'skipped' => [['title' => '<b>Réunion</b>', 'count' => 1]], 'skipped_total' => 1, 'unknown_zones' => [], 'replaced' => 0]));
		return;
	default:
		http_response_code(501);
		echo json_encode(['querystatus' => 'non simule']);
}
