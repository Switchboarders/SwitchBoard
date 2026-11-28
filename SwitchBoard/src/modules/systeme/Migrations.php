<?php
/**
 * Les migrations de la BD par nom : chaque changement de structure est un fichier de updatejson/migrations/, nommé
 * AAAAMMJJ-HHMM-description.sql, et la table migrations_appliquees retient ceux qui sont appliqués (nom et empreinte).
 * Il n'y a pas de compteur partagé : deux branches qui ajoutent chacune une migration ne se marchent pas dessus.
 *
 * Cette classe ne lit que des fichiers et compare des listes ; la BD est lue et écrite par DatabaseManager.
 */
final class Migrations {
	// Le nom donne l'ordre d'application : la date et l'heure d'abord, puis des mots en minuscules séparés par des tirets
	const MOTIF_NOM = '/^\d{8}-\d{4}-[a-z0-9]+(-[a-z0-9]+)*\.sql$/';
	const LONGUEUR_MAXIMALE_NOM = 190; // la colonne nom de migrations_appliquees

	/**
	 * Les migrations d'un dossier, dans l'ordre des noms. Les fichiers qui ne finissent pas par .sql (le README) sont
	 * laissés de côté ; un .sql mal nommé arrête tout, sinon il ne serait jamais appliqué sans que personne le voie.
	 *
	 * @return list<array{nom:string, sql:string, empreinte:string}> L'empreinte est le SHA-256 du contenu du fichier.
	 * @throws RuntimeException Si le dossier est absent, si un fichier est illisible ou mal nommé.
	 */
	public static function lireDossier(string $dossier): array {
		if (!is_dir($dossier)) {
			throw new RuntimeException(sprintf(_("Le dossier des migrations %s est introuvable."), $dossier));
		}
		$migrations = [];
		foreach (glob(rtrim($dossier, '/').'/*.sql') ?: [] as $fichier) {
			$nom = basename($fichier);
			if (!preg_match(self::MOTIF_NOM, $nom) || strlen($nom) > self::LONGUEUR_MAXIMALE_NOM) {
				throw new RuntimeException(sprintf(_("La migration %s est mal nommée : le nom attendu est AAAAMMJJ-HHMM-description.sql, en minuscules, sans accents."), $nom));
			}
			$sql = @file_get_contents($fichier);
			if ($sql === false) {
				throw new RuntimeException(sprintf(_("La migration %s est illisible."), $nom));
			}
			$migrations[$nom] = ['nom' => $nom, 'sql' => $sql, 'empreinte' => hash('sha256', $sql)];
		}
		ksort($migrations, SORT_STRING);
		return array_values($migrations);
	}

	/**
	 * Compare les fichiers aux migrations déjà appliquées.
	 *
	 * - enAttente : les fichiers absents de la table, dans l'ordre des noms, même plus anciens qu'un fichier appliqué
	 *   (la migration d'une branche fusionnée après une autre) ;
	 * - modifiees : les fichiers appliqués dont le contenu a changé depuis ;
	 * - enTrop : les noms de la table qu'aucun fichier ne porte (le code est plus vieux que la BD, après un retour
	 *   arrière du code, ou un fichier retiré).
	 *
	 * @param list<array{nom:string, sql:string, empreinte:string}> $fichiers De lireDossier().
	 * @param array<string, string> $appliquees Nom => empreinte, de DatabaseManager::lireMigrationsAppliquees().
	 * @return array{enAttente: list<array{nom:string, sql:string, empreinte:string}>, modifiees: list<string>, enTrop: list<string>}
	 */
	public static function comparer(array $fichiers, array $appliquees): array {
		$enAttente = [];
		$modifiees = [];
		foreach ($fichiers as $migration) {
			if (!isset($appliquees[$migration['nom']])) {
				$enAttente[] = $migration;
			} elseif ($appliquees[$migration['nom']] !== $migration['empreinte']) {
				$modifiees[] = $migration['nom'];
			}
		}
		$enTrop = array_values(array_diff(array_keys($appliquees), array_column($fichiers, 'nom')));
		sort($enTrop, SORT_STRING);
		return ['enAttente' => $enAttente, 'modifiees' => $modifiees, 'enTrop' => $enTrop];
	}
}
