#!/usr/bin/env php
<?php
// La mise à jour automatique, lancée comme un admin par la vraie console et comme un tech par SSH : une nouvelle
// version sur le faux GitHub, puis une panne provoquée à chaque point. La règle : une panne avant le remplacement
// de src/ laisse l'ancien code en marche, le téléphone de garde sonne, et on peut relancer.
require_once '/banc/commun/banc.php';
require_once '/banc/commun/mise_a_jour.php';

garderCopieInstallation();
$versionDepart = versionCode();

// --- Le moteur respecte les couches : rien à l'écran, rien de la requête, pas de SQL ---
$moteur = php_strip_whitespace(APPLI.'/src/modules/systeme/MiseAJour.php');
verifie(!preg_match('/\b(echo|print|die|exit)\b|\$_(POST|GET|REQUEST)|\b(SELECT|INSERT|UPDATE|DELETE|ALTER|CREATE) /', $moteur), "MiseAJour.php : ni echo, ni die, ni \$_POST, ni SQL");

// --- La mise à jour normale ---
reinstaller();
publierVersion();
$page = cliquerMettreAJour();
verifierInstallee("mise à jour normale");
verifie(glob(APPLI.'/backups/*/src') !== [], "mise à jour normale : l'ancien code est sauvegardé");
verifie(glob(APPLI.'/backups/*/BD.sql') !== [], "mise à jour normale : la BD est sauvegardée");
verifie(glob(APPLI.'/backups/*/vendor') === [] && !is_file(APPLI.'/vendor/marqueur-banc'), "mise à jour normale : vendor/ n'est pas remplacé, le zip est le même");
verifie(is_file(APPLI.'/backups/.htaccess') && is_file(APPLI.'/download/.htaccess'), "mise à jour normale : backups/ et download/ restent protégés");
verifie(is_file(APPLI.'/config/config.php'), "mise à jour normale : la configuration reste");
verifie(glob(APPLI.'/download/*') === [], "mise à jour normale : download/ est nettoyé");
verifie(str_contains($page, 'Mise à jour terminée') && str_contains($page, 'page=adminpanel'), "mise à jour normale : la console dit que c'est fini et offre le retour");
verifie(!preg_match('/erreur fatale|Fatal error/i', $page), "mise à jour normale : aucune erreur fatale à l'écran");
verifie(posix_getpwuid(fileowner(APPLI.'/src'))['name'] === 'www-data', "mise à jour normale : src/ appartient à www-data");
verifie(in_array(fileperms(APPLI.'/src/languages') & 0777, [0755, 0775], true), "mise à jour normale : dossiers en 0775 moins le umask, comme recurse_copy()");
verifie(glob(APPLI.'/logs/*log.txt') !== [], "mise à jour normale : le cron écrit son journal dans logs/, à la racine");
$reponse = requetePortail(PORTAIL.'?page=adminpanel');
verifie($reponse['code'] === 200 && !preg_match('/Fatal error|Uncaught /', $reponse['page']), "mise à jour normale : la console répond sur le nouveau code");

// La bannière a disparu, et une relance par SSH ne remplace rien pour rien
verifie(!str_contains($reponse['page'], 'update_choice'), "mise à jour normale : la bannière a disparu");
$sauvegardes = glob(APPLI.'/backups/*');
$relance = miseAJourParSsh();
verifie($relance['code'] === 0 && str_contains($relance['sortie'], 'déjà à jour'), "déjà à jour : la relance le dit (".$relance['sortie'].")");
verifie(glob(APPLI.'/backups/*') === $sauvegardes, "déjà à jour : aucune sauvegarde de plus");

// --- Rien du nouveau src/ n'est inclus après son remplacement ---
reinstaller();
$bombe = "<?php throw new Exception('BANC : inclus depuis le nouveau src/');\n";
publierVersion(function (string $racine) use ($bombe) {
	foreach (['pages/admin/successpage.php', 'pages/utilisateur/footer.php', 'pages/utilisateur/header.php'] as $page) {
		file_put_contents("$racine/SwitchBoard/src/portail/$page", $bombe);
	}
});
$page = cliquerMettreAJour();
verifie(versionCode() === VERSION_NEUVE, "fin de mise à jour : le nouveau code est en place");
verifie(str_contains($page, 'Mise à jour terminée') && !str_contains($page, 'BANC : inclus'), "fin de mise à jour : rien du nouveau src/ n'est inclus");
verifie(sonnerieFonctionne(), "fin de mise à jour : le groupe de sonnerie fonctionne après");

// Tous les .php du nouveau src/ piégés, par la console puis par SSH : avec l'autoload de l'amorce, une classe utilisée
// pour la première fois après le remplacement serait chargée depuis le nouveau src/. Le piège laisse une trace sur le
// disque, que son erreur s'affiche ou non.
$trace = ETAT_BANC.'/piege-declenche';
$piegerToutSrc = function (string $racine) use ($trace) {
	$piege = "<?php file_put_contents('$trace', __FILE__.\"\\n\", FILE_APPEND); throw new Exception('BANC : inclus depuis le nouveau src/');\n";
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$racine/SwitchBoard/src", FilesystemIterator::SKIP_DOTS)) as $fichier) {
		if ($fichier->getExtension() === 'php') {
			file_put_contents($fichier->getPathname(), $piege);
		}
	}
};
foreach (['la console' => fn() => cliquerMettreAJour(), 'SSH' => fn() => miseAJourParSsh()['sortie']] as $par => $lancer) {
	reinstaller();
	publierVersion($piegerToutSrc);
	@unlink($trace);
	$sortie = $lancer();
	verifie(versionCode() === VERSION_NEUVE && str_contains($sortie, 'Mise à jour terminée'), "tout le nouveau src/ piégé, par $par : la mise à jour finit");
	verifie(!file_exists($trace) && !str_contains($sortie, 'BANC : inclus'), "tout le nouveau src/ piégé, par $par : aucun de ses .php n'est chargé (".trim((string)@file_get_contents($trace)).")");
}
// Le piège lui-même fonctionne : le nouveau code, une fois chargé pour de bon, le déclenche
requetePortail(PORTAIL);
miseAJourParSsh();
$traces = (string)@file_get_contents($trace);
verifie(str_contains($traces, '/src/managementportal.php') && str_contains($traces, '/src/miseajour.php'), "le piège se déclenche dès que le portail ou miseajour.php tourne sur le nouveau code");

// --- Des migrations vides : elles sont inscrites, sans sauvegarde de la BD ---
reinstaller();
publierVersion(fn(string $racine) => remplacerMigrations($racine, [MIGRATION_INTERMEDIAIRE => '', MIGRATION_NEUVE => '']));
cliquerMettreAJour();
verifie(versionCode() === VERSION_NEUVE && migrationInscrite(MIGRATION_INTERMEDIAIRE) && migrationInscrite(), "version sans SQL : le code avance et les migrations vides sont inscrites");
verifie(glob(APPLI.'/backups/*/src') !== [] && glob(APPLI.'/backups/*/BD.sql') === [], "version sans SQL : aucune sauvegarde de la BD");
verifie(sonnerieFonctionne(), "version sans SQL : le groupe de sonnerie fonctionne après");

// --- De nouvelles dépendances : vendor/ est remplacé, par la console ---
reinstaller();
publierVersion(fn(string $racine) => changerDependances($racine));
cliquerMettreAJour();
verifierInstallee("nouvelles dépendances");
verifie(is_file(APPLI.'/vendor/marqueur-banc') && is_file(APPLI.'/vendor/autoload.php'), "nouvelles dépendances : vendor/ est remplacé");
verifie(glob(APPLI.'/backups/*/vendor/autoload.php') !== [], "nouvelles dépendances : l'ancien vendor/ est sauvegardé");

// --- Une version publiée : l'archive doit être celle de son commit ---
$publierRelease = function (string $sha) {
	file_put_contents(ETAT_BANC.'/github/release.json', json_encode(['tag_name' => 'v-banc', 'sha_du_banc' => $sha]));
	exec('chown www-data:www-data '.ETAT_BANC.'/github/release.json');
};
reinstaller();
publierVersion();
$publierRelease(str_repeat('f', 40));
cliquerMettreAJour();
verifierRienNAChange("archive d'une autre version");
verifie(glob(APPLI.'/backups/*/src') === [], "archive d'une autre version : aucun remplacement commencé");
$publierRelease(SHA_DE_L_ARCHIVE);
cliquerMettreAJour();
verifierInstallee("archive de la bonne version");
connecterAuPortail('admin');
$console = requetePortail(PORTAIL.'?page=adminpanel')['page'];
verifie(str_contains($console, 'Version '.VERSION_NEUVE.' : à jour') && !str_contains($console, 'version disponible') && !str_contains($console, 'migrations en attente'),
	"après l'installation : la console ne dit qu'une chose, « Version ".VERSION_NEUVE." : à jour »");

// --- Tag annoté : le tag mène à un objet tag, qui mène au commit. Le SHA de l'objet tag n'est pas celui de l'archive :
// l'installation ne réussit que si le code suit le tag jusqu'au commit. Un objet tag sans commit est une erreur claire. ---
reinstaller();
publierVersion();
$publierRelease(SHA_DE_L_ARCHIVE);
touch(ETAT_BANC.'/github/tag-annote-vide');
connecterAuPortail('admin');
$console = requetePortail(PORTAIL.'?page=adminpanel')['page'];
verifie(!str_contains($console, 'update_choice'), "tag annoté sans commit : la console n'offre aucune mise à jour");
$ssh = miseAJourParSsh();
verifie($ssh['code'] !== 0 && str_contains($ssh['sortie'], 'dernière version publiée'), "tag annoté sans commit : la mise à jour par SSH refuse et dit pourquoi (".$ssh['sortie'].")");
verifierRienNAChange("tag annoté sans commit");
unlink(ETAT_BANC.'/github/tag-annote-vide');
touch(ETAT_BANC.'/github/tag-annote');
cliquerMettreAJour();
verifierInstallee("tag annoté");
unlink(ETAT_BANC.'/github/tag-annote');

// --- GitHub ne peut pas dire quelle est la dernière release : jamais de repli sur la branche, qui peut contenir du
// code fusionné mais pas encore publié. Ici la branche a une nouvelle version : l'ancien code l'installait. ---
foreach (['dernière release illisible' => 'panne-release', 'tag de la release illisible' => 'panne-tag'] as $panne => $fichierDePanne) {
	reinstaller();
	publierVersion();
	if ($fichierDePanne === 'panne-tag') {
		$publierRelease(SHA_DE_L_ARCHIVE);
	}
	touch(ETAT_BANC."/github/$fichierDePanne");
	connecterAuPortail('admin');
	$console = requetePortail(PORTAIL.'?page=adminpanel')['page'];
	verifie(!str_contains($console, 'update_choice'), "$panne : la console n'offre aucune mise à jour");
	$ssh = miseAJourParSsh();
	verifie($ssh['code'] !== 0 && str_contains($ssh['sortie'], 'dernière version publiée'), "$panne : la mise à jour par SSH refuse et dit pourquoi (".$ssh['sortie'].")");
	verifie(glob(APPLI.'/backups/*/*') === [], "$panne : rien n'est sauvegardé ni déplacé");
	verifierRienNAChange($panne);
	verifierRelance($panne);
}

// --- Une release plus ancienne que la version installée (une release supprimée, la précédente redevient la dernière) :
// jamais de retour arrière par la mise à jour. Avant, la bannière comparait « différent » et le clic installait l'ancienne. ---
reinstaller();
$versionPlusAncienne = (string)((int)$versionDepart - 1);
publierVersion(function (string $racine) use ($versionPlusAncienne) {
	$json = json_encode(['codeVersion' => $versionPlusAncienne]);
	file_put_contents("$racine/SwitchBoard/src/updatejson/codeVersion.json", $json);
	file_put_contents(ETAT_BANC.'/github/depot/SwitchBoard/src/updatejson/codeVersion.json', $json);
});
$publierRelease(SHA_DE_L_ARCHIVE);
connecterAuPortail('admin');
$console = requetePortail(PORTAIL.'?page=adminpanel')['page'];
verifie(!str_contains($console, 'update_choice'), "release plus ancienne : la console n'offre aucune mise à jour");
verifie(str_contains($console, 'version publiée : '.$versionPlusAncienne.', plus ancienne'), "release plus ancienne : la console le dit");
$ssh = miseAJourParSsh();
verifie($ssh['code'] !== 0 && str_contains($ssh['sortie'], 'plus ancienne que la version installée'), "release plus ancienne : la mise à jour par SSH refuse et dit pourquoi (".$ssh['sortie'].")");
verifie(glob(APPLI.'/backups/*/*') === [], "release plus ancienne : rien n'est sauvegardé ni déplacé");
verifierRienNAChange("release plus ancienne");
verifierRelance("release plus ancienne");

// --- Pannes avant tout changement : à chaque fois, l'ancien code et la BD ne bougent pas, et on relance ---
$modifierJson = fn(string $fichier, string $contenu) => fn(string $racine) => file_put_contents("$racine/SwitchBoard/src/updatejson/$fichier", $contenu);
$modifierMigration = fn(string $contenu) => fn(string $racine) => remplacerMigrations($racine, [MIGRATION_NEUVE => $contenu]);
$pannes = [
	'archive absente' => fn() => publierVersion(null, false),
	'archive corrompue' => function () {
		publierVersion();
		file_put_contents(ETAT_BANC.'/github/depot.zip', 'pas une archive');
	},
	'archive tronquée' => function () {
		publierVersion();
		$archive = ETAT_BANC.'/github/depot.zip';
		file_put_contents($archive, substr(file_get_contents($archive), 0, intval(filesize($archive) / 2)));
	},
	'archive sans src/' => fn() => publierVersion(fn($racine) => exec("mv $racine/SwitchBoard/src $racine/SwitchBoard/autre")),
	'archive sans lesconstantes.php' => fn() => publierVersion(fn($racine) => unlink("$racine/SwitchBoard/src/commun/lesconstantes.php")),
	'dossier des migrations absent' => fn() => publierVersion(fn($racine) => exec("rm -rf $racine/SwitchBoard/src/updatejson/".NOM_DOSSIER_MIGRATIONS)),
	'codeVersion.json illisible' => fn() => publierVersion($modifierJson('codeVersion.json', 'pas du json')),
	'migration mal nommée' => fn() => publierVersion(fn($racine) => remplacerMigrations($racine, [MIGRATION_NEUVE => SQL_MIGRATION_NEUVE, 'banc-sans-date.sql' => ''])),
	'dépendances corrompues' => fn() => publierVersion(fn($racine) => array_map(fn($zip) => file_put_contents($zip, 'pas une archive'), glob("$racine/SwitchBoard/src/precompiled*.zip"))),
	'zip de dépendances absent' => fn() => publierVersion(fn($racine) => array_map('unlink', glob("$racine/SwitchBoard/src/precompiled*.zip"))),
	'migration SQL invalide' => fn() => publierVersion($modifierMigration("CECI N'EST PAS DU SQL;\n")),
	'erreur sur la 2e instruction' => fn() => publierVersion($modifierMigration("SELECT 1; CECI N'EST PAS DU SQL;\n")),
];
foreach ($pannes as $panne => $preparer) {
	reinstaller();
	$preparer();
	$page = cliquerMettreAJour();
	verifie(str_contains($page, 'alert-error'), "$panne : la console dit que ça a échoué");
	verifierRienNAChange($panne);
	verifierRelance($panne);
}

// --- Deux migrations, la première bonne et la seconde invalide : seule la première est inscrite ---
reinstaller();
$deuxMigrations = fn(string $seconde) => fn(string $racine) => remplacerMigrations($racine, [
	MIGRATION_INTERMEDIAIRE => 'CREATE TABLE bancmigration (id int);', MIGRATION_NEUVE => $seconde]);
publierVersion($deuxMigrations("CECI N'EST PAS DU SQL;"));
$page = cliquerMettreAJour();
verifie(migrationInscrite(MIGRATION_INTERMEDIAIRE) && !migrationInscrite() && tableMigree(), "deux migrations : seule la première est faite et inscrite");
verifie(versionCode() === $versionDepart, "deux migrations : l'ancien code reste en place");
verifie(str_contains($page, 'La migration '.MIGRATION_NEUVE.' a échoué'), "deux migrations : le message dit laquelle a échoué");
verifie(sonnerieFonctionne(), "deux migrations : le groupe de sonnerie fonctionne après");
publierVersion($deuxMigrations('CREATE TABLE bancmigration2 (id int);'));
cliquerMettreAJour();
verifie(migrationInscrite() && versionCode() === VERSION_NEUVE, "deux migrations : la relance finit le travail");
verifie(connexionBD()->query("SHOW TABLES LIKE 'bancmigration2'")->num_rows === 1, "deux migrations : la relance ne joue que la seconde");
verifie(sonnerieFonctionne(), "deux migrations : le groupe de sonnerie fonctionne après la relance");

// --- Dossiers impossibles à écrire : arrêt au premier point. Par SSH : sans download/, la console ne voit même
// pas la nouvelle version. ---
$dossiersFermes = [
	'sauvegarde impossible' => APPLI.'/backups',
	'download/ fermé' => APPLI.'/download',
	'verrous fermés' => APPLI.'/config/locks',
];
foreach ($dossiersFermes as $panne => $dossier) {
	reinstaller();
	publierVersion();
	exec("mkdir -p $dossier && chown root:root $dossier && chmod 755 $dossier");
	$ssh = miseAJourParSsh();
	verifie($ssh['code'] !== 0 && str_contains($ssh['sortie'], "Droit d'écriture manquant"), "$panne : la mise à jour le dit (".$ssh['sortie'].")");
	verifie(glob(APPLI.'/backups/*/*') === [], "$panne : rien n'est sauvegardé ni déplacé");
	exec("chown -R www-data:www-data $dossier");
	verifierRienNAChange($panne);
	verifierRelance($panne);
}

// Des restes d'un essai précédent impossibles à effacer
reinstaller();
publierVersion();
exec('mkdir '.APPLI.'/download/reste && touch '.APPLI.'/download/reste/fichier && chown -R root:root '.APPLI.'/download/reste');
$ssh = miseAJourParSsh();
verifie($ssh['code'] !== 0 && str_contains($ssh['sortie'], 'download/'), "restes de download/ : la mise à jour le dit (".$ssh['sortie'].")");
exec('rm -rf '.APPLI.'/download/reste');
verifierRienNAChange("restes de download/");
verifierRelance("restes de download/");

// Un fichier de verrou à root laisserait croire au verrou pris, sans rien tenir
reinstaller();
publierVersion();
$fichierVerrou = APPLI.'/config/locks/refreshallringgroups.lock';
exec("mkdir -p ".dirname($fichierVerrou)." && chown www-data:www-data ".dirname($fichierVerrou)." && touch $fichierVerrou && chown root:root $fichierVerrou && chmod 644 $fichierVerrou");
cliquerMettreAJour();
exec("chown www-data:www-data $fichierVerrou");
verifierRienNAChange("fichier de verrou à root");
verifierRelance("fichier de verrou à root");

// La sauvegarde échoue alors que backups/ est ouvert : une vue l'arrête (elle ne copie que les tables, voir DumpBD)
reinstaller();
publierVersion();
$bd = connexionBD();
$bd->query('CREATE TABLE bancvue_source (id int)');
$bd->query('CREATE VIEW bancvue AS SELECT id FROM bancvue_source');
$bd->query('DROP TABLE bancvue_source');
$page = cliquerMettreAJour();
verifie(str_contains($page, 'Backup error'), "dump de la BD en échec : la console le dit");
$bd->query('DROP VIEW bancvue');
verifierRienNAChange("dump de la BD en échec");
verifierRelance("dump de la BD en échec");

// --- Le verrou du cron de sonnerie est occupé : arrêt, rien n'a changé ---
reinstaller();
publierVersion();
$bloqueur = tenirVerrou('refreshallringgroups');
$page = cliquerMettreAJour();
verifie(str_contains($page, 'quelques minutes'), "verrou occupé : la console demande de réessayer");
libererVerrou($bloqueur);
verifierRienNAChange("verrou occupé");
verifierRelance("verrou occupé");

// --- Deux mises à jour en même temps : la seconde n'efface pas le travail de la première ---
reinstaller();
publierVersion(fn(string $racine) => migrationQuiDort($racine, 4));
$miseAJour = demarrerMiseAJourQuiDort();
$seconde = miseAJourParSsh();
verifie($seconde['code'] !== 0 && str_contains($seconde['sortie'], 'déjà en cours'), "deux mises à jour : la seconde refuse de partir (".$seconde['sortie'].")");
proc_close($miseAJour);
verifierInstallee("deux mises à jour");

// --- Un cron qui tombe pendant la mise à jour : le passage saute, sans signal d'échec ---
reinstaller();
publierVersion(fn(string $racine) => migrationQuiDort($racine, 5));
$miseAJour = demarrerMiseAJourQuiDort();
viderJournalFaux();
$cron = lancerCron('refreshallringgroups.php');
verifie($cron['code'] === 0 && str_contains($cron['sortie'], 'mise à jour de SwitchBoard en cours'), "cron pendant la mise à jour : le passage saute (code {$cron['code']})");
verifie(!in_array('/banc-ringgroup/fail', pingsSignalDeVie('ringgroup'), true), "cron pendant la mise à jour : aucun signal d'échec (".implode(',', pingsSignalDeVie('ringgroup')).")");
verifie(methodesVoipms('banc-autonome') === [], "cron pendant la mise à jour : aucun appel à voip.ms");
$codeMiseAJour = proc_close($miseAJour);
verifie($codeMiseAJour === 0, "cron pendant la mise à jour : la mise à jour va au bout (code $codeMiseAJour)");
verifierInstallee("cron pendant la mise à jour");

// --- Un vrai chevauchement entre deux crons : le signal d'échec reste ---
reinstaller();
$bloqueur = tenirVerrou('refreshallringgroups');
viderJournalFaux();
$cron = lancerCron('refreshallringgroups.php');
verifie(str_contains($cron['sortie'], 'chevauchement détecté'), "vrai chevauchement : le cron abandonne");
verifie(pingsSignalDeVie('ringgroup') === ['/banc-ringgroup/fail'], "vrai chevauchement : le signal d'échec reste (".implode(',', pingsSignalDeVie('ringgroup')).")");
libererVerrou($bloqueur);
verifie(sonnerieFonctionne(), "vrai chevauchement : le groupe de sonnerie fonctionne après");

// --- Arrêt brutal au milieu d'une migration : l'ancien code tourne encore et la relance réussit ---
reinstaller();
publierVersion(fn(string $racine) => migrationQuiDort($racine, 4));
tuerMiseAJour(demarrerMiseAJourQuiDort());
verifierRienNAChange("arrêt brutal");
$relance = miseAJourParSsh();
verifie($relance['code'] === 0, "arrêt brutal : la relance réussit (".$relance['sortie'].")");
verifierInstallee("arrêt brutal, relance");

// La limite : une instruction déjà reçue par le serveur va au bout sans PHP, et la migration est faite sans être
// inscrite. La relance s'arrête, et son message dit quoi corriger.
reinstaller();
publierVersion(fn(string $racine) => remplacerMigrations($racine, [MIGRATION_NEUVE => 'SELECT SLEEP(1); '.SQL_MIGRATION_NEUVE]));
tuerMiseAJour(demarrerMiseAJourQuiDort());
sleep(2);
verifie(tableMigree() && !migrationInscrite(), "arrêt brutal sur du DDL : le serveur finit l'instruction, la migration n'est pas inscrite");
$relance = miseAJourParSsh();
verifie($relance['code'] !== 0 && str_contains($relance['sortie'], "défaites ce qu'elle a déjà fait"), "arrêt brutal sur du DDL : la relance s'arrête et dit quoi corriger (".$relance['sortie'].")");
verifie(versionCode() === $versionDepart && sonnerieFonctionne(), "arrêt brutal sur du DDL : l'ancien code tourne encore");
connexionBD()->query('DROP TABLE bancmigration');
$relance = miseAJourParSsh();
verifie($relance['code'] === 0, "arrêt brutal sur du DDL : la migration défaite, la relance réussit");
verifierInstallee("arrêt brutal sur du DDL, relance");

// --- Le remplacement de vendor/ échoue : l'ancien revient, et la relance finit le travail ---
// Pendant que la migration dort, le nouveau dossier devient impossible à déplacer pour www-data : déplacer un
// dossier vers un autre parent demande le droit d'écriture sur ce dossier. Aucun crochet dans le code.
reinstaller();
publierVersion(function (string $racine) {
	migrationQuiDort($racine, 3);
	changerDependances($racine);
});
$miseAJour = demarrerMiseAJourQuiDort();
$vendorNeuf = APPLI.'/download/dependances/vendor';
exec("chown root:root $vendorNeuf && chmod 555 $vendorNeuf");
$codeMiseAJour = proc_close($miseAJour);
verifie($codeMiseAJour !== 0, "remplacement de vendor/ en échec : la mise à jour le dit");
verifie(is_file(APPLI.'/vendor/autoload.php') && !is_file(APPLI.'/vendor/marqueur-banc'), "remplacement de vendor/ en échec : l'ancien vendor/ revient");
verifie(versionCode() === $versionDepart, "remplacement de vendor/ en échec : l'ancien code reste en place");
verifie(sonnerieFonctionne(), "remplacement de vendor/ en échec : le groupe de sonnerie fonctionne après");
exec("chown -R www-data:www-data ".APPLI."/download && chmod 755 $vendorNeuf");
cliquerMettreAJour();
verifie(versionCode() === VERSION_NEUVE && is_file(APPLI.'/vendor/marqueur-banc'), "remplacement de vendor/ en échec : la relance finit le travail");
verifie(sonnerieFonctionne(), "remplacement de vendor/ en échec : le groupe de sonnerie fonctionne après la relance");

// --- Le second renommage de src/ échoue : src/ revient, et vendor/ aussi. Même méthode que pour vendor/. ---
reinstaller();
publierVersion(function (string $racine) {
	migrationQuiDort($racine, 3);
	changerDependances($racine);
});
$miseAJour = demarrerMiseAJourQuiDort();
$srcNeuf = APPLI.'/download/'.RACINE_ARCHIVE.'/SwitchBoard/src';
exec("chown root:root $srcNeuf && chmod 555 $srcNeuf");
$codeMiseAJour = proc_close($miseAJour);
verifie($codeMiseAJour !== 0, "second renommage en échec : la mise à jour le dit (".file_get_contents('/tmp/sortie-maj').")");
verifie(is_file(APPLI.'/src/managementportal.php') && versionCode() === $versionDepart, "second renommage en échec : l'ancien src/ revient");
verifie(glob(APPLI.'/backups/*/src') === [], "second renommage en échec : il n'est plus dans backups/");
verifie(!is_file(APPLI.'/vendor/marqueur-banc') && is_file(APPLI.'/vendor/autoload.php'), "second renommage en échec : l'ancien vendor/ revient");
verifie(migrationInscrite(), "second renommage en échec : la BD garde sa migration (compatible avec l'ancien code)");
verifie(sonnerieFonctionne(), "second renommage en échec : le groupe de sonnerie fonctionne après");
exec("chown -R www-data:www-data ".APPLI."/download && chmod 755 $srcNeuf");
cliquerMettreAJour();
verifie(versionCode() === VERSION_NEUVE && is_file(APPLI.'/vendor/marqueur-banc'), "second renommage en échec : la relance finit le travail");
verifie(sonnerieFonctionne(), "second renommage en échec : le groupe de sonnerie fonctionne après la relance");

// --- src/miseajour.php : réussite sous www-data, sans allow_url_fopen comme sur cPanel ---
reinstaller();
publierVersion();
$ssh = miseAJourParSsh('-d allow_url_fopen=0');
verifie($ssh['code'] === 0 && str_contains($ssh['sortie'], 'Mise à jour terminée'), "par SSH : réussite sous www-data, sans allow_url_fopen (".$ssh['sortie'].")");
verifie(journalFaux('codeload.github.com') !== [], "par SSH : l'archive suit la redirection de GitHub");
verifierInstallee("par SSH");
verifie(commitInstalle() === '', "par SSH : une mise à jour ordinaire ne note aucun commit");

// --- Mode de développement (SB_UPDATE_BRANCH) : la mise à jour suit les commits de la branche, pas les numéros ---
$branche = 'essai/banc'; // une barre oblique, comme dans bien des noms de branche
$shaUn = 'abc1234'.str_repeat('1', 33);
$shaDeux = 'def5678'.str_repeat('2', 33);
reinstaller();
publierVersion();
publierBranche($shaUn);
verifie(str_starts_with(consoleVoitUneMiseAJour($branche), 'true'), "branche, premier commit : la console le voit (".consoleVoitUneMiseAJour($branche).")");
$ssh = miseAJourParSsh('', $branche);
verifie($ssh['code'] === 0 && str_contains($ssh['sortie'], "Branche de développement $branche, commit abc1234"), "branche, premier commit : installé, et la sortie dit quel commit (".$ssh['sortie'].")");
verifierInstallee("branche, premier commit");
verifie(commitInstalle() === $shaUn, "branche, premier commit : le commit installé est noté (".commitInstalle().")");
verifie(str_starts_with(consoleVoitUneMiseAJour($branche), 'false'), "branche, premier commit : ensuite, la console ne voit plus rien à installer");

// Un deuxième push, au même numéro de version : avant, « déjà à jour » ; maintenant, il s'installe
publierVersion(fn(string $racine) => touch("$racine/SwitchBoard/src/marqueur-commit-deux"), true, 'Switchboarders-SwitchBoard-def5678');
publierBranche($shaDeux);
verifie(str_starts_with(consoleVoitUneMiseAJour($branche), 'true'), "branche, deuxième commit au même numéro : la console le voit");
$ssh = miseAJourParSsh('', $branche);
verifie($ssh['code'] === 0 && str_contains($ssh['sortie'], 'Mise à jour terminée'), "branche, deuxième commit au même numéro : installé (".$ssh['sortie'].")");
verifie(is_file(APPLI.'/src/marqueur-commit-deux') && commitInstalle() === $shaDeux, "branche, deuxième commit : le nouveau code est en place, et son commit noté");
verifie(sonnerieFonctionne(), "branche, deuxième commit : le groupe de sonnerie fonctionne après");
$ssh = miseAJourParSsh('', $branche);
verifie($ssh['code'] === 0 && str_contains($ssh['sortie'], 'déjà à jour'), "branche, même commit : déjà à jour (".$ssh['sortie'].")");

// L'archive doit être celle du commit annoncé, comme pour une release
publierBranche(str_repeat('f', 40));
$ssh = miseAJourParSsh('', $branche);
verifie($ssh['code'] !== 0 && str_contains($ssh['sortie'], 'ne correspond pas'), "branche, archive d'un autre commit : refusée (".$ssh['sortie'].")");
verifie(is_file(APPLI.'/src/marqueur-commit-deux') && commitInstalle() === $shaDeux, "branche, archive d'un autre commit : le code installé ne bouge pas");

// GitHub ne donne pas le commit (branche inconnue) : une erreur claire, et rien ne s'installe
unlink(ETAT_BANC.'/github/branche.json');
$erreur = "pas donné le commit de la branche $branche";
$console = consoleVoitUneMiseAJour($branche);
verifie(str_contains($console, 'false') && str_contains($console, $erreur), "branche inconnue de GitHub : la console n'offre rien et dit pourquoi ($console)");
$ssh = miseAJourParSsh('', $branche);
verifie($ssh['code'] !== 0 && str_contains($ssh['sortie'], $erreur), "branche inconnue de GitHub : la mise à jour échoue et dit pourquoi (".$ssh['sortie'].")");
verifie(is_file(APPLI.'/src/marqueur-commit-deux') && commitInstalle() === $shaDeux, "branche inconnue de GitHub : le code installé ne bouge pas");

// Sans SB_UPDATE_BRANCH, rien ne change : les numéros décident, même sur un serveur qui a suivi une branche
publierBranche($shaUn);
verifie(str_starts_with(consoleVoitUneMiseAJour(), 'false'), "sans SB_UPDATE_BRANCH : la console compare les numéros, comme avant");
$ssh = miseAJourParSsh();
verifie($ssh['code'] === 0 && str_contains($ssh['sortie'], 'déjà à jour'), "sans SB_UPDATE_BRANCH : déjà à jour au même numéro, comme avant (".$ssh['sortie'].")");

// --- Un jeton GitHub révoqué : le dépôt est public, la vérification et la mise à jour se font sans lui, et la console le dit ---
reinstaller();
publierVersion();
$configOrigine = file_get_contents(APPLI.'/config/config.php');
// Juste après la balise d'ouverture : le fichier finit par une balise de fermeture, et une ligne ajoutée à la fin serait affichée au lieu d'être lue
file_put_contents(APPLI.'/config/config.php', preg_replace('/^<\?php/', '<'."?php\n\$githubtoken = 'jeton-revoque-banc';", $configOrigine, 1));
@unlink(ETAT_BANC.'/github-jetons.txt');
connecterAuPortail('admin');
$console = requetePortail(PORTAIL.'?page=adminpanel')['page'];
verifie(str_contains($console, 'update_choice') && str_contains($console, 'version disponible : '.VERSION_NEUVE), "jeton révoqué : la console voit la nouvelle version, demandée sans jeton");
verifie(str_contains($console, 'GitHub refuse le jeton configuré') && !str_contains($console, 'Vérification des mises à jour impossible'), "jeton révoqué : la console dit de retirer ou remplacer le jeton");
verifie(!str_contains($console, 'jeton-revoque-banc'), "jeton révoqué : le jeton n'est pas affiché");
$ssh = miseAJourParSsh();
verifie($ssh['code'] === 0 && str_contains($ssh['sortie'], 'Mise à jour terminée'), "jeton révoqué : la mise à jour par SSH passe sans le jeton (".$ssh['sortie'].")");
verifierInstallee("jeton révoqué");
$jetons = array_count_values(@file(ETAT_BANC.'/github-jetons.txt', FILE_IGNORE_NEW_LINES) ?: []);
verifie(($jetons['refuse'] ?? 0) >= 2 && ($jetons['sans'] ?? 0) >= 2 && !isset($jetons['accepte']), "jeton révoqué : GitHub a reçu le jeton, l'a refusé, puis des demandes sans jeton (".json_encode($jetons).")");
file_put_contents(APPLI.'/config/config.php', $configOrigine);

// vendor/ absent : l'amorce ne l'exige plus, et miseajour.php démarre au lieu de mourir en silence sur le require
reinstaller();
publierVersion();
exec('rm -rf '.APPLI.'/vendor');
$ssh = miseAJourParSsh();
verifie(str_contains($ssh['sortie'], 'La mise à jour a échoué') && !str_contains($ssh['sortie'], 'Failed opening required'), "vendor/ absent : miseajour.php démarre et dit pourquoi il s'arrête (".$ssh['sortie'].")");
connu($ssh['code'] === 0 && is_file(APPLI.'/vendor/autoload.php'), "vendor/ absent : miseajour.php le remet en place (".$ssh['sortie'].")");

// Refus sous root et par le web, même avec la clé de cron
reinstaller();
publierVersion();
exec('php '.APPLI.'/src/miseajour.php 2>&1', $sortieRoot, $codeRoot);
verifie($codeRoot !== 0 && str_contains(implode(' ', $sortieRoot), 'docker exec -u www-data'), "par SSH : refus sous root, avec la marche à suivre");
oublierSession();
$web = requetePortail(dirname(PORTAIL).'/miseajour.php?key=clefactice');
verifie($web['code'] === 403, "par le web : refus même avec la clé de cron (code {$web['code']})");
verifierRienNAChange("refus sous root et par le web");

// --- Les droits de la console ---
reinstaller();
publierVersion();
connecterAuPortail('autonome');
$pageComite = requetePortail(PORTAIL.'?page=userinfo')['page'];
$aUnJeton = preg_match("/name='csrf_token' value='([^']+)'/", $pageComite, $jeton) === 1;
verifie($aUnJeton, "droits : le comité a un jeton CSRF valide");
$reponse = requetePortail(PORTAIL.'?page=adminpanel', ['csrf_token' => $jeton[1] ?? '', 'update_choice' => 'yes']);
verifie($reponse['code'] === 403, "droits : un comité ne peut pas lancer la mise à jour (code {$reponse['code']})");
oublierSession();
requetePortail(PORTAIL.'?page=adminpanel', ['update_choice' => 'yes']);
connecterAuPortail('admin');
$reponse = requetePortail(PORTAIL.'?page=adminpanel', ['update_choice' => 'yes']);
verifie($reponse['code'] === 403, "droits : un admin sans jeton CSRF non plus (code {$reponse['code']})");
$console = requetePortail(PORTAIL.'?page=adminpanel')['page'];
preg_match("/name='csrf_token' value='([^']+)'/", $console, $jeton);
$reponse = requetePortail(PORTAIL.'?page=adminpanel', ['csrf_token' => $jeton[1] ?? '', 'update_choice' => 'no']);
verifie(str_contains($reponse['page'], 'Update refused'), "droits : le refus de l'admin s'affiche comme avant");
verifierRienNAChange("droits");

// --- Installation neuve : ce que voit un nouveau serveur ---
exec('rm -rf '.APPLI.'/src '.APPLI.'/vendor');
exec('cp -a '.COPIE_SRC.' '.APPLI.'/src');
exec('cp -a '.COPIE_VENDOR.' '.APPLI.'/vendor');
viderEtatFaux();
viderBD();
ob_start();
$bd = new DatabaseManager();
ob_end_clean();
verifie(connexionBD()->query("SHOW TABLES LIKE 'alertecomite'")->num_rows === 1, "installation neuve : la table des alertes existe");
// La BD neuve a les tables du point de départ des migrations, ni plus ni moins, et leur définition est celle que donnent
// le point de départ puis les migrations. Les migrations par nom d'une installation neuve sont vérifiées par
// 32_migrations_par_nom.php.
preg_match_all('/CREATE TABLE `([a-z_]+)`.*?;\s*$/ms', DatabaseManager::structureDeDepart(), $definitions, PREG_SET_ORDER);
$normaliser = fn(string $sql) => preg_replace('/\s+/', ' ', trim(preg_replace('/ AUTO_INCREMENT=\d+/', '', $sql), "; \n"));
$definitionDe = fn(string $table) => $normaliser(connexionBD()->query("SHOW CREATE TABLE `$table`")->fetch_row()[1] ?? '');
$tablesNeuves = array_column(connexionBD()->query('SHOW TABLES')->fetch_all(), 0);
sort($tablesNeuves);
$tablesAttendues = array_column($definitions, 1);
sort($tablesAttendues);
verifie(count($definitions) === 10 && in_array('migrations_appliquees', $tablesAttendues, true) && $tablesNeuves === avecTablesDesMigrations($tablesAttendues),
	"installation neuve : les 10 tables du point de départ, dont celle des migrations, et celles des migrations, ni plus ni moins (".implode(',', $tablesNeuves).")");
$installees = array_combine($tablesAttendues, array_map($definitionDe, $tablesAttendues));
// La même BD refaite à la main : le point de départ seul, d'abord
viderBD();
$mysqli = connexionBD();
$mysqli->multi_query(DatabaseManager::structureDeDepart());
while ($mysqli->next_result()) {
}
$ecarts = [];
foreach ($definitions as [$texte, $table]) {
	if ($definitionDe($table) !== $normaliser($texte)) {
		$ecarts[] = $table;
	}
}
verifie($ecarts === [], "point de départ : chaque table a la définition écrite (écarts : ".implode(',', $ecarts).")");
// puis chaque migration, dans l'ordre des noms
foreach (glob(APPLI.'/src/updatejson/migrations/*.sql') as $migration) {
	$mysqli->multi_query(file_get_contents($migration));
	while ($mysqli->next_result()) {
	}
}
$ecarts = array_values(array_filter($tablesAttendues, fn($table) => $installees[$table] !== $definitionDe($table)));
verifie($ecarts === [], "installation neuve : chaque table est celle du point de départ suivi des migrations (écarts : ".implode(',', $ecarts).")");

oublierCopieInstallation();
finDuScenario();
