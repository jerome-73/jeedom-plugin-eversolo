<?php
// Bancs d'essai : répond à la demande des styles et scripts communs (action « commun »), comme core/ajax/eversolo.ajax.php. À inclure après la classe eversolo.
if (!class_exists('translate')) { class translate { public static function exec($t, $f = '') { return preg_replace('/\{\{(.*?)\}\}/', '$1', $t); } } }
if (($_GET['action'] ?? '') === 'commun') {
	header('Content-Type: application/javascript; charset=utf-8');
	header('Cache-Control: private, max-age=31536000, immutable');
	echo eversolo::contenuCommun((string) $_GET['partie']);
	exit;
}
