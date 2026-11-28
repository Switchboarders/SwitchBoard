#!/usr/bin/env php
<?php
// Les migrations de la BD par nom (Chantier Versions, étape 2) : chaque fichier de updatejson/migrations/ absent de la
// table migrations_appliquees s'applique, dans l'ordre des noms, par la vraie mise à jour lancée par SSH. Deux branches
// ne se marchent pas dessus, une migration modifiée après coup est refusée, et une panne laisse l'ancien code en marche.
require_once '/banc/commun/banc.php';
require_once '/banc/commun/mise_a_jour.php';

const A = '20261201-0900-banc-a.sql';
const B = '20261202-0900-banc-b.sql';
const PLUS_ANCIENNE = '20261130-0900-banc-plus-ancienne.sql';
const QUI_ECHOUE = '20261203-0900-banc-qui-echoue.sql';
const SQL = [
	A => "CREATE TABLE banc_a (id int NOT NULL PRIMARY KEY) ENGINE=InnoDB;\n",
	B => "CREATE TABLE banc_b (id int NOT NULL PRIMARY KEY, texte varchar(20) NOT NULL DEFAULT '') ENGINE=InnoDB;\n",
	PLUS_ANCIENNE => "CREATE TABLE banc_plus_ancienne (id int) ENGINE=InnoDB;\n",
	// La première instruction passe, la seconde échoue : rien ne doit être inscrit
	QUI_ECHOUE => "CREATE TABLE banc_qui_echoue (id int) ENGINE=InnoDB;\nALTER TABLE banc_table_absente ADD COLUMN x int;\n",
];

function creerTableDesMigrations(): void {
	connexionBD()->query(file_get_contents(FICHIER_TABLE_DES_MIGRATIONS));
}
// La console d'administration, comme un admin la voit
function console(): string {
	connecterAuPortail('admin');
	return requetePortail(PORTAIL.'?page=adminpanel')['page'];
}

// Publie une version dont updatejson/migrations/ contient ces fichiers (nom => SQL), en plus de son README
function publierMigrations(array $fichiers, ?callable $modifier = null): void {
	publierVersion(function (string $racine) use ($fichiers, $modifier) {
		$dossier = "$racine/SwitchBoard/src/updatejson/migrations";
		foreach ($fichiers as $nom => $sql) {
			file_put_contents("$dossier/$nom", $sql);
		}
		file_put_contents("$racine/SwitchBoard/src/marqueur-nouveau-code.txt", "nouveau\n");
		if ($modifier !== null) {
			$modifier($racine);
		}
	});
}
function nouveauCodeEnPlace(): bool {
	return is_file(APPLI.'/src/marqueur-nouveau-code.txt');
}
// Le nouveau code est en place si la mise à jour a réussi : on le retire pour voir la mise à jour suivante
function oublierNouveauCode(): void {
	@unlink(APPLI.'/src/marqueur-nouveau-code.txt');
}

// La table, triée par nom : nom => [empreinte, version_code]
function inscrites(): array {
	$lignes = connexionBD()->query('SELECT nom, empreinte, version_code FROM migrations_appliquees ORDER BY nom')->fetch_all(MYSQLI_ASSOC);
	return array_combine(array_column($lignes, 'nom'), array_map(fn($ligne) => [$ligne['empreinte'], $ligne['version_code']], $lignes));
}
function inscritesAttendues(array $noms): array {
	sort($noms, SORT_STRING);
	return array_combine($noms, array_map(fn($nom) => [hash('sha256', SQL[$nom]), VERSION_NEUVE], $noms));
}
function tablesDuBanc(): array {
	return array_column(connexionBD()->query("SHOW TABLES LIKE 'banc\\_%'")->fetch_all(), 0);
}
// La structure des tables du banc, pour comparer deux bases
function structureDuBanc(): array {
	$structure = [];
	foreach (tablesDuBanc() as $table) {
		$structure[$table] = connexionBD()->query("SHOW CREATE TABLE `$table`")->fetch_row()[1];
	}
	ksort($structure);
	return $structure;
}

garderCopieInstallation();

// --- Installation neuve : la structure figée, la table des migrations, puis les migrations du dépôt ---
$figee = DatabaseManager::structureFigee();
$entreesAvecSql = array_filter(json_decode(file_get_contents(DOSSIER_UPDATEJSON.NOM_FICHIER_DB_VERSION), true)['versions'],
	fn(array $entree) => (int)$entree['noVersion'] > $figee['version'] && (isset($entree['file']) || trim((string)($entree['sql'] ?? '')) !== '')
		&& ($entree['file'] ?? '') !== basename(FICHIER_TABLE_DES_MIGRATIONS));
verifie($entreesAvecSql === [], "installation neuve : au-dessus de la structure figée {$figee['version']}, la seule entrée de dbVersion.json avec du SQL est le pont, que l'installation neuve applique elle-même");
$erreurs = installerBD();
verifie($erreurs === [], "installation neuve : aucune erreur (".implode(' | ', $erreurs).")");
preg_match_all('/CREATE TABLE `([a-z_]+)`/', $figee['sql'], $tablesFigees);
$tablesAttendues = array_merge($tablesFigees[1], ['migrations_appliquees']);
sort($tablesAttendues);
$tablesNeuves = array_column(connexionBD()->query('SHOW TABLES')->fetch_all(), 0);
sort($tablesNeuves);
verifie($tablesNeuves === $tablesAttendues, "installation neuve : les tables de la structure figée et migrations_appliquees, ni plus ni moins (".implode(',', $tablesNeuves).")");
verifie(connexionBD()->query("SELECT COUNT(*) FROM parameters WHERE paramname IN ('db version', 'date maj version')")->fetch_row()[0] == 0, "installation neuve : plus de ligne 'db version'");
verifie(inscrites() === [], "installation neuve : le dépôt n'a encore aucune migration, rien n'est inscrit");
// Avec des migrations dans le dépôt : appliquées et inscrites avec la version du code installé
$dossierDuDepot = DOSSIER_UPDATEJSON.NOM_DOSSIER_MIGRATIONS;
file_put_contents("$dossierDuDepot/".B, SQL[B]);
file_put_contents("$dossierDuDepot/".A, SQL[A]);
$erreurs = installerBD();
unlink("$dossierDuDepot/".A);
unlink("$dossierDuDepot/".B);
verifie($erreurs === [] && tablesDuBanc() === ['banc_a', 'banc_b'], "installation neuve avec migrations : elles sont appliquées (".implode(' | ', $erreurs).")");
$versionInstallee = versionCode();
verifie(inscrites() === [A => [hash('sha256', SQL[A]), $versionInstallee], B => [hash('sha256', SQL[B]), $versionInstallee]], "installation neuve avec migrations : inscrites avec la version du code installé ($versionInstallee)");
$structureNeuveAvecAB = structureDuBanc();

verifie(is_file(APPLI.'/src/updatejson/'.NOM_DOSSIER_MIGRATIONS.'/README.md'), "le dossier des migrations existe dans le dépôt, gardé par son README");
$fichiersDuDepot = Migrations::lireDossier(APPLI.'/src/updatejson/'.NOM_DOSSIER_MIGRATIONS);
verifie(array_filter(array_column($fichiersDuDepot, 'nom'), fn($nom) => !preg_match(Migrations::MOTIF_NOM, $nom)) === [], "les migrations du dépôt sont bien nommées");

// --- Deux migrations : appliquées dans l'ordre, inscrites avec leur empreinte et la version du code ---
reinstaller();
publierMigrations([B => SQL[B], A => SQL[A]]);
$maj = miseAJourParSsh();
verifie($maj['code'] === 0, "deux migrations : la mise à jour réussit (".$maj['sortie'].")");
verifie(strpos($maj['sortie'], A) < strpos($maj['sortie'], B), "deux migrations : appliquées dans l'ordre des noms");
verifie(inscrites() === inscritesAttendues([A, B]), "deux migrations : inscrites avec l'empreinte SHA-256 de leur contenu et la version du code");
verifie(tablesDuBanc() === ['banc_a', 'banc_b'], "deux migrations : les tables sont créées");
verifie(nouveauCodeEnPlace(), "deux migrations : le nouveau code est en place");
$structureAPuisB = structureDuBanc();
verifie($structureAPuisB === $structureNeuveAvecAB, "deux migrations : la même structure qu'une installation neuve qui les a");

// La console montre où en est la BD
$console = console();
verifie(str_contains($console, 'dernière migration de la BD : '.B.' | migrations en attente : 0'), "console : la dernière migration et aucune en attente");

// Rien de neuf : déjà à jour, et rien n'est rejoué
oublierNouveauCode();
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && str_contains($maj['sortie'], 'déjà à jour'), "rien de neuf : déjà à jour (".$maj['sortie'].")");
verifie(inscrites() === inscritesAttendues([A, B]) && !nouveauCodeEnPlace(), "rien de neuf : rien n'est rejoué ni remplacé");

// --- Une migration plus ancienne arrive après les autres (une branche fusionnée plus tard) : elle s'applique ---
publierMigrations([A => SQL[A], B => SQL[B], PLUS_ANCIENNE => SQL[PLUS_ANCIENNE]]);
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && !str_contains($maj['sortie'], A), "plus ancienne : seule la nouvelle est appliquée (".$maj['sortie'].")");
verifie(inscrites() === inscritesAttendues([A, B, PLUS_ANCIENNE]), "plus ancienne : elle est inscrite");
verifie(in_array('banc_plus_ancienne', tablesDuBanc(), true), "plus ancienne : sa table est créée");

// --- Une migration modifiée après son application : refusée, et rien ne change, pas même la nouvelle migration ---
oublierNouveauCode();
$sauvegardes = glob(APPLI.'/backups/*');
publierMigrations([A => SQL[A]."-- retouchée\n", B => SQL[B], PLUS_ANCIENNE => SQL[PLUS_ANCIENNE], QUI_ECHOUE => SQL[QUI_ECHOUE]]);
$maj = miseAJourParSsh();
verifie($maj['code'] !== 0 && str_contains($maj['sortie'], 'modifiées depuis leur application ('.A.')'), "modifiée : la mise à jour est refusée et nomme la migration (".$maj['sortie'].")");
verifie(inscrites() === inscritesAttendues([A, B, PLUS_ANCIENNE]) && !in_array('banc_qui_echoue', tablesDuBanc(), true), "modifiée : aucune migration n'est appliquée");
verifie(!nouveauCodeEnPlace() && glob(APPLI.'/backups/*') === $sauvegardes, "modifiée : ni code remplacé ni sauvegarde");
$console = console();
verifie(str_contains($console, 'dernière migration de la BD : '), "modifiée : la console s'affiche encore");

// --- Un .sql mal nommé : refusé ---
publierMigrations([A => SQL[A], B => SQL[B], PLUS_ANCIENNE => SQL[PLUS_ANCIENNE], 'Banc mal nommé.sql' => "SELECT 1;\n"]);
$maj = miseAJourParSsh();
verifie($maj['code'] !== 0 && str_contains($maj['sortie'], 'Banc mal nommé.sql est mal nommée'), "mal nommée : la mise à jour est refusée (".$maj['sortie'].")");
verifie(!nouveauCodeEnPlace(), "mal nommée : le code n'est pas remplacé");

// --- Une archive sans le dossier des migrations : refusée ---
publierMigrations([], fn(string $racine) => exec("rm -rf $racine/SwitchBoard/src/updatejson/migrations"));
$maj = miseAJourParSsh();
verifie($maj['code'] !== 0 && str_contains($maj['sortie'], 'Le dossier des migrations'), "sans dossier : la mise à jour est refusée (".$maj['sortie'].")");
verifie(!nouveauCodeEnPlace(), "sans dossier : le code n'est pas remplacé");

// --- Une migration qui échoue sur sa seconde instruction : pas inscrite, l'ancien code reste, la sonnerie fonctionne ---
publierMigrations([A => SQL[A], B => SQL[B], PLUS_ANCIENNE => SQL[PLUS_ANCIENNE], QUI_ECHOUE => SQL[QUI_ECHOUE]]);
$maj = miseAJourParSsh();
verifie($maj['code'] !== 0 && str_contains($maj['sortie'], 'La migration '.QUI_ECHOUE.' a échoué'), "échec : la mise à jour nomme la migration (".$maj['sortie'].")");
verifie(inscrites() === inscritesAttendues([A, B, PLUS_ANCIENNE]), "échec : la migration qui échoue n'est pas inscrite");
verifie(!nouveauCodeEnPlace(), "échec : l'ancien code reste en place");
verifie(sonnerieFonctionne(), "échec : le groupe de sonnerie fonctionne après");
// Réparée : on défait ce qu'elle a fait, une version corrigée est publiée, et seule elle s'applique
connexionBD()->query('DROP TABLE banc_qui_echoue');
$corrigee = "CREATE TABLE banc_qui_echoue (id int) ENGINE=InnoDB;\n";
publierMigrations([A => SQL[A], B => SQL[B], PLUS_ANCIENNE => SQL[PLUS_ANCIENNE], QUI_ECHOUE => $corrigee]);
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && nouveauCodeEnPlace(), "échec, relance : la mise à jour réussit (".$maj['sortie'].")");
verifie((inscrites()[QUI_ECHOUE][0] ?? '') === hash('sha256', $corrigee), "échec, relance : la version corrigée est inscrite");

// --- La BD a une migration que la nouvelle version ne connaît pas : on prévient, sans bloquer ---
oublierNouveauCode();
connexionBD()->query("INSERT INTO migrations_appliquees (nom, empreinte, version_code) VALUES ('20200101-0000-banc-disparue.sql', '', '1')");
publierMigrations([A => SQL[A], B => SQL[B], PLUS_ANCIENNE => SQL[PLUS_ANCIENNE], QUI_ECHOUE => $corrigee, '20261204-0900-banc-c.sql' => "SELECT 1;\n"]);
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && nouveauCodeEnPlace(), "en trop : la mise à jour réussit (".$maj['sortie'].")");
verifie(str_contains($maj['sortie'], 'ne connaît pas (20200101-0000-banc-disparue.sql)'), "en trop : elle prévient");
$console = console();
verifie(str_contains($console, 'migrations inconnues du code : 1'), "en trop : la console le montre");

// --- La même base, quel que soit l'ordre d'arrivée de deux branches ---
reinstaller();
publierMigrations([B => SQL[B]]);
$premiere = miseAJourParSsh();
publierMigrations([A => SQL[A], B => SQL[B]]);
$seconde = miseAJourParSsh();
verifie($premiere['code'] === 0 && $seconde['code'] === 0, "B puis A : les deux mises à jour réussissent (".$seconde['sortie'].")");
verifie(structureDuBanc() === $structureAPuisB && inscrites() === inscritesAttendues([A, B]), "B puis A : la même base qu'avec A et B ensemble");

// --- Le retour arrière de la BD fait reculer la table des migrations avec elle ---
reinstaller();
publierMigrations([A => SQL[A], B => SQL[B]]);
miseAJourParSsh();
$dumps = glob(APPLI.'/backups/*/BD.sql');
verifie(count($dumps) === 1, "retour arrière : la BD d'avant les migrations est sauvegardée");
(new DatabaseManager())->restoreDatabase($dumps[0]);
verifie(inscrites() === [] && tablesDuBanc() === [], "retour arrière : les migrations ne sont plus inscrites, et leurs tables sont parties");
$console = console();
verifie(str_contains($console, 'dernière migration de la BD : aucune | migrations en attente : 2'), "retour arrière : la console voit deux migrations en attente");
oublierNouveauCode();
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && inscrites() === inscritesAttendues([A, B]), "retour arrière, relance : les migrations s'appliquent de nouveau (".$maj['sortie'].")");
// Un dump d'avant la table elle-même : elle part avec les autres tables qu'il ne connaît pas
connexionBD()->query('DROP TABLE migrations_appliquees');
(new DatabaseManager())->backupDatabase('/tmp/banc-sans-table.sql');
creerTableDesMigrations();
(new DatabaseManager())->restoreDatabase('/tmp/banc-sans-table.sql');
verifie(connexionBD()->query("SHOW TABLES LIKE 'migrations_appliquees'")->num_rows === 0, "dump d'avant la table : la table est retirée");
unlink('/tmp/banc-sans-table.sql');

// --- Sans la table (une BD pas encore passée par la version « pont ») : refusé avec un message clair ---
publierMigrations([A => SQL[A]]);
oublierNouveauCode();
$maj = miseAJourParSsh();
verifie($maj['code'] !== 0 && str_contains($maj['sortie'], 'migrations_appliquees est absente'), "sans table : la mise à jour est refusée (".$maj['sortie'].")");
verifie(!nouveauCodeEnPlace(), "sans table : le code n'est pas remplacé");
$console = console();
verifie(str_contains($console, 'migrations de la BD illisibles'), "sans table : la console s'affiche et le dit");

reinstaller();
oublierCopieInstallation();
finDuScenario();
