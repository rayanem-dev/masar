<?php
declare(strict_types=1);
/* Tâche de nuit : sauvegarde de toutes les auto-écoles et remise à zéro de la démo.
   Ligne de commande (tâche cron de l'hébergeur) ou POST avec cle=INSTALL_KEY. */
require __DIR__ . '/inc/noyau.php';
require __DIR__ . '/inc/schema.php';
require __DIR__ . '/inc/metier.php';
require __DIR__ . '/inc/sauvegarde.php';
require __DIR__ . '/inc/clients.php';
require __DIR__ . '/inc/demo.php';
header('Content-Type: text/plain; charset=utf-8');
if (PHP_SAPI !== 'cli' && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strlen(cfg('install_key')) < 16 || !hash_equals(cfg('install_key'), (string)($_POST['cle'] ?? '')))) {
    http_response_code(403);
    exit("refusé\n");
}
$echecs = 0;
foreach (ids_clients() as $cid) {
    try { sauvegarder($cid, 'auto'); echo "sauvegarde $cid : ok\n"; }
    catch (Throwable $e) { $echecs++; error_log("masar sauvegarde $cid : " . $e->getMessage()); echo "sauvegarde $cid : ECHEC\n"; }
}
demo_preparer();
if ($echecs && PHP_SAPI !== 'cli') http_response_code(500);
echo $echecs ? "$echecs echec(s)\n" : "termine\n";
