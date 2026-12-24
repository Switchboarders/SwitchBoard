    <script>
		function validateForm() {
		  window.location.reload();

		} 
		
		
	</script>
		<section>
		<div class="login">
		<div class="login-triangle"></div>
		 <?php echo boutonRetour($this->webpageparent->databasemanager); ?>
		<h2 class="login-header"><?php echo(_("Informations du compte"));?></h2>
		<form id="userinfoform" name="userinfoform" class="login-container" action=""  onsubmit="return validateForm()" method="post">
			<?php echo csrfField(); ?>
			<?php echo ligneNomUtilisateur($this->webpageparent->databasemanager,$currentuserid); ?>
<?php
// Les libellés propres à chaque fournisseur : seuls ceux du fournisseur choisi sont visibles
$choisi = $compte->fournisseur;
$selon = fn(string ...$pour) => " data-fournisseurs='".implode(' ', $pour)."'".(in_array($choisi, $pour, true) ? '' : ' hidden');
$etat = fn(string $secret) => $secret !== '' ? " <span class='configured'>&#10003; "._("configuré")."</span>" : " <span class='notconfigured'>"._("non configuré")."</span>";
$identifiants = [
	'voipms' => _("Nom d'utilisateur voip.ms :"),
	'twilio' => _("Account SID de Twilio :"),
	'signalwire' => _("Project ID de SignalWire :"),
	'telnyx' => _("Identifiant du compte Telnyx (facultatif) :"),
	'plivo' => _("Auth ID de Plivo :"),
];
$secrets = [
	'voipms' => _("Mot de passe API voip.ms (pas le mot de passe du compte, celui de l'api !!):"),
	'twilio' => _("Auth Token de Twilio :"),
	'signalwire' => _("Jeton d'API (API Token) de SignalWire :"),
	'telnyx' => _("Clé d'API (API Key) de Telnyx :"),
	'plivo' => _("Auth Token de Plivo :"),
];
$autres = array_values(array_diff(array_keys(Fournisseur::NOMS), ['voipms']));
?>
			<p><label for="fournisseur" class="login-title"><?php echo(_("Fournisseur de téléphonie :"));?></label>
			<select name="fournisseur" id="fournisseur">
<?php foreach (array_keys(Fournisseur::NOMS) as $cle): ?>
			  <option value="<?php echo $cle;?>"<?php if ($choisi === $cle) echo " selected";?>><?php echo htmlspecialchars(Fournisseur::nomAvecMention($cle));?></option>
<?php endforeach; ?>
			</select></p>
<?php foreach ($autres as $cle): if (!Fournisseur::aEteEssaye($cle)): ?>
			<div class="alert alert-warning"<?php echo $selon($cle);?>><?php echo htmlspecialchars(sprintf(_("%s n'a pas encore été essayé avec son API réelle : faites un appel et un texto d'essai avant de vous en servir pour la ligne."), Fournisseur::nom($cle)));?></div>
<?php endif; endforeach; ?>
<?php foreach ($identifiants as $cle => $libelle): ?>
			<div class="login-title"<?php echo $selon($cle);?>><?php echo $libelle;?></div>
<?php endforeach; ?>
			<p><input value="<?php echo htmlspecialchars($compte->voipmsusername);?>" name="voipmsusername" type="text" placeholder="<?php echo $choisi === 'voipms' ? _("ex.monadressedecomptevoip@gmail.com") : '';?>"></p>
<?php foreach ($secrets as $cle => $libelle): ?>
			<div class="login-title"<?php echo $selon($cle);?>><?php echo $libelle.$etat($choisi === $cle ? $compte->voipmsapipassword : '');?></div>
<?php endforeach; ?>
			<p><input value="" name="voipmsapipassword" type="password" autocomplete="new-password" placeholder="<?php echo(_("laisser vide pour conserver"));?>"></p>
			<div<?php echo $selon('signalwire');?>>
				<div class="login-title"><?php echo(_("Espace SignalWire :"));?></div>
				<p><input value="<?php echo htmlspecialchars($compte->fournisseurespace);?>" name="fournisseurespace" type="text" placeholder="monespace.signalwire.com"></p>
			</div>
			<div<?php echo $selon('signalwire', 'telnyx');?>>
				<div class="login-title"<?php echo $selon('signalwire');?>><?php echo _("Signing Key de SignalWire :").$etat($compte->cleverification);?></div>
				<div class="login-title"<?php echo $selon('telnyx');?>><?php echo _("Clé publique (Public Key) de Telnyx, pour les textos de SwitchBoard Chat :").$etat($compte->cleverification);?></div>
				<p><input value="" name="cleverification" type="password" autocomplete="new-password" placeholder="<?php echo(_("laisser vide pour conserver"));?>"></p>
			</div>
<?php if ($adresseAppel !== ''): ?>
			<div<?php echo $selon($choisi);?>>
				<div class="login-title"><?php echo htmlspecialchars(sprintf(_("Adresse à inscrire chez %s pour les appels reçus sur le numéro (méthode POST) :"), Fournisseur::nom($choisi)));?></div>
				<p><input value="<?php echo htmlspecialchars($adresseAppel);?>" type="text" readonly onclick="this.select()" aria-label="<?php echo(_("Adresse des appels"));?>"></p>
				<div class="alert alert-warning"><?php echo(_("Cette adresse est secrète. Inscrivez aussi chez le fournisseur une adresse de secours : elle sert si ce serveur ne répond pas."));?></div>
			</div>
<?php endif; ?>
<script>
// Les libellés et les champs suivent le fournisseur choisi
document.getElementById('fournisseur').addEventListener('change', function () {
	var choisi = this.value;
	document.querySelectorAll('[data-fournisseurs]').forEach(function (element) {
		element.hidden = element.getAttribute('data-fournisseurs').split(' ').indexOf(choisi) === -1;
	});
});
</script>
			<div class="login-title"><?php echo(_("URL de l'agenda :"));?></div>
			<p><input value="<?php echo htmlspecialchars($this->webpageparent->userinformations->calendarurl);?>" name="calendarurl" type="text" placeholder="ex.https://calendar.google.com/calendar/ical/..."></p>
			<p> <label for="calendartype" class="login-title"><?php echo(_("Type de calendrier :"));?></label>
			<select name="calendartype" id="calendartype" >
			  <option value="secreturl" <?php if ($this->webpageparent->userinformations->calendartype == 'secreturl') echo "selected";?>><?php echo(_("URL secrète (Google / Outlook)"));?></option>
			  <option value="caldav" <?php if ($this->webpageparent->userinformations->calendartype == 'caldav') echo "selected";?>><?php echo(_("CalDAV (compte cPanel avec authentification)"));?></option>
			</select> </p>
<div id="champs-caldav"<?php echo $this->webpageparent->userinformations->calendartype == 'caldav' ? '' : ' hidden'; ?>>
			<div class="login-title"><?php echo(_("Nom d'utilisateur CalDAV (requis seulement si Type de calendrier = CalDAV) :"));?></div>
			<p><input value="<?php echo htmlspecialchars($this->webpageparent->userinformations->calendarusername);?>" name="calendarusername" type="text" placeholder="<?php echo(_("agenda@exemple.org"));?>"></p>
			<div class="login-title"><?php echo(_("Mot de passe CalDAV (requis seulement si Type de calendrier = CalDAV) :"));
				echo $this->webpageparent->userinformations->calendarpassword !== '' ? " <span class='configured'>&#10003; "._("configuré")."</span>" : " <span class='notconfigured'>"._("non configuré")."</span>";
			?></div>
			<p><input value="" name="calendarpassword" type="password" autocomplete="new-password" placeholder="<?php echo(_("laisser vide pour conserver"));?>"></p>
</div>
<script>
// Le compte CalDAV ne sert qu'avec ce type de calendrier ; caché, il reste envoyé tel quel
document.getElementById('calendartype').addEventListener('change', function () {
	document.getElementById('champs-caldav').hidden = this.value !== 'caldav';
});
</script>
			<div class="login-title"><?php echo(_("Courriel de notification/validation :"));?></div>
			<p><input value="<?php echo htmlspecialchars($this->webpageparent->userinformations->validationfeedbackemail);?>" name="validationfeedbackemail" type="text" placeholder="<?php echo(_("ex.moncourriel@gmail.com (plusieurs adresses séparées par des virgules sont acceptées)"));?>"></p>
<?php if ($this->webpageparent->userinformations->validationfeedbackemail === ''): // un rappel, pas un blocage : ce peut être voulu ?>
			<div class="alert alert-warning"><?php echo(_("Aucun courriel : ce compte ne recevra ni les rapports ni les avis (sonnerie, SMS, SwitchBoard Chat)."));?></div>
<?php endif; ?>
			<div<?php echo $selon('voipms');?>>
			<div class="login-title"><?php echo(_("Nom du groupe de sonnerie (Maximum 15 caractères):"));?>
				<div class="tooltip-container">
				<span class="exclamation-mark">!</span>
				<div class="tooltip-text"><?php echo(_("À chaque mise à jour, le groupe de sonnerie se réinitialisera à votre boîte vocale par défaut. Cependant, si vous avez besoin d'une boîte spécifique à un groupe de sonnerie, vous pouvez créer un boîte vocale ayant pour nom votre DID. Celle-ci sera utilisée à la place de la boîte vocale principale."));?></div>
				</div>
			</div>
				

			<p><input value="<?php echo htmlspecialchars($this->webpageparent->userinformations->ringgroupname);?>" name="ringgroupname" maxlength="15" type="text" placeholder="<?php echo(_("ex.groupedesonnerie1"));?>"></p>
			</div>
			<?php $ui = $this->webpageparent->userinformations; ?>
			<div class="alert alert-warning"<?php echo $selon(...$autres);?>><?php echo(_("Tous les répondants sonnent ensemble, pendant la plus longue de leurs durées."));?></div>
			<div class="login-title"><?php echo(_("Durée de sonnerie (secondes, 1 à 60) :"));?>
				<div class="tooltip-container">
				<span class="exclamation-mark">!</span>
				<div class="tooltip-text"><?php echo(_("Vide : 25 secondes. Pour un seul répondant, le repère nbsec->20 dans la description de son événement de l'agenda a priorité sur ce réglage."));?></div>
				</div>
			</div>
			<p><input value="<?php echo $ui->ringtime === null ? "" : intval($ui->ringtime);?>" name="ringtime" type="number" min="1" max="60" placeholder="<?php echo(_("par défaut : 25"));?>"></p>
			<div class="login-title"><label for="pressone"><?php echo(_("Faire le 1 pour accepter l'appel :"));?></label>
				<div class="tooltip-container">
				<span class="exclamation-mark">!</span>
				<div class="tooltip-text"><?php echo(_("Pour un seul répondant, le repère faire1->o ou faire1->n dans la description de son événement de l'agenda a priorité sur ce réglage."));?></div>
				</div>
			</div>
			<p><select name="pressone" id="pressone" >
			  <option value="" <?php if ($ui->pressone === null) echo "selected";?>><?php echo(_("par défaut (oui)"));?></option>
			  <option value="1" <?php if ($ui->pressone === 1) echo "selected";?>><?php echo(_("oui"));?></option>
			  <option value="0" <?php if ($ui->pressone === 0) echo "selected";?>><?php echo(_("non"));?></option>
			</select> </p>
			<div class="login-title"><?php echo(_("Numéro de DID :"));?></div>
			<p><input value="<?php echo htmlspecialchars($this->webpageparent->userinformations->didnumber);?>" name="didnumber" type="text" placeholder="ex.4188882323"></p>
			<p> <label for="language" class="login-title"><?php echo(_("Langue :"));?></label>
			<select name="language" id="language" >
			  <option value="fr" <?php if ($this->webpageparent->userinformations->language == 'fr') echo "selected";?>>Français</option>
			  <option value="en" <?php if ($this->webpageparent->userinformations->language == 'en') echo "selected";?>>English</option>
			</select> </p>
			<?php echo $lienDeValidation;?>
			
			
			<p><input type="submit" value="<?php echo(_("Soumettre"));?>"></p>
		  </form>
		</div>
		</section>



