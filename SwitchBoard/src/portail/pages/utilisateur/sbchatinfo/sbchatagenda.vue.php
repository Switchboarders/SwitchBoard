<?php
// La case « Utiliser l'agenda de SwitchBoard Chat », dans le formulaire « Informations SwitchBoard Chat », et ce qui
// ne sert qu'avec elle. Reçoit $etatAgenda (réponse du robot, ou null), $agendaIntegre (case enregistrée) et
// $sbchatcalendarurl. Ce qui ne sert pas est caché (attribut hidden) : les champs cachés sont envoyés quand même,
// donc rien ne se perd.
if ($etatAgenda === null && !$agendaIntegre) {
	return;
}
$fournisseur = $etatAgenda['provider'] ?? null;
$gardes = (int)($etatAgenda['stored'] ?? 0);
// Un agenda relié sur le robot (Google, Outlook, CalDAV) a déjà ses événements : rien à y copier
$estLeSien = $fournisseur === null || $fournisseur === 'built-in';
?>
<style>
	/* Ici plutôt que dans style.css : un navigateur qui garde l'ancienne feuille montrerait la case toute large */
	.login .casealigne { display: flex; align-items: flex-start; gap: 0.6rem; cursor: pointer; }
	.login .casealigne input { width: 1.15rem; height: 1.15rem; flex: none; margin: 0.15rem 0 0; padding: 0; }
	.login p.noteagenda { padding-top: 0; font-size: 0.9em; color: var(--sb-text-muted); }
	.login a.adresselongue { display: block; overflow-wrap: anywhere; }
</style>
<input type="hidden" name="agendaintegreoffert" value="1">
<p><label class="casealigne"><input type="checkbox" name="agendaintegre" value="1" <?php echo $agendaIntegre ? 'checked' : ''; ?>> <span><?php echo _("Utiliser l'agenda de SwitchBoard Chat"); ?></span></label></p>
<?php
// Case cochée et robot muet : la case reste, pour pouvoir revenir à l'URL
if ($etatAgenda === null) {
	echo "<p class='noteagenda'>"._("SwitchBoard Chat ne répond pas. Décochez la case pour revenir à l'URL.")."</p>";
}
?>
<div id="champ-agenda"<?php echo $agendaIntegre ? '' : ' hidden'; ?>>
<?php if ($etatAgenda !== null):
	$aVenir = (int)($etatAgenda['upcoming'] ?? 0);
	if ($fournisseur === null && $agendaIntegre) {
		$situation = _("SwitchBoard Chat n'a plus d'agenda pour ce comité : SwitchBoard suit sa dernière copie. Pour en créer un, décochez la case, soumettez, puis cochez-la de nouveau.");
	} elseif ($fournisseur === null) {
		$situation = $gardes > 0
			? sprintf(_("SwitchBoard Chat a gardé un agenda d'une utilisation précédente (%d événements) : il sera repris."), $gardes)
			: _("SwitchBoard Chat n'a pas encore d'agenda pour ce comité : il sera créé.");
	} elseif ($fournisseur === 'built-in') {
		$situation = sprintf(_("Agenda de SwitchBoard Chat : %d plages dans les 60 prochains jours."), $aVenir);
	} else {
		$situation = sprintf(_("SwitchBoard Chat est déjà relié à un agenda %s : %d plages dans les 60 prochains jours."), $fournisseur, $aVenir);
	}
?>
<p class="noteagenda"><?php echo htmlspecialchars($situation); ?></p>
<?php if (!$agendaIntegre && $estLeSien): ?>
<p><label class="casealigne"><input type="checkbox" name="importeragenda" value="1" <?php echo $gardes === 0 && $sbchatcalendarurl !== '' ? 'checked' : ''; ?>> <span><?php echo _("Copier dans cet agenda les événements d'une URL d'agenda"); ?></span></label></p>
<?php if ($gardes === 0): ?>
<p class="noteagenda"><?php echo _("Sans copie, l'agenda commence vide : personne ne sera de garde tant que des heures n'y sont pas ajoutées."); ?></p>
<?php endif;
endif;
// D'où vient ce que l'agenda du robot contient, et son adresse de lecture
if ($agendaIntegre && $fournisseur === 'built-in'):
	$copie = $etatAgenda['imported'] ?? null;
	if (is_array($copie)) {
		$source = (string)($copie['source'] ?? '');
		$source = $source === 'file' ? _("un fichier .ics") : $source;
		echo "<p class='noteagenda'>".htmlspecialchars(sprintf(_("Dernière copie : %d événements pris de %s le %s (une répétition compte pour un). Ce qui change là-bas depuis n'est pas repris ici."),
			(int)($copie['events'] ?? 0), $source, date('Y-m-d H:i', (int)($copie['at'] ?? 0))))."</p>";
	}
	$adresseAgenda = (string)($etatAgenda['feed_url'] ?? '');
	if ($adresseAgenda !== ''): ?>
<div class="login-title"><?php echo _("Adresse ICS de cet agenda (lecture seule, à garder secrète). Cliquez pour copier :"); ?></div>
<p><a href="#" class="copy-link adresselongue" onclick="copyText(<?php echo htmlspecialchars(json_encode($adresseAgenda, JSON_UNESCAPED_SLASHES), ENT_QUOTES); ?>, this); return false;"><?php echo htmlspecialchars($adresseAgenda); ?></a></p>
<p class="noteagenda"><?php echo _("Elle donne les 7 derniers jours et les 60 prochains."); ?></p>
<?php endif;
endif;
// Le guide est une page du robot. L'adresse du serveur est saisie par le comité : seul un lien Web est montré.
$guide = (string)($etatAgenda['guide_url'][$langueGuide] ?? '');
// Les administrateurs de la cédule. Un robot qui ne les connaît pas encore ne montre pas le champ.
if (is_array($etatAgenda['admins'] ?? null)):
	$admins = implode(', ', $etatAgenda['admins']); ?>
<div class="login-title"><?php echo _("Administrateurs de la cédule (noms Matrix) :"); ?></div>
<p><input type="text" name="adminsagenda" value="<?php echo htmlspecialchars($admins); ?>" placeholder="<?php echo _("@prenom, @autre"); ?>"></p>
<input type="hidden" name="adminsavant" value="<?php echo htmlspecialchars($admins); ?>">
<p class="noteagenda"><?php echo _("Ils peuvent admettre de nouveaux répondants (!cedule @nom), changer les horaires, voir l'équipe et importer un agenda. Séparez les noms par des virgules."); ?></p>
<?php endif;
if (preg_match('#^https?://#i', $guide)): ?>
<p><a href="<?php echo htmlspecialchars($guide); ?>" target="_blank" rel="noopener"><?php echo _("Guide de l'administrateur de la cédule"); ?></a></p>
<?php endif;
if (empty($etatAgenda['page_enabled'])): ?>
<p class="noteagenda"><?php echo _("Les répondants ne peuvent pas encore se céduler : l'adresse publique (SCHEDULE_PUBLIC_URL) manque sur le serveur SwitchBoard Chat."); ?></p>
<?php endif;
endif; ?>
</div>
<script>
// L'URL ne sert que si SwitchBoard la lit (case décochée) ou si on en copie les événements ; le reste, avec la case
(function () {
	var agenda = document.querySelector('input[name="agendaintegre"]');
	function montrer() {
		var copie = document.querySelector('input[name="importeragenda"]');
		document.getElementById('champ-url').hidden = agenda.checked && !(copie && copie.checked);
		document.getElementById('champ-agenda').hidden = !agenda.checked;
	}
	agenda.addEventListener('change', montrer);
	var copie = document.querySelector('input[name="importeragenda"]');
	if (copie) {
		copie.addEventListener('change', montrer);
	}
})();
</script>
