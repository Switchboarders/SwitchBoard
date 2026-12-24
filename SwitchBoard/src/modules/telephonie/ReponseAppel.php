<?php
/**
 * Ce qu'appel.php répond au fournisseur.
 */
class ReponseAppel {
	public function __construct(
		public readonly int $code,
		public readonly string $corps,
		public readonly string $type = 'text/xml; charset=utf-8',
	) {}
}
