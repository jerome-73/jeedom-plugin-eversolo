<?php
/*
 * Exécute une commande action du plugin hors Jeedom (Jeedom factice), comme un clic ou un scénario.
 * Usage : SIMU_JEEDOM=<arbre> php commande.php <id équipement> <logicalId> [valeur du curseur ou de la liste]
 * Sortie : « OK <durée ms> » ou « ERREUR <message> ».
 */
require_once getenv('SIMU_JEEDOM') . '/plugins/eversolo/core/class/eversolo.class.php';

/** Commande factice : type, logicalId et équipement fixés par le test */
class commandeTest extends eversoloCmd {
	public $lid, $equipement;
	function getType() { return 'action'; }
	function getLogicalId() { return $this->lid; }
	function getEqLogic() { return $this->equipement; }
	function getName() { return $this->lid; }
}

$c = new commandeTest();
$c->equipement = eqLogic::byId(intval($argv[1]));
$c->lid = $argv[2];
$debut = microtime(true);
try {
	$c->execute(isset($argv[3]) ? array('slider' => $argv[3], 'select' => $argv[3]) : array());
	printf("OK %d\n", (microtime(true) - $debut) * 1000);
} catch (Throwable $e) {
	echo 'ERREUR ' . $e->getMessage() . "\n";
}
