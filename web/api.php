<?php
declare(strict_types=1);
/* API de l'application : api.php?a=action (JSON). */
require __DIR__ . '/inc/noyau.php';
require __DIR__ . '/inc/schema.php';
require __DIR__ . '/inc/metier.php';
require __DIR__ . '/inc/sauvegarde.php';
require __DIR__ . '/inc/demo.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function repondre(array $d, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fichier(string $contenu, string $mime, string $nom): never
{
    header("Content-Type: $mime");
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^\w.-]/', '_', $nom) . '"');
    echo $contenu;
    exit;
}

try {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']), 'path' => '/']);
    session_name('masar');
    session_start();

    $a = (string)($_GET['a'] ?? '');
    $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $in = [];
    if ($post) {
        if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        else $in = $_POST;
        // Protection CSRF : en-tête que seul le script de l'application peut poser.
        if (($_SERVER['HTTP_X_MASAR'] ?? '') !== '1') throw new Refus('interdit', 403);
    }
    $str = fn(string $k) => is_scalar($in[$k] ?? null) ? trim((string)$in[$k]) : '';
    $num = fn(string $k) => (int)($in[$k] ?? $_GET[$k] ?? 0);
    $seulPost = function () use ($post) { if (!$post) throw new Refus('interdit', 405); };

    /* ---------- Sans connexion ---------- */
    if ($a === 'connexion') {
        $seulPost();
        $login = mb_strtolower($str('identifiant'));
        debit('cx:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 900);
        if ($login === 'demo') demo_preparer();
        else debit('cx:' . $login, 8, 900);
        $l = ligne('SELECT * FROM m_logins WHERE identifiant=?', [$login]);
        if ($l) espace((int)$l['client_id']);
        $u = $l ? ligne('SELECT * FROM {utilisateurs} WHERE id=? AND actif=1', [$l['utilisateur_id']]) : null;
        if (!$u || !password_verify((string)($in['mot_de_passe'] ?? ''), $u['hash'])) throw new Refus('identifiants_invalides', 401);
        session_regenerate_id(true);
        $_SESSION = ['cid' => (int)$l['client_id'], 'uid' => (int)$u['id']];
        maj('m_clients', (int)$l['client_id'], ['derniere_connexion' => date('Y-m-d H:i:s')]);
        repondre(['ok' => true]);
    }
    if ($a === 'deconnexion') { $seulPost(); $_SESSION = []; session_destroy(); repondre(['ok' => true]); }
    if ($a === 'invitation') {   // choix du mot de passe (lien reçu par e-mail)
        $seulPost();
        debit('inv:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 900);
        $i = ligne('SELECT * FROM m_invitations WHERE jeton=? AND expire>NOW()', [hash('sha256', $str('jeton'))]);
        if (!$i) throw new Refus('lien_invalide', 404);
        mot_de_passe_valide((string)($in['mot_de_passe'] ?? ''));
        espace((int)$i['client_id']);
        maj('utilisateurs', (int)$i['utilisateur_id'], ['hash' => password_hash($in['mot_de_passe'], PASSWORD_DEFAULT)]);
        q('DELETE FROM m_invitations WHERE id=?', [$i['id']]);
        repondre(['ok' => true, 'identifiant' => val('SELECT identifiant FROM {utilisateurs} WHERE id=?', [$i['utilisateur_id']])]);
    }
    if ($a === 'candidat_public') {   // lien / QR : lecture seule, un seul candidat
        $seulPost();
        debit('lien:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 60, 900);
        if (!preg_match('/^(\d+)\.([a-f0-9]{32})$/', $str('jeton'), $m)) throw new Refus('lien_invalide', 404);
        $cl = ligne('SELECT * FROM m_clients WHERE id=?', [(int)$m[1]]);
        if (!$cl || in_array(licence_etat($cl), ['suspendu', 'expire'], true)) throw new Refus('lien_invalide', 404);
        espace((int)$cl['id']);
        $c = ligne('SELECT * FROM {candidats} WHERE jeton=? AND archive=0', [hash('sha256', $m[2])]);
        if (!$c) throw new Refus('lien_invalide', 404);
        $s = soldes((int)$c['id'])[(int)$c['id']];
        repondre(['ok' => true, 'ecole' => ['nom' => reglage('ecole_nom'), 'telephone' => reglage('ecole_telephone'), 'adresse' => reglage('ecole_adresse')],
            'prenom' => $c['prenom'], 'heures' => heures($c),
            'categorie' => ligne('SELECT code, nom_fr, nom_en, nom_ar, h_code, h_conduite FROM {categories} WHERE id=?', [$c['categorie_id']]),
            'lecons' => lignes("SELECT debut, fin FROM {lecons} WHERE candidat_id=? AND statut='planifiee' AND debut>=CURDATE() ORDER BY debut LIMIT 10", [$c['id']]),
            'seances' => lignes('SELECT s.debut, s.theme FROM {seances} s JOIN {membres} m ON m.groupe_id=s.groupe_id WHERE m.candidat_id=? AND s.debut>=CURDATE() ORDER BY s.debut LIMIT 10', [$c['id']]),
            'examens' => lignes('SELECT type, date_examen, heure, lieu, resultat FROM {examens} WHERE candidat_id=? ORDER BY date_examen DESC', [$c['id']]),
            'solde' => $s, 'prochaine_echeance' => val('SELECT MIN(prevue_le) FROM {echeances} WHERE candidat_id=? AND prevue_le>=CURDATE()', [$c['id']]),
            'pieces' => lignes("SELECT type FROM {pieces} WHERE candidat_id=? AND statut<>'fournie'", [$c['id']])]);
    }

    /* ---------- Session ---------- */
    if (empty($_SESSION['uid'])) throw new Refus('non_connecte', 401);
    $client = ligne('SELECT * FROM m_clients WHERE id=?', [$_SESSION['cid']]);
    if (!$client) throw new Refus('non_connecte', 401);
    espace((int)$client['id']);
    $moi = ligne('SELECT id, nom, identifiant, role FROM {utilisateurs} WHERE id=? AND actif=1', [$_SESSION['uid']]);
    if (!$moi) throw new Refus('non_connecte', 401);
    $role = $moi['role'];
    $demo = (bool)$client['demo'];
    $etat = licence_etat($client);
    $exige = function (array $roles) use ($role) { if (!in_array($role, $roles, true)) throw new Refus('interdit', 403); };
    if ($a === 'moi') repondre(['ok' => true, 'moi' => $moi, 'etat' => $etat, 'fin' => $client['fin'], 'demo' => $demo, 'version' => version_app(),
        'reglages' => array_column(lignes('SELECT cle, valeur FROM {reglages}'), 'valeur', 'cle')]);
    // Licence : expirée ou suspendue = plus d'accès ; délai de grâce = lecture seule (la sauvegarde reste possible).
    if (in_array($etat, ['suspendu', 'expire'], true)) throw new Refus('licence_' . $etat, 402);
    if ($post && $etat === 'grace' && $a !== 'sauvegarde_creer') throw new Refus('lecture_seule', 402);
    $pasDemo = function () use ($demo) { if ($demo) throw new Refus('interdit_demo', 403); };
    $moniteur = $role === 'moniteur' ? (int)$moi['id'] : 0;
    $mienCand = 'SELECT id FROM {candidats} WHERE moniteur_id=%1$d UNION SELECT candidat_id FROM {lecons} WHERE moniteur_id=%1$d';
    $masquer = function (array $l) use ($moniteur) { unset($l['jeton']); if ($moniteur) unset($l['prix'], $l['tarif'], $l['adresse'], $l['email'], $l['tuteur'], $l['naissance'], $l['notes']); return $l; };
    $existeCandidat = function (int $id) use ($moniteur, $mienCand) {
        $c = ligne('SELECT * FROM {candidats} WHERE id=?' . ($moniteur ? ' AND id IN (' . sprintf($mienCand, $moniteur) . ')' : ''), [$id]);
        if (!$c) throw new Refus('introuvable', 404);
        return $c;
    };

    /* ---------- Listes et écriture génériques ---------- */
    if ($a === 'liste' || $a === 'enregistrer' || $a === 'supprimer') {
        $e = entites()[(string)($in['entite'] ?? $_GET['entite'] ?? '')] ?? null;
        $nom = (string)($in['entite'] ?? $_GET['entite'] ?? '');
        if (!$e) throw new Refus('introuvable', 404);
        [$table, $lecture, $ecriture, $champs, $tri] = $e;
        if ($a === 'liste') {
            $exige($lecture);
            $w = [];
            if ($moniteur) {
                if ($nom === 'lecons') $w[] = "moniteur_id=$moniteur";
                if ($nom === 'seances') $w[] = "formateur_id=$moniteur";
                if ($nom === 'indispos') $w[] = "moniteur_id=$moniteur";
                if ($nom === 'candidats') $w[] = 'id IN (' . sprintf($mienCand, $moniteur) . ')';
            }
            $p = [];
            if (in_array($nom, ['lecons', 'seances'], true) && isset($_GET['du'], $_GET['au'])) {
                $w[] = 'debut>=? AND debut<?';
                $p = [valider('date', $_GET['du']), ajouter_jours((string)valider('date', $_GET['au']), 1)];
            }
            $l = lignes("SELECT * FROM {" . $table . "}" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY $tri, id LIMIT 3000", $p);
            if ($nom === 'candidats') {
                $s = $moniteur ? [] : soldes();
                $inc = array_flip(array_column(pieces_manquantes(), 'candidat_id'));
                $l = array_map(fn($c) => $masquer($c) + ['solde' => $s[$c['id']] ?? null, 'incomplet' => isset($inc[$c['id']])], $l);
            } else $l = array_map($masquer, $l);
            repondre(['ok' => true, 'lignes' => $l]);
        }
        $seulPost();
        $id = $num('id');
        $avant = $id ? ligne('SELECT * FROM {' . $table . '} WHERE id=?', [$id]) : null;
        if ($id && !$avant) throw new Refus('introuvable', 404);
        if ($a === 'supprimer') {
            $exige($ecriture);
            if (!$avant) throw new Refus('introuvable', 404);
            if ($nom === 'candidats') { maj('candidats', $id, ['archive' => 1, 'jeton' => null]); journal('archivage', "candidat $id"); repondre(['ok' => true]); }
            $usage = ['categories' => [['candidats', 'categorie_id'], ['vehicules', 'categorie_id'], ['groupes', 'categorie_id']], 'vehicules' => [['lecons', 'vehicule_id'], ['indispos', 'vehicule_id']], 'groupes' => [['seances', 'groupe_id']]];
            foreach ($usage[$nom] ?? [] as [$t, $col]) if (val('SELECT id FROM {' . $t . "} WHERE $col=? LIMIT 1", [$id])) throw new Refus('utilise', 409);
            if ($nom === 'seances') q('DELETE FROM {presences} WHERE seance_id=?', [$id]);
            if ($nom === 'groupes') q('DELETE FROM {membres} WHERE groupe_id=?', [$id]);
            q('DELETE FROM {' . $table . '} WHERE id=?', [$id]);
            journal('suppression', "$nom $id");
            repondre(['ok' => true]);
        }
        // Le moniteur ne touche que le statut et l'observation de ses propres leçons.
        if ($moniteur && $nom === 'lecons') {
            if (!$avant || (int)$avant['moniteur_id'] !== $moniteur) throw new Refus('interdit', 403);
            $in = array_intersect_key($in, array_flip(['statut', 'observation']));
        } else $exige($ecriture);
        $d = preparer($champs, $in, $avant);
        if ($nom === 'candidats' && !$avant) {
            $d['inscrit_le'] ??= date('Y-m-d');
            if (!isset($d['prix'])) $d['prix'] = (int)val('SELECT tarif FROM {categories} WHERE id=?', [$d['categorie_id']]);
        }
        if ($nom === 'frais' && !$avant) $d['date_frais'] ??= date('Y-m-d');
        $ecrire = function () use ($nom, $table, $d, $avant, $id) {
            $tout = array_merge($avant ?? [], $d);
            if ($nom === 'indispos' && ($tout['fin'] <= $tout['debut'] || (empty($tout['moniteur_id']) && empty($tout['vehicule_id'])))) throw new Refus('horaire_invalide', 422);
            if ($nom === 'seances' || ($nom === 'lecons' && ($tout['statut'] ?? 'planifiee') !== 'annulee'
                    && (!$avant || array_intersect_key($d, array_flip(['debut', 'fin', 'moniteur_id', 'vehicule_id', 'candidat_id'])) || $avant['statut'] === 'annulee')))
                verifier_creneau($nom, $tout, $id);
            if ($avant) { maj($table, $id, $d); return $id; }
            $nouveau = inserer($table, $d);
            if ($nom === 'candidats')
                foreach (array_filter(array_map('trim', explode("\n", reglage('pieces')))) as $p) inserer('pieces', ['candidat_id' => $nouveau, 'type' => mb_substr($p, 0, 80)]);
            return $nouveau;
        };
        // Verrou par auto-école : deux réservations simultanées ne peuvent pas passer le contrôle ensemble.
        $verrou = in_array($nom, ['lecons', 'seances'], true) ? 'masar_plan_' . espace() : '';
        if ($verrou && !val('SELECT GET_LOCK(?, 10)', [$verrou])) throw new Refus('occupe', 503);
        try { $nid = $ecrire(); } finally { if ($verrou) val('SELECT RELEASE_LOCK(?)', [$verrou]); }
        journal($avant ? 'modification' : 'creation', "$nom $nid");
        repondre(['ok' => true, 'id' => $nid]);
    }

    switch ($a) {
    case 'tableau':
        $exige(GS);
        $s = soldes();
        $res = array_column(lignes("SELECT resultat, COUNT(*) n FROM {examens} WHERE resultat IN ('admis','ajourne') GROUP BY resultat"), 'n', 'resultat');
        $tot = array_sum($res);
        repondre(['ok' => true,
            'lecons' => (int)val("SELECT COUNT(*) FROM {lecons} WHERE DATE(debut)=CURDATE() AND statut<>'annulee'"),
            'examens' => (int)val("SELECT COUNT(*) FROM {examens} WHERE resultat='attente' AND date_examen>=CURDATE()"),
            'retards' => count(array_filter($s, fn($x) => $x['retard'] > 0)),
            'incomplets' => count(array_unique(array_column(pieces_manquantes(), 'candidat_id'))),
            'reussite' => $tot ? (int)round(100 * ($res['admis'] ?? 0) / $tot) : null]);

    case 'fiche':
        $c = $existeCandidat($num('id'));
        $d = ['ok' => true, 'candidat' => $masquer($c), 'lien_actif' => !$moniteur && $c['jeton'] !== null, 'heures' => heures($c),
            'lecons' => lignes('SELECT * FROM {lecons} WHERE candidat_id=? ORDER BY debut DESC', [$c['id']])];
        if (!$moniteur) $d += ['solde' => soldes((int)$c['id'])[(int)$c['id']],
            'pieces' => lignes('SELECT id, type, statut, validite, fichier IS NOT NULL AS joint FROM {pieces} WHERE candidat_id=? ORDER BY id', [$c['id']]),
            'examens' => lignes('SELECT * FROM {examens} WHERE candidat_id=? ORDER BY date_examen DESC', [$c['id']]),
            'echeances' => lignes('SELECT * FROM {echeances} WHERE candidat_id=? ORDER BY prevue_le', [$c['id']]),
            'frais' => lignes('SELECT * FROM {frais} WHERE candidat_id=? ORDER BY date_frais', [$c['id']]),
            'paiements' => lignes('SELECT * FROM {paiements} WHERE candidat_id=? ORDER BY numero', [$c['id']])];
        repondre($d);

    case 'piece':   // ajout ou mise à jour d'une pièce, avec fichier facultatif
        $seulPost(); $exige(GS);
        $id = $num('id');
        $avant = $id ? ligne('SELECT * FROM {pieces} WHERE id=?', [$id]) : null;
        if ($id && !$avant) throw new Refus('introuvable', 404);
        $d = [];
        if (!$avant) {
            $d['candidat_id'] = (int)$existeCandidat($num('candidat_id'))['id'];
            $d['type'] = valider('texte', $in['type'] ?? '') ?? throw new Refus('champ_requis', 422);
        }
        if (isset($in['statut'])) $d['statut'] = valider('choix.fournie,manquante,expiree', $in['statut']);
        if (array_key_exists('validite', $in)) $d['validite'] = valider('date', $in['validite']);
        if (!empty($_FILES['fichier']['tmp_name'])) {
            $pasDemo();
            $f = $_FILES['fichier'];
            $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if ($f['error'] || $f['size'] > 5 * 1048576 || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) throw new Refus('fichier_refuse', 422);
            $nom = bin2hex(random_bytes(16));
            if (!move_uploaded_file($f['tmp_name'], stockage('pieces/' . espace()) . "/$nom")) throw new Refus('fichier_refuse', 500);
            if ($avant && $avant['fichier']) @unlink(stockage('pieces/' . espace()) . '/' . $avant['fichier']);
            $d += ['fichier' => $nom, 'mime' => $mime];
            $d['statut'] = 'fournie';
        }
        if ($avant) maj('pieces', $id, $d); else $id = inserer('pieces', $d);
        journal('piece', "piece $id");
        repondre(['ok' => true, 'id' => $id]);

    case 'piece_fichier':
        $exige(GS);
        $p = ligne('SELECT * FROM {pieces} WHERE id=? AND fichier IS NOT NULL', [$num('id')]);
        if (!$p) throw new Refus('introuvable', 404);
        journal('lecture_piece', "piece {$p['id']}");
        fichier((string)file_get_contents(stockage('pieces/' . espace()) . '/' . $p['fichier']), $p['mime'], 'piece-' . $p['id'] . '.' . explode('/', $p['mime'])[1]);

    case 'paiements':
        $exige(GS);
        repondre(['ok' => true,
            'lignes' => lignes('SELECT p.*, c.nom, c.prenom FROM {paiements} p JOIN {candidats} c ON c.id=p.candidat_id ORDER BY p.numero DESC LIMIT 500'),
            'caisse' => (int)val('SELECT COALESCE(SUM(montant),0) FROM {paiements} WHERE annule_le IS NULL AND date_paiement=CURDATE()'),
            'reste' => array_sum(array_map(fn($s) => max(0, $s['reste']), soldes()))]);

    case 'paiement':
        $seulPost(); $exige(GS);
        $c = $existeCandidat($num('candidat_id'));
        $montant = (int)($in['montant'] ?? 0);
        $remb = !empty($in['remboursement']);
        if ($montant <= 0 || $montant > 999999999999) throw new Refus('valeur_invalide', 422);
        if ($remb) { $exige(G); $montant = -$montant; }
        $mode = valider('choix.especes,ccp,virement,cheque', $in['mode'] ?? 'especes');
        $date = valider('date', $in['date_paiement'] ?? '') ?? date('Y-m-d');
        if (!val('SELECT GET_LOCK(?, 10)', ['masar_recu_' . espace()])) throw new Refus('occupe', 503);
        try {
            $n = 1 + (int)val('SELECT COALESCE(MAX(numero),0) FROM {paiements}');
            $id = inserer('paiements', ['numero' => $n, 'candidat_id' => $c['id'], 'montant' => $montant, 'date_paiement' => $date, 'mode' => $mode,
                'note' => valider('texte', $in['note'] ?? ''), 'utilisateur_id' => $moi['id']]);
        } finally { val('SELECT RELEASE_LOCK(?)', ['masar_recu_' . espace()]); }
        journal('paiement', "recu $n : $montant");
        repondre(['ok' => true, 'id' => $id, 'numero' => $n]);

    case 'annuler_paiement':   // un reçu n'est jamais supprimé
        $seulPost(); $exige(G);
        $motif = valider('texte', $str('motif')) ?? throw new Refus('champ_requis', 422);
        if (!q('UPDATE {paiements} SET annule_le=NOW(), annule_motif=?, annule_par=? WHERE id=? AND annule_le IS NULL', [$motif, $moi['id'], $num('id')])->rowCount()) throw new Refus('introuvable', 404);
        journal('annulation_recu', "paiement {$num('id')} : $motif");
        repondre(['ok' => true]);

    case 'recu':
        $exige(GS);
        $p = ligne('SELECT p.*, c.nom, c.prenom, c.nom_ar FROM {paiements} p JOIN {candidats} c ON c.id=p.candidat_id WHERE p.id=?', [$num('id')]);
        if (!$p) throw new Refus('introuvable', 404);
        repondre(['ok' => true, 'paiement' => $p, 'solde' => soldes((int)$p['candidat_id'])[(int)$p['candidat_id']]]);

    case 'lien':   // crée (ou remplace) le lien du candidat ; "revoquer" le supprime
        $seulPost(); $exige(GS);
        $c = $existeCandidat($num('id'));
        if (!empty($in['revoquer'])) { maj('candidats', (int)$c['id'], ['jeton' => null]); repondre(['ok' => true]); }
        $j = bin2hex(random_bytes(16));
        maj('candidats', (int)$c['id'], ['jeton' => hash('sha256', $j)]);
        journal('lien_candidat', "candidat {$c['id']}");
        repondre(['ok' => true, 'jeton' => espace() . ".$j"]);

    case 'groupe':   // membres d'un groupe
        $g = $num('id');
        if (!val('SELECT id FROM {groupes} WHERE id=?', [$g])) throw new Refus('introuvable', 404);
        if ($post) {
            $exige(GS);
            $ids = array_unique(array_map('intval', (array)($in['membres'] ?? [])));
            transaction(function () use ($g, $ids, $existeCandidat) {
                q('DELETE FROM {membres} WHERE groupe_id=?', [$g]);
                foreach ($ids as $i) { $existeCandidat($i); inserer('membres', ['groupe_id' => $g, 'candidat_id' => $i]); }
            });
        }
        repondre(['ok' => true, 'membres' => array_column(lignes('SELECT candidat_id FROM {membres} WHERE groupe_id=?', [$g]), 'candidat_id')]);

    case 'presences':
        $s = ligne('SELECT * FROM {seances} WHERE id=?', [$num('id')]);
        if (!$s || ($moniteur && (int)$s['formateur_id'] !== $moniteur)) throw new Refus('introuvable', 404);
        $membres = lignes('SELECT c.id, c.nom, c.prenom, p.etat FROM {membres} m JOIN {candidats} c ON c.id=m.candidat_id LEFT JOIN {presences} p ON p.candidat_id=c.id AND p.seance_id=? WHERE m.groupe_id=? ORDER BY c.nom', [$s['id'], $s['groupe_id']]);
        if ($post) {
            $valides = array_flip(array_column($membres, 'id'));
            foreach ((array)($in['presences'] ?? []) as $cid => $etat_) {
                if (!isset($valides[(int)$cid])) continue;
                q('REPLACE INTO {presences} (seance_id,candidat_id,etat) VALUES (?,?,?)', [$s['id'], (int)$cid, valider('choix.present,absent,excuse', $etat_)]);
            }
            journal('presences', "seance {$s['id']}");
            repondre(['ok' => true]);
        }
        repondre(['ok' => true, 'membres' => $membres]);

    case 'utilisateurs':
        if (!$post) {
            $l = lignes('SELECT id, nom, identifiant, role, actif, telephone, categories, autorisation_fin FROM {utilisateurs} ORDER BY nom');
            if ($role !== 'gerant') $l = array_map(fn($u) => array_intersect_key($u, array_flip(['id', 'nom', 'role', 'actif'])), $l);
            repondre(['ok' => true, 'lignes' => $l]);
        }
        $exige(G); $pasDemo();
        $id = $num('id');
        $avant = $id ? ligne('SELECT * FROM {utilisateurs} WHERE id=?', [$id]) : null;
        if ($id && !$avant) throw new Refus('introuvable', 404);
        $d = preparer(['nom:texte!', 'identifiant:texte!', 'role:choix.gerant,secretaire,moniteur!', 'actif:bool', 'telephone:texte', 'categories:texte', 'autorisation_fin:date'], $in, $avant);
        if (isset($d['identifiant'])) $d['identifiant'] = mb_strtolower($d['identifiant']);
        $mdp = (string)($in['mot_de_passe'] ?? '');
        if (!$avant || $mdp !== '') { mot_de_passe_valide($mdp); $d['hash'] = password_hash($mdp, PASSWORD_DEFAULT); }
        $tout = array_merge(['actif' => 1], $avant ?? [], $d);
        if ($id === (int)$moi['id'] && (!$tout['actif'] || $tout['role'] !== 'gerant')) throw new Refus('interdit', 409);
        if (($d['identifiant'] ?? null) && val('SELECT id FROM m_logins WHERE identifiant=? AND NOT (client_id=? AND utilisateur_id=?)', [$d['identifiant'], espace(), $id])) throw new Refus('identifiant_pris', 409);
        if ($tout['actif'] && (!$avant || !$avant['actif']) && $client['limite_utilisateurs']
            && (int)val('SELECT COUNT(*) FROM {utilisateurs} WHERE actif=1') >= $client['limite_utilisateurs']) throw new Refus('limite_utilisateurs', 409);
        transaction(function () use (&$id, $avant, $d, $tout) {
            if ($avant) maj('utilisateurs', $id, $d); else $id = inserer('utilisateurs', $d + ['actif' => 1]);
            q('DELETE FROM m_logins WHERE client_id=? AND utilisateur_id=?', [espace(), $id]);
            if ($tout['actif']) q('INSERT INTO m_logins (identifiant,client_id,utilisateur_id) VALUES (?,?,?)', [$tout['identifiant'], espace(), $id]);
        });
        journal('utilisateur', "utilisateur $id");
        repondre(['ok' => true, 'id' => $id]);

    case 'mot_de_passe':
        $seulPost(); $pasDemo();
        if (!password_verify((string)($in['ancien'] ?? ''), (string)val('SELECT hash FROM {utilisateurs} WHERE id=?', [$moi['id']]))) throw new Refus('identifiants_invalides', 403);
        mot_de_passe_valide((string)($in['nouveau'] ?? ''));
        maj('utilisateurs', (int)$moi['id'], ['hash' => password_hash($in['nouveau'], PASSWORD_DEFAULT)]);
        repondre(['ok' => true]);

    case 'reglages':
        $seulPost(); $exige(G);
        foreach ((array)($in['reglages'] ?? []) as $k => $v) {
            if (!in_array($k, ['ecole_nom', 'ecole_adresse', 'ecole_telephone', 'duree_lecon', 'pieces', 'msg_lecon', 'msg_examen', 'msg_echeance', 'msg_piece'], true)) continue;
            q('UPDATE {reglages} SET valeur=? WHERE cle=?', [$k === 'duree_lecon' ? (string)max(15, min(480, (int)$v)) : mb_substr(trim((string)$v), 0, 2000), $k]);
        }
        journal('reglages');
        repondre(['ok' => true]);

    case 'rappels':
        $exige(GS);
        repondre(['ok' => true] + rappels());

    case 'import':   // CSV : nom;prenom;telephone;categorie;h_code;h_conduite;solde_restant(DA)
        $seulPost(); $exige(GS); $pasDemo();
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', (string)($in['csv'] ?? ''));
        if (strlen($csv) > 500000) throw new Refus('fichier_refuse', 422);
        $cats = array_change_key_case(array_column(lignes('SELECT code, id FROM {categories}'), 'id', 'code'), CASE_UPPER);
        $n = transaction(function () use ($csv, $cats) {
            $n = 0;
            foreach (preg_split('/\R/u', $csv) as $i => $ligne_) {
                if (trim($ligne_) === '') continue;
                $c = array_map('trim', str_getcsv($ligne_, ';', '"', '')) + array_fill(0, 7, '');
                if ($i === 0 && mb_strtolower($c[0]) === 'nom') continue;
                $cat = $cats[mb_strtoupper($c[3])] ?? null;
                if ($c[0] === '' || $c[1] === '' || !$cat) throw new Refus('ligne_invalide', 422, ['ligne' => $i + 1]);
                $id = inserer('candidats', ['nom' => mb_substr($c[0], 0, 80), 'prenom' => mb_substr($c[1], 0, 80), 'telephone' => mb_substr($c[2], 0, 30), 'categorie_id' => $cat,
                    'inscrit_le' => date('Y-m-d'), 'h_code_reprise' => (int)$c[4], 'h_conduite_reprise' => (int)$c[5], 'prix' => max(0, (int)$c[6]) * 100]);
                foreach (array_filter(array_map('trim', explode("\n", reglage('pieces')))) as $p) inserer('pieces', ['candidat_id' => $id, 'type' => mb_substr($p, 0, 80)]);
                $n++;
            }
            return $n;
        });
        journal('import', "$n candidats");
        repondre(['ok' => true, 'nombre' => $n]);

    case 'export':
        $exige(G);
        $s = soldes();
        $h = fopen('php://temp', 'w+');
        $ecrire = fn(array $l) => fputcsv($h, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'$v" : (string)$v, $l), ';', '"', '');   // pas de formule dans le tableur
        $ecrire(['nom', 'prenom', 'telephone', 'categorie', 'statut', 'inscrit_le', 'du_DA', 'paye_DA', 'reste_DA']);
        foreach (lignes('SELECT c.*, k.code FROM {candidats} c LEFT JOIN {categories} k ON k.id=c.categorie_id WHERE c.archive=0 ORDER BY c.nom') as $c)
            $ecrire([$c['nom'], $c['prenom'], $c['telephone'], $c['code'], $c['statut'], $c['inscrit_le'], $s[$c['id']]['du'] / 100, $s[$c['id']]['paye'] / 100, $s[$c['id']]['reste'] / 100]);
        journal('export');
        rewind($h);
        fichier("\xEF\xBB\xBF" . stream_get_contents($h), 'text/csv; charset=utf-8', 'candidats.csv');

    case 'sauvegardes':
        $exige(G); $pasDemo();
        repondre(['ok' => true, 'lignes' => liste_sauvegardes(espace())]);
    case 'sauvegarde_creer':
        $seulPost(); $exige(G); $pasDemo();
        debit('sauv:' . espace(), 10, 3600);
        repondre(['ok' => true, 'sauvegarde' => sauvegarder(espace(), 'manuelle')]);
    case 'sauvegarde_fichier':
        $exige(G); $pasDemo();
        $id = (string)($_GET['id'] ?? '');
        journal('telechargement_sauvegarde', $id);
        fichier((string)file_get_contents(chemin_sauvegarde(espace(), $id)), 'application/octet-stream', "$id.msr");
    case 'restaurer':
        $seulPost(); $exige(G); $pasDemo();
        if ($str('confirme') !== $client['nom']) throw new Refus('confirmation', 422);
        $contenu = !empty($_FILES['fichier']['tmp_name']) ? (string)file_get_contents($_FILES['fichier']['tmp_name']) : (string)file_get_contents(chemin_sauvegarde(espace(), $str('id')));
        restaurer(espace(), $contenu);
        journal('restauration', $str('id'));
        repondre(['ok' => true]);

    default:
        throw new Refus('introuvable', 404);
    }
} catch (Refus $e) {
    repondre(['ok' => false, 'err' => $e->getMessage()] + $e->plus, $e->http);
} catch (Throwable $e) {
    error_log('masar : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    repondre(['ok' => false, 'err' => 'erreur'] + (cfg('debug') ? ['detail' => $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()] : []), 500);
}
