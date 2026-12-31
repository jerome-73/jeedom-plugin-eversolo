<?php
// Banc d'essai de la recopie d'écran : php -S 127.0.0.1:8084 -t tests/recopie tests/recopie/serveur.php
// Rend la vraie fenêtre (htmlRecopie + scriptRecopie) avec des substituts de Jeedom. Paramètres : ?ip=127.0.0.1&port=9599
// &commandes=0 (image seule) &qualite=fluide &actif=0 (option désactivée). Le lecteur factice est tests/recopie/lecteur-factice.js.
$racineRepo = dirname(__DIR__, 2);
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/plugins/eversolo/core/template/(.+)$#', $chemin, $r) && strpos($r[1], '..') === false && is_file($racineRepo . '/core/template/' . $r[1])) {
	header('Content-Type: application/javascript');
	readfile($racineRepo . '/core/template/' . $r[1]);
	return;
}
if (strpos($chemin, 'eversolo.ajax.php') !== false) {
	header('Content-Type: application/json');
	file_put_contents(sys_get_temp_dir() . '/evs_rc_ajax.txt', (string) ($_POST['action'] ?? '') . "\n", FILE_APPEND);
	echo json_encode(array('state' => 'ok', 'result' => true));
	return;
}
$tmp = sys_get_temp_dir() . '/evs-rc-banc-' . getmypid();
@mkdir($tmp . '/core/php', 0777, true);
@mkdir($tmp . '/plugins/eversolo', 0777, true);
file_put_contents($tmp . '/core/php/core.inc.php', '<?php
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic { public static $conf = array(); public static $droit = true; public function getConfiguration($k, $d = "") { return isset(self::$conf[$k]) ? self::$conf[$k] : $d; } public function hasRight($d) { return self::$droit; } public function getId() { return 7; } }
class cmd {} class log { public static function add($a, $b, $c = "") {} } class config { public static function byKey($k, $p = "core", $d = "") { return $d; } }
class cacheValeur { public function getValue($d = null) { return $d; } } class cache { public static function byKey($k) { return new cacheValeur(); } public static function set($k, $v, $d = 0) {} }
');
exec('cp -r ' . escapeshellarg($racineRepo . '/core') . ' ' . escapeshellarg($racineRepo . '/desktop') . ' ' . escapeshellarg($tmp . '/plugins/eversolo/'));
require_once $tmp . '/plugins/eversolo/core/class/eversolo.class.php';
// La recopie est inactive avec « Standard Jeedom »
eqLogic::$conf = array('affichage' => 'studio', 'ip' => isset($_GET['ip']) ? $_GET['ip'] : '127.0.0.1', 'recopieEcran' => (isset($_GET['actif']) && $_GET['actif'] === '0') ? 'non' : 'oui',
	'recopieQualite' => isset($_GET['qualite']) ? $_GET['qualite'] : 'auto', 'recopieTouches' => (isset($_GET['commandes']) && $_GET['commandes'] === '0') ? 'non' : 'oui');
$eq = (new ReflectionClass('eversolo'))->newInstanceWithoutConstructor();
$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES); };
$message = function ($t) use ($h) { return '<div class="alert alert-info">' . $h($t) . '</div>'; };
$html = new ReflectionMethod('eversolo', 'htmlRecopie'); $html->setAccessible(true);
$script = new ReflectionMethod('eversolo', 'scriptRecopie'); $script->setAccessible(true);
$corps = $html->invoke($eq, $h, $message);
$js = strpos($corps, 'data-evs-recopie') !== false ? $script->invoke($eq) : '';
if (isset($_GET['port'])) { $js = str_replace('"port":9599', '"port":' . intval($_GET['port']), $js); }
exec('rm -rf ' . escapeshellarg($tmp));
if (isset($_GET['csp'])) { header("Content-Security-Policy: default-src 'self' 'unsafe-inline' 'unsafe-eval'; connect-src 'self'"); } // CSP de Jeedom simulée
$theme = (isset($_GET['theme']) && $_GET['theme'] === 'clair') ? 'background:#f4f5f7;color:#1a1d24' : 'background:#161b24;color:#e8ecf3';
$largeur = isset($_GET['w']) ? intval($_GET['w']) : 740;
echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:0;padding:12px;' . $theme . ';font:14px sans-serif">'
	. '<style>' . file_get_contents($racineRepo . '/core/template/eversolo.recopie.css') . '</style>'
	. '<div id="m" style="width:' . $largeur . 'px;max-width:100%">' . $corps . '</div><script>var m = document.getElementById("m");m.addEventListener("click", function () {})' . "\n" . $js . '</script>';
