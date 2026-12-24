<?php 
// Page principale : on prépare tout ici (appels à voip.ms, à un service d'adresse IP, aux journaux), la vue ne fait qu'afficher
$telephonie = $this->webpageparent->telephonie;
$nomFournisseur = $telephonie instanceof ClientServi ? $telephonie->nom() : null;
// La liste blanche d'adresses IP n'existe que chez voip.ms
$ipSelonVoipms = $ipSelonLeServeur = $ipExterne = '';
if ($telephonie instanceof ClientVoipms) {
	$ipSelonVoipms = $telephonie->lireIp();
	$ipSelonLeServeur = htmlspecialchars($_SERVER['SERVER_ADDR'] ?? '');
	$external_ip = file_get_contents('http://ipecho.net/plain');
	$ipExterne = htmlspecialchars($external_ip !== false ? $external_ip : '');
}
$renvois = $this->webpageparent->calendarmanager->groupeSonnerie()->lireRenvoisDuComite();
$estAdmin = $this->webpageparent->databasemanager->getcurrentuserprivilegelevel()<1;
$remindersmsdaybefore = new JournalDeTache("remindersmsdaybefore",$this->webpageparent->databasemanager->getcurrentuserid());
$remindersmshourbefore = new JournalDeTache("remindersmshourbefore",$this->webpageparent->databasemanager->getcurrentuserid());
$refreshallringgroupslog = $estAdmin ? new JournalDeTache("refreshallringgroups") : null;
// Le journal de l'utilisateur actuel (celui que la page « Forcer » et le cron de sonnerie écrivent)
$journalUtilisateur = $this->webpageparent->logmanager;

// Quand SwitchBoard répond lui-même aux appels, leur trace est ici
$journalAppels = $nomFournisseur === null ? null : new JournalDeTache("appels",$this->webpageparent->databasemanager->getcurrentuserid());

// La vue : ce que la personne voit, à partir des variables ci-dessus
include PORTAIL_DIRECTORY.'pages/utilisateur/mainpage.vue.php';
