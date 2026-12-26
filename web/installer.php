<?php
declare(strict_types=1);
/* Installation / mise à jour des tables et création du compte éditeur. POST : cle (INSTALL_KEY), editeur, mot_de_passe (la 1re fois). */
require __DIR__ . '/inc/noyau.php';
require __DIR__ . '/inc/schema.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$cle = cfg('install_key');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strlen($cle) < 16 || !hash_equals($cle, (string)($_POST['cle'] ?? ''))) { http_response_code(403); exit("refusé\n"); }
installer_central();
foreach (array_column(lignes('SELECT id FROM m_clients'), 'id') as $id) installer_espace((int)$id);
$nom = mb_strtolower(trim((string)($_POST['editeur'] ?? '')));
$mdp = (string)($_POST['mot_de_passe'] ?? '');
if ($nom !== '' && mb_strlen($mdp) >= 12 && !val('SELECT COUNT(*) FROM m_editeurs')) {
    inserer('m_editeurs', ['identifiant' => $nom, 'hash' => password_hash($mdp, PASSWORD_DEFAULT)]);
    echo "compte éditeur créé\n";
}
echo "ok\n";
