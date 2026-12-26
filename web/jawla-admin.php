<?php
declare(strict_types=1);
/* Route d'administration JawlaDev : /jawla-admin/v1/… (contrats console et sauvegardes). Signature HMAC, aucune donnée métier. */
require __DIR__ . '/inc/noyau.php';
require __DIR__ . '/inc/schema.php';
require __DIR__ . '/inc/sauvegarde.php';
require __DIR__ . '/inc/clients.php';

function sortie(int $code, array $d): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $cle = cfg('jawla_admin_key');
    if (strlen($cle) < 32) sortie(503, ['ok' => false, 'err' => 'non_configure']);
    $methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $chemin = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $corps = (string)file_get_contents('php://input');
    debit('jd:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 60);
    $t = (int)($_SERVER['HTTP_X_JD_TIME'] ?? 0);
    $n = (string)($_SERVER['HTTP_X_JD_NONCE'] ?? '');
    $s = (string)($_SERVER['HTTP_X_JD_SIG'] ?? '');
    if (abs(time() - $t) > 120 || !preg_match('/^[a-f0-9]{16,64}$/', $n)
        || !hash_equals(hash_hmac('sha256', "$methode\n$chemin\n$t\n$n\n" . hash('sha256', $corps), $cle), $s)) sortie(401, ['ok' => false, 'err' => 'auth']);
    q('DELETE FROM m_nonces WHERE quand<?', [time() - 300]);
    try { q('INSERT INTO m_nonces (nonce,quand) VALUES (?,?)', [$n, time()]); }
    catch (PDOException $e) { sortie(401, ['ok' => false, 'err' => 'auth']); }

    if (!preg_match('#/jawla-admin/v1/(.+)$#', $chemin, $m)) sortie(404, ['ok' => false, 'err' => 'route']);
    $route = "$methode " . $m[1];
    $in = json_decode($corps, true);
    $in = is_array($in) ? $in : [];

    if ($route === 'GET ping') sortie(200, ['ok' => true, 'api' => 1, 'app' => 'masar', 'version' => version_app()]);
    if ($route === 'GET clients') sortie(200, ['api' => 1, 'app' => 'masar', 'version' => version_app(), 'generated' => date('c'), 'clients' => clients_liste()]);
    if ($route === 'GET sauvegardes') {
        $l = [];
        foreach (ids_clients() as $cid) $l = array_merge($l, liste_sauvegardes($cid));
        $ok = $l ? max(array_column($l, 'date')) : null;
        sortie(200, ['ok' => true, 'sauvegardes' => $l, 'derniere_ok' => $ok, 'prochaine' => null, 'rotation' => '7 quotidiennes + 12 mensuelles']);
    }
    if (preg_match('#^GET sauvegardes/((\d+)-[\w-]+)/fichier$#', $route, $f)) {
        $chem = chemin_sauvegarde((int)$f[2], $f[1]);
        header('Content-Type: application/octet-stream');
        header('Cache-Control: no-store');
        readfile($chem);
        exit;
    }
    if ($methode !== 'POST') sortie(404, ['ok' => false, 'err' => 'route']);

    // Actions : idempotentes (X-JD-Idem), une seule auto-école à la fois, jamais de suppression.
    $idem = (string)($_SERVER['HTTP_X_JD_IDEM'] ?? '');
    if (!preg_match('/^[a-f0-9]{16,64}$/', $idem)) sortie(400, ['ok' => false, 'err' => 'idem']);
    if (!val('SELECT GET_LOCK(?, 30)', ["masar_idem_$idem"])) sortie(409, ['ok' => false, 'err' => 'en_cours']);
    $deja = ligne('SELECT * FROM m_idem WHERE idem=?', [$idem]);
    if ($deja) sortie((int)$deja['code'], json_decode($deja['reponse'], true));
    $un = fn(int $id) => ['ok' => true, 'client' => clients_liste($id)[0] ?? null];
    switch ($route) {
        case 'POST evaluation':
            $r = $un(evaluation((string)($in['nom'] ?? ''), (string)($in['contact_email'] ?? ''), (int)($in['jours'] ?? 0)));
            break;
        case 'POST licence':
            $r = $un(action_licence((int)($in['id'] ?? 0), (string)($in['action'] ?? ''), $in));
            break;
        case 'POST sauvegarde':
            $cibles = ($in['espace'] ?? '') === 'tous' ? ids_clients() : [client((int)($in['espace'] ?? 0))['id']];
            $r = ['ok' => true, 'sauvegardes' => array_map(fn($c) => sauvegarder((int)$c, 'auto'), $cibles)];
            break;
        case 'POST restauration':
            $c = client((int)($in['espace'] ?? 0));
            if (($in['confirme'] ?? '') !== $c['nom']) throw new Refus('confirmation', 422);
            restaurer((int)$c['id'], (string)file_get_contents(chemin_sauvegarde((int)$c['id'], (string)($in['id'] ?? ''))));
            journal_editeur('restauration', (string)$in['id'], (int)$c['id']);
            $r = ['ok' => true];
            break;
        default:
            sortie(404, ['ok' => false, 'err' => 'route']);
    }
    inserer('m_idem', ['idem' => $idem, 'code' => 200, 'reponse' => json_encode($r, JSON_UNESCAPED_UNICODE), 'quand' => date('Y-m-d H:i:s')]);
    sortie(200, $r);
} catch (Refus $e) {
    sortie($e->http, ['ok' => false, 'err' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('masar jawla-admin : ' . $e->getMessage());
    sortie(500, ['ok' => false, 'err' => 'erreur']);
}
