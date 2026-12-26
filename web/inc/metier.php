<?php
declare(strict_types=1);
/* Règles métier : entités, validation, planning sans conflit, soldes, rappels. */

const G = ['gerant'];
const GS = ['gerant', 'secretaire'];
const GSM = ['gerant', 'secretaire', 'moniteur'];

/* entité => [table, lecture, écriture, champs "nom:type" (! = requis), tri] */
function entites(): array
{
    return [
        'categories' => ['categories', GSM, G, ['code:texte!', 'nom_fr:texte!', 'nom_en:texte', 'nom_ar:texte', 'h_code:entier', 'h_conduite:entier', 'tarif:argent', 'actif:bool'], 'code'],
        'candidats' => ['candidats', GSM, GS, ['nom:texte!', 'prenom:texte!', 'nom_ar:texte', 'naissance:date', 'telephone:texte', 'email:email', 'adresse:texte', 'tuteur:texte', 'categorie_id:ref.categories!', 'moniteur_id:ref.moniteurs', 'statut:choix.inscrit,code,conduite,examen,obtenu,abandon', 'inscrit_le:date', 'prix:argent', 'h_code_reprise:entier', 'h_conduite_reprise:entier', 'notes:long', 'archive:bool'], 'nom,prenom'],
        'vehicules' => ['vehicules', GSM, G, ['immatriculation:texte!', 'modele:texte', 'categorie_id:ref.categories', 'actif:bool', 'assurance_fin:date', 'visite_fin:date', 'vidange_le:date'], 'immatriculation'],
        'indispos' => ['indispos', GSM, GS, ['moniteur_id:ref.moniteurs', 'vehicule_id:ref.vehicules', 'debut:moment!', 'fin:moment!', 'motif:texte'], 'debut DESC'],
        'groupes' => ['groupes', GSM, GS, ['nom:texte!', 'categorie_id:ref.categories', 'actif:bool'], 'nom'],
        'seances' => ['seances', GSM, GS, ['groupe_id:ref.groupes!', 'formateur_id:ref.moniteurs', 'salle:texte', 'theme:texte', 'debut:moment!', 'fin:moment!'], 'debut DESC'],
        'lecons' => ['lecons', GSM, GS, ['candidat_id:ref.candidats!', 'moniteur_id:ref.moniteurs!', 'vehicule_id:ref.vehicules!', 'debut:moment!', 'fin:moment!', 'statut:choix.planifiee,faite,absent,annulee', 'observation:long'], 'debut DESC'],
        'examens' => ['examens', GS, GS, ['candidat_id:ref.candidats!', 'type:choix.code,creneau,conduite!', 'date_examen:date!', 'heure:texte', 'lieu:texte', 'numero:texte', 'resultat:choix.attente,admis,ajourne,absent', 'remarque:texte'], 'date_examen DESC'],
        'echeances' => ['echeances', GS, GS, ['candidat_id:ref.candidats!', 'montant:argent!', 'prevue_le:date!'], 'prevue_le'],
        'frais' => ['frais', GS, GS, ['candidat_id:ref.candidats!', 'libelle:texte!', 'montant:argent!', 'date_frais:date'], 'date_frais'],
    ];
}

function valider(string $type, mixed $v): mixed
{
    [$t, $arg] = array_pad(explode('.', $type, 2), 2, '');
    if ($t === 'bool') return $v && $v !== '0' ? 1 : 0;
    if ($v === null || (is_string($v) && trim($v) === '')) return null;
    if (!is_scalar($v)) throw new Refus('valeur_invalide', 422);
    $s = trim((string)$v);
    $date = fn(string $d) => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    $ok = match ($t) {
        'texte' => mb_strlen($s) <= 250,
        'long' => mb_strlen($s) <= 3000,
        'email' => (bool)filter_var($s, FILTER_VALIDATE_EMAIL),
        'entier' => (bool)preg_match('/^\d{1,6}$/', $s),
        'argent' => (bool)preg_match('/^\d{1,12}$/', $s),           // centimes
        'date' => $date($s),
        'moment' => (bool)preg_match('/^(\d{4}-\d\d-\d\d)[ T]([01]\d|2[0-3]):[0-5]\d(:00)?$/', $s, $m) && $date($m[1]),
        'choix' => in_array($s, explode(',', $arg), true),
        'ref' => ctype_digit($s) && (bool)($arg === 'moniteurs'
            ? val("SELECT id FROM {utilisateurs} WHERE id=? AND role IN ('moniteur','gerant') AND actif=1", [(int)$s])
            : val('SELECT id FROM {' . $arg . '} WHERE id=?', [(int)$s])),
        default => false,
    };
    if (!$ok) throw new Refus('valeur_invalide', 422);
    if ($t === 'moment') return str_replace('T', ' ', substr($s, 0, 16)) . ':00';
    return in_array($t, ['entier', 'argent', 'ref'], true) ? (int)$s : $s;
}

/** Données validées d'une entité, fusionnées avec la ligne existante. */
function preparer(array $champs, array $recu, ?array $avant): array
{
    $d = [];
    foreach ($champs as $c) {
        [$nom, $type] = explode(':', $c, 2);
        $requis = str_ends_with($type, '!');
        $type = rtrim($type, '!');
        if (array_key_exists($nom, $recu)) $d[$nom] = valider($type, $recu[$nom]);
        $final = array_key_exists($nom, $d) ? $d[$nom] : ($avant[$nom] ?? null);
        if ($requis && ($final === null || $final === '')) throw new Refus('champ_requis', 422, ['champ' => $nom]);
        if (array_key_exists($nom, $d) && $d[$nom] === null && (str_starts_with($type, 'choix') || in_array($type, ['entier', 'argent'], true) || $nom === 'inscrit_le' || $nom === 'date_frais'))
            unset($d[$nom]);   // colonne non nulle : valeur par défaut conservée
    }
    return $d;
}

/** Refuse un créneau qui chevauche une leçon, une séance ou une indisponibilité. */
function verifier_creneau(string $sorte, array $d, int $id = 0): void
{
    if ($d['fin'] <= $d['debut'] || substr($d['fin'], 0, 10) !== substr($d['debut'], 0, 10)) throw new Refus('horaire_invalide', 422);
    $chev = 'debut < ? AND fin > ?';
    $p = [$d['fin'], $d['debut']];
    $moniteur = $sorte === 'lecons' ? $d['moniteur_id'] : ($d['formateur_id'] ?? null);
    if ($moniteur) {
        if (val("SELECT id FROM {lecons} WHERE moniteur_id=? AND statut<>'annulee' AND id<>? AND $chev", [$moniteur, $sorte === 'lecons' ? $id : 0, ...$p])
            || val("SELECT id FROM {seances} WHERE formateur_id=? AND id<>? AND $chev", [$moniteur, $sorte === 'seances' ? $id : 0, ...$p])) throw new Refus('conflit_moniteur', 409);
        if (val("SELECT id FROM {indispos} WHERE moniteur_id=? AND $chev", [$moniteur, ...$p])) throw new Refus('moniteur_indisponible', 409);
    }
    if ($sorte === 'seances') {
        if (!empty($d['salle']) && val("SELECT id FROM {seances} WHERE salle=? AND id<>? AND $chev", [$d['salle'], $id, ...$p])) throw new Refus('conflit_salle', 409);
        return;
    }
    if (val("SELECT id FROM {lecons} WHERE vehicule_id=? AND statut<>'annulee' AND id<>? AND $chev", [$d['vehicule_id'], $id, ...$p])) throw new Refus('conflit_vehicule', 409);
    if (val("SELECT id FROM {lecons} WHERE candidat_id=? AND statut<>'annulee' AND id<>? AND $chev", [$d['candidat_id'], $id, ...$p])
        || val("SELECT s.id FROM {seances} s JOIN {membres} m ON m.groupe_id=s.groupe_id WHERE m.candidat_id=? AND s.debut < ? AND s.fin > ?", [$d['candidat_id'], ...$p])) throw new Refus('conflit_candidat', 409);
    $v = ligne('SELECT * FROM {vehicules} WHERE id=?', [$d['vehicule_id']]);
    $jour = substr($d['debut'], 0, 10);
    if (!$v['actif'] || ($v['assurance_fin'] && $v['assurance_fin'] < $jour) || ($v['visite_fin'] && $v['visite_fin'] < $jour)
        || val("SELECT id FROM {indispos} WHERE vehicule_id=? AND $chev", [$d['vehicule_id'], ...$p])) throw new Refus('vehicule_indisponible', 409);
}

/** Solde d'un ou de tous les candidats : [id => du, paye, reste, retard] (centimes). */
function soldes(?int $candidat = null): array
{
    $w = $candidat ? ' WHERE candidat_id=' . $candidat : '';
    $somme = fn(string $sql) => array_column(lignes($sql), 's', 'candidat_id');
    $frais = $somme("SELECT candidat_id, SUM(montant) s FROM {frais}$w GROUP BY candidat_id");
    $paye = $somme('SELECT candidat_id, SUM(montant) s FROM {paiements} WHERE annule_le IS NULL' . ($candidat ? " AND candidat_id=$candidat" : '') . ' GROUP BY candidat_id');
    $echu = $somme('SELECT candidat_id, SUM(montant) s FROM {echeances} WHERE prevue_le < CURDATE()' . ($candidat ? " AND candidat_id=$candidat" : '') . ' GROUP BY candidat_id');
    $out = [];
    foreach (lignes('SELECT id, prix, statut FROM {candidats}' . ($candidat ? " WHERE id=$candidat" : '')) as $c) {
        $id = (int)$c['id'];
        $p = (int)($paye[$id] ?? 0);
        $du = ($c['statut'] === 'abandon' ? 0 : (int)$c['prix']) + (int)($frais[$id] ?? 0);
        $out[$id] = ['du' => $du, 'paye' => $p, 'reste' => $du - $p, 'retard' => $c['statut'] === 'abandon' ? 0 : max(0, min($du, (int)($echu[$id] ?? 0)) - $p)];
    }
    return $out;
}

/** Heures faites (reprise comprise) : code = présences, conduite = leçons faites. */
function heures(array $c): array
{
    $min = fn(string $sql) => (int)val($sql, [$c['id']]);
    return [
        'code' => $c['h_code_reprise'] + (int)round($min("SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE,s.debut,s.fin)),0) FROM {presences} p JOIN {seances} s ON s.id=p.seance_id WHERE p.candidat_id=? AND p.etat='present'") / 60),
        'conduite' => $c['h_conduite_reprise'] + (int)round($min("SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE,debut,fin)),0) FROM {lecons} WHERE candidat_id=? AND statut='faite'") / 60),
    ];
}

function reglage(string $k): string { return (string)val('SELECT valeur FROM {reglages} WHERE cle=?', [$k]); }

function pieces_manquantes(): array
{
    return lignes("SELECT p.candidat_id, p.type FROM {pieces} p JOIN {candidats} c ON c.id=p.candidat_id
        WHERE c.archive=0 AND c.statut NOT IN ('obtenu','abandon') AND (p.statut<>'fournie' OR (p.validite IS NOT NULL AND p.validite<CURDATE()))");
}

/** Rappels du moment : leçons et examens proches, retards, pièces, véhicules. */
function rappels(): array
{
    $out = [];
    $cands = array_column(lignes('SELECT id, nom, prenom, telephone, email FROM {candidats} WHERE archive=0'), null, 'id');
    $ajoute = function (string $sorte, int $cid, array $vars) use (&$out, $cands) {
        if (!isset($cands[$cid])) return;
        $c = $cands[$cid];
        $nom = $c['prenom'] . ' ' . $c['nom'];
        $vars += ['nom' => $nom, 'ecole' => reglage('ecole_nom')];
        $msg = preg_replace_callback('/\{(\w+)\}/', fn($m) => (string)($vars[$m[1]] ?? $m[0]), reglage("msg_$sorte"));
        $out[] = ['sorte' => $sorte, 'candidat_id' => $cid, 'nom' => $nom, 'telephone' => $c['telephone'], 'email' => $c['email'], 'message' => $msg,
            'detail' => (string)($vars['date'] ?? $vars['montant'] ?? $vars['piece'] ?? '')];
    };
    $fmt = fn(string $d) => date(strlen($d) > 10 ? 'd/m H:i' : 'd/m', strtotime($d));
    foreach (lignes("SELECT candidat_id, debut FROM {lecons} WHERE statut='planifiee' AND debut>=NOW() AND DATE(debut)<=CURDATE()+INTERVAL 1 DAY ORDER BY debut") as $l)
        $ajoute('lecon', (int)$l['candidat_id'], ['date' => $fmt($l['debut'])]);
    foreach (lignes("SELECT candidat_id, type, date_examen FROM {examens} WHERE resultat='attente' AND date_examen BETWEEN CURDATE() AND CURDATE()+INTERVAL 3 DAY") as $e)
        $ajoute('examen', (int)$e['candidat_id'], ['date' => $fmt($e['date_examen']), 'type' => $e['type']]);
    foreach (soldes() as $cid => $s)
        if ($s['retard'] > 0) $ajoute('echeance', $cid, ['montant' => number_format($s['retard'] / 100, 0, ',', ' ') . ' DA']);
    foreach (pieces_manquantes() as $p) $ajoute('piece', (int)$p['candidat_id'], ['piece' => $p['type']]);
    $veh = lignes('SELECT immatriculation, assurance_fin, visite_fin FROM {vehicules} WHERE actif=1 AND (assurance_fin<=CURDATE()+INTERVAL 30 DAY OR visite_fin<=CURDATE()+INTERVAL 30 DAY)');
    return ['candidats' => $out, 'vehicules' => $veh];
}
