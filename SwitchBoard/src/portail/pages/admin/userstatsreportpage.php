<?php
require_once COMMUN_DIRECTORY.'statsreportrenderer.php';

echo boutonRetourConsole();

$iduser = intval($_GET['iduser'] ?? 0);
$utilisateur = $this->webpageparent->databasemanager->getuserbyid($iduser);
if (!$utilisateur) {
	echo "<p>"._("Utilisateur introuvable")."</p>";
	return;
}
$username = $utilisateur['username'];
renderStatsReportSection($iduser, $username, "iduser=".$iduser);
?>
