<?php
declare(strict_types=1);
/* Démonstration « demo / demo » : société fictive, données inventées, remise à zéro chaque jour. */

function demo_preparer(): void
{
    $c = ligne('SELECT * FROM m_clients WHERE demo=1');
    if ($c && $c['demo_jour'] === date('Y-m-d')) return;
    if (!val('SELECT GET_LOCK(?, 20)', ['masar_demo'])) return;
    try {
        $c = ligne('SELECT * FROM m_clients WHERE demo=1');
        if ($c && $c['demo_jour'] === date('Y-m-d')) return;
        if (!$c) [$cid] = creer_client('Auto-école Démo', 'demo', 'demo', ['type' => 'gratuit', 'fin' => null], null, true, 'Gérant Démo');
        else $cid = (int)$c['id'];
        espace($cid);
        transaction(function () use ($cid) {
            foreach (array_keys(TABLES) as $t) q('DELETE FROM {' . $t . '}');
            q('DELETE FROM m_logins WHERE client_id=?', [$cid]);
            demo_remplir($cid);
            maj('m_clients', $cid, ['demo_jour' => date('Y-m-d')]);
        });
        foreach (glob(stockage("pieces/$cid") . '/*') ?: [] as $f) unlink($f);
    } finally { val('SELECT RELEASE_LOCK(?)', ['masar_demo']); }
}

function demo_remplir(int $cid): void
{
    valeurs_depart('Auto-école Démo');
    $u = [];
    foreach ([['demo', 'Gérant Démo', 'gerant'], ['demo-secretaire', 'Secrétaire Démo', 'secretaire'], ['demo-moniteur', 'Moniteur Un', 'moniteur'], ['demo-moniteur2', 'Moniteur Deux', 'moniteur']] as [$login, $nom, $role]) {
        $u[] = $id = inserer('utilisateurs', ['nom' => $nom, 'identifiant' => $login, 'hash' => password_hash($login === 'demo' ? 'demo' : bin2hex(random_bytes(12)), PASSWORD_DEFAULT), 'role' => $role]);
        q('INSERT INTO m_logins (identifiant,client_id,utilisateur_id) VALUES (?,?,?)', [$login, $cid, $id]);
    }
    $b = (int)val("SELECT id FROM {categories} WHERE code='B'");
    q('UPDATE {categories} SET h_code=25, h_conduite=30 WHERE id=?', [$b]);
    $v = [inserer('vehicules', ['immatriculation' => 'DEMO-001', 'modele' => 'Véhicule A', 'categorie_id' => $b]),
          inserer('vehicules', ['immatriculation' => 'DEMO-002', 'modele' => 'Véhicule B', 'categorie_id' => $b, 'visite_fin' => ajouter_jours(date('Y-m-d'), 12)])];
    $g = inserer('groupes', ['nom' => 'Groupe 1', 'categorie_id' => $b]);
    $jour = fn(int $j) => ajouter_jours(date('Y-m-d'), $j);
    $noms = [['Exemple', 'Amine', 'conduite'], ['Modèle', 'Sara', 'conduite'], ['Fictif', 'Yacine', 'code'], ['Essai', 'Lina', 'code'], ['Témoin', 'Karim', 'examen'], ['Démo', 'Nour', 'inscrit']];
    foreach ($noms as $i => [$nom, $prenom, $statut]) {
        $c = inserer('candidats', ['nom' => $nom, 'prenom' => $prenom, 'categorie_id' => $b, 'moniteur_id' => $u[2 + $i % 2], 'statut' => $statut,
            'inscrit_le' => $jour(-60 + $i * 7), 'prix' => 3000000, 'h_code_reprise' => $i * 3, 'h_conduite_reprise' => $statut === 'conduite' ? 8 : 0]);
        foreach (array_slice(explode("\n", reglage('pieces')), 0, 3) as $k => $p)
            inserer('pieces', ['candidat_id' => $c, 'type' => $p, 'statut' => ($i % 3 === 2 && $k === 2) ? 'manquante' : 'fournie']);
        foreach ([-30, 0, 30] as $k => $j) inserer('echeances', ['candidat_id' => $c, 'montant' => 1000000, 'prevue_le' => $jour($j - ($k ? 0 : 5))]);
        if ($i !== 1) inserer('paiements', ['numero' => $i + 1, 'candidat_id' => $c, 'montant' => 1000000, 'date_paiement' => $jour(-30), 'mode' => $i % 2 ? 'ccp' : 'especes', 'utilisateur_id' => $u[0]]);
        if ($i < 2) foreach ([0, 1, 2] as $j)
            inserer('lecons', ['candidat_id' => $c, 'moniteur_id' => $u[2 + $i], 'vehicule_id' => $v[$i], 'debut' => $jour($j - 1) . ' ' . (9 + $i) . ':00:00',
                'fin' => $jour($j - 1) . ' ' . (10 + $i) . ':00:00', 'statut' => $j === 0 ? 'faite' : 'planifiee']);
        if ($i === 2 || $i === 3) inserer('membres', ['groupe_id' => $g, 'candidat_id' => $c]);
        if ($i === 4) inserer('examens', ['candidat_id' => $c, 'type' => 'creneau', 'date_examen' => $jour(2), 'lieu' => 'Centre d\'examen (exemple)']);
    }
    inserer('seances', ['groupe_id' => $g, 'formateur_id' => $u[2], 'salle' => 'Salle 1', 'theme' => 'Signalisation', 'debut' => $jour(1) . ' 17:00:00', 'fin' => $jour(1) . ' 18:00:00']);
}
