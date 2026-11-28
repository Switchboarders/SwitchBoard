#!/usr/bin/env php
<?php
// La version « pont » (Chantier Versions, tâche 2c) : un serveur à la dernière version d'avant le pont passe aux
// migrations par nom avec son propre moteur de mise à jour, l'ancien, qui lit encore dbVersion.json. Le pont est la
// dernière entrée de dbVersion.json : il crée la table migrations_appliquees, vide. Ensuite, le nouveau moteur prend le
// relais. Le src/ d'avant le pont vient du commit que lancer.sh dépose dans le conteneur.
require_once '/banc/commun/banc.php';
require_once '/banc/commun/mise_a_jour.php';

const SRC_AVANT_LE_PONT = '/var/banc-src-avant-pont.tar';
const VERSION_AVANT_LE_PONT = '139';
const MIGRATION = '20261205-0900-banc-apres-pont.sql';
const SQL_MIGRATION = "CREATE TABLE banc_apres_pont (id int NOT NULL PRIMARY KEY) ENGINE=InnoDB;\n";

// Un serveur à la version d'avant le pont : son src/, et une BD créée par son propre code, avec les comités du banc
function installerAvantLePont(): void {
	reinstaller();
	exec('rm -rf /tmp/avant-pont '.APPLI.'/src && mkdir /tmp/avant-pont && tar -xf '.SRC_AVANT_LE_PONT.' -C /tmp/avant-pont'
		.' && mv /tmp/avant-pont/SwitchBoard/src '.APPLI.'/src && chown -R www-data:www-data '.APPLI.'/src && rm -rf /tmp/avant-pont');
	viderBD();
	$code = 'require "'.APPLI.'/src/commun/lesconstantes.php"; ob_start(); new DatabaseManager(); ob_end_clean();';
	exec('su -s /bin/sh www-data -c '.escapeshellarg('php -r '.escapeshellarg($code)).' 2>&1', $sortie);
	verifie($sortie === [], "avant le pont : l'ancien code crée sa BD sans erreur (".implode(' | ', $sortie).")");
	chargerComites();
	sonnerieSeulementPour([2]);
}

// La version du pont sur le faux GitHub : dbVersion.json du dépôt, qui finit par le pont, et updatejson/migrations/ n'a que $migrations
function publierLePont(array $migrations = []): void {
	publierVersion(fn(string $racine) => remplacerMigrations($racine, $migrations));
}

// L'ancien compteur de version de la BD, que seul l'ancien moteur lit et écrit
function versionBD(): string {
	return (string)(connexionBD()->query("SELECT paramvalue FROM parameters WHERE paramname = 'db version'")->fetch_row()[0] ?? '');
}
function tableDesMigrations(): bool {
	return connexionBD()->query("SHOW TABLES LIKE 'migrations_appliquees'")->num_rows === 1;
}
function nombreInscrites(): int {
	return (int)connexionBD()->query('SELECT COUNT(*) FROM migrations_appliquees')->fetch_row()[0];
}
// La structure de toute la BD, pour comparer deux bases
function structureBD(): array {
	$structure = [];
	foreach (connexionBD()->query('SHOW TABLES')->fetch_all() as [$table]) {
		$creation = connexionBD()->query("SHOW CREATE TABLE `$table`")->fetch_row()[1];
		$structure[$table] = preg_replace('/ AUTO_INCREMENT=\d+/', '', $creation);
	}
	ksort($structure);
	return $structure;
}
// La structure d'une installation neuve du code du dépôt, avec ces migrations dans son dossier
function structureInstallationNeuve(array $migrations): array {
	$dossier = DOSSIER_UPDATEJSON.NOM_DOSSIER_MIGRATIONS;
	foreach ($migrations as $nom => $sql) {
		file_put_contents("$dossier/$nom", $sql);
	}
	$erreurs = installerBD();
	foreach (array_keys($migrations) as $nom) {
		unlink("$dossier/$nom");
	}
	verifie($erreurs === [], "installation neuve à comparer : aucune erreur (".implode(' | ', $erreurs).")");
	return structureBD();
}

$versions = json_decode(file_get_contents(DOSSIER_UPDATEJSON.NOM_FICHIER_DB_VERSION), true)['versions'];
// Après le pont, codeVersion.json avance seul : dbVersion.json ne reçoit plus rien (il disparaît à la tâche 2e)
verifie(($versions[array_key_last($versions)]['file'] ?? '') === basename(FICHIER_TABLE_DES_MIGRATIONS) && (int)end($versions)['noVersion'] <= (int)versionCode(),
	"le pont est la dernière entrée de dbVersion.json, à un numéro qui ne dépasse pas codeVersion.json, et crée la table des migrations");
verifie(is_file(SRC_AVANT_LE_PONT), "le src/ d'avant le pont est déposé par lancer.sh");
if (!is_file(SRC_AVANT_LE_PONT)) {
	finDuScenario();
}
garderCopieInstallation();

// --- Le pont, par l'ancien moteur ---
installerAvantLePont();
verifie(versionCode() === VERSION_AVANT_LE_PONT && versionBD() === VERSION_AVANT_LE_PONT && !tableDesMigrations(), "avant le pont : code et BD en ".VERSION_AVANT_LE_PONT.", sans table des migrations");
publierLePont([MIGRATION => SQL_MIGRATION]);
$maj = miseAJourParSsh();
$noPont = (string)end($versions)['noVersion'];
verifie($maj['code'] === 0 && versionCode() === VERSION_NEUVE, "pont : l'ancien moteur installe la nouvelle version (".$maj['sortie'].")");
verifie(versionBD() === $noPont, "pont : l'ancien compteur est au numéro du pont (".versionBD().")");
verifie(tableDesMigrations() && nombreInscrites() === 0, "pont : la table des migrations existe, vide");
verifie(connexionBD()->query("SHOW TABLES LIKE 'banc_apres_pont'")->num_rows === 0, "pont : l'ancien moteur n'applique pas les migrations par nom, elles attendent le nouveau");
verifie(sonnerieFonctionne(), "pont : le groupe de sonnerie fonctionne après");
connecterAuPortail('admin');
$console = requetePortail(PORTAIL.'?page=adminpanel')['page'];
verifie(str_contains($console, 'dernière migration de la BD : aucune | migrations en attente : 1'), "pont : la console du nouveau code voit la migration en attente");
$structureApresPont = structureBD();

// --- Ensuite, le nouveau moteur applique les migrations par nom ---
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && str_contains($maj['sortie'], 'Migration de la base de données : '.MIGRATION), "après le pont : le nouveau moteur applique la migration (".$maj['sortie'].")");
verifie(nombreInscrites() === 1 && connexionBD()->query("SHOW TABLES LIKE 'banc_apres_pont'")->num_rows === 1, "après le pont : la migration est faite et inscrite");
verifie(sonnerieFonctionne(), "après le pont : le groupe de sonnerie fonctionne");
$structureApresMigration = structureBD();

// --- Le retour arrière d'avant le pont : code et BD reviennent, et le pont se refait ---
// La sauvegarde laissée par la mise à jour du pont est celle dont le code est d'avant le pont
$sauvegardeDuPont = '';
foreach (glob(APPLI.'/backups/*/src/updatejson/codeVersion.json') ?: [] as $fichier) {
	if ((string)(json_decode(file_get_contents($fichier))->codeVersion ?? '') === VERSION_AVANT_LE_PONT) {
		$sauvegardeDuPont = basename(dirname($fichier, 3));
	}
}
verifie($sauvegardeDuPont !== '', "retour arrière : la mise à jour du pont a gardé le code d'avant");
exec('su -s /bin/sh www-data -c '.escapeshellarg('php '.APPLI.'/src/utils/jobRestore.php '.escapeshellarg($sauvegardeDuPont).' --avec-bd 2>&1'), $sortie, $code);
verifie($code === 0, "retour arrière : jobRestore.php réussit (".implode(' | ', $sortie).")");
verifie(versionCode() === VERSION_AVANT_LE_PONT && versionBD() === VERSION_AVANT_LE_PONT && !tableDesMigrations(), "retour arrière : code et BD d'avant le pont, sans table des migrations");
verifie(sonnerieFonctionne(), "retour arrière : le groupe de sonnerie fonctionne");
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && tableDesMigrations() && versionBD() === $noPont, "retour arrière, relance : le pont se refait (".$maj['sortie'].")");

// --- Un pont interrompu après la création de la table, sans que le compteur avance : la relance passe ---
installerAvantLePont();
connexionBD()->query(file_get_contents(COPIE_SRC.'/updatejson/'.basename(FICHIER_TABLE_DES_MIGRATIONS))); // le src/ en place est l'ancien
publierLePont();
$maj = miseAJourParSsh();
verifie($maj['code'] === 0 && versionBD() === $noPont && versionCode() === VERSION_NEUVE, "pont interrompu, relance : il passe malgré la table déjà créée (".$maj['sortie'].")");
verifie(sonnerieFonctionne(), "pont interrompu, relance : le groupe de sonnerie fonctionne");

// --- Un serveur passé par le pont et une installation neuve ont la même structure de BD ---
// (les lignes 'db version' et 'date maj version' de parameters, restes de l'ancien moteur, sont des données)
verifie(structureInstallationNeuve([]) === $structureApresPont, "même structure : après le pont et en installation neuve");
verifie(structureInstallationNeuve([MIGRATION => SQL_MIGRATION]) === $structureApresMigration, "même structure : après le pont puis une migration, et en installation neuve avec elle");

reinstaller();
oublierCopieInstallation();
finDuScenario();
