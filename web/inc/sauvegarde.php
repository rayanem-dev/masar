<?php
declare(strict_types=1);
/* Sauvegardes par auto-école : données + pièces jointes, chiffrées (AES-256-GCM), manifeste vérifié avant restauration. */

function cle_sauvegarde(): string
{
    if (strlen(cfg('backup_key')) < 32) throw new Refus('cle_sauvegarde_absente', 503);
    return hash('sha256', cfg('backup_key'), true);
}
function dossier_sauvegardes(int $cid): string { return stockage("sauvegardes/$cid"); }

function sauvegarder(int $cid, string $type): array
{
    espace($cid);
    $donnees = [];
    foreach (array_keys(TABLES) as $t) $donnees[$t] = lignes('SELECT * FROM {' . $t . '}');
    $fichiers = [];
    foreach (glob(stockage("pieces/$cid") . '/*') ?: [] as $f) $fichiers[basename($f)] = base64_encode((string)file_get_contents($f));
    $corps = json_encode(['donnees' => $donnees, 'fichiers' => $fichiers], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $manifeste = ['application' => 'masar', 'espace' => (string)$cid, 'portee' => 'espace', 'type' => $type, 'version_app' => version_app(),
        'schema' => SCHEMA_VERSION, 'date' => date('c'), 'sha256' => hash('sha256', $corps)];
    $iv = random_bytes(12);
    $tag = '';
    $chiffre = openssl_encrypt((string)gzencode(json_encode($manifeste) . "\n" . $corps), 'aes-256-gcm', cle_sauvegarde(), OPENSSL_RAW_DATA, $iv, $tag);
    $id = $cid . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $chemin = dossier_sauvegardes($cid) . "/$id.msr";
    file_put_contents($chemin, $iv . $tag . $chiffre, LOCK_EX);
    $meta = ['id' => $id, 'espace' => (string)$cid, 'type' => $type, 'portee' => 'espace', 'date' => $manifeste['date'], 'taille' => filesize($chemin),
        'sha256' => hash_file('sha256', $chemin), 'version_app' => version_app(), 'statut' => 'ok'];
    file_put_contents(dossier_sauvegardes($cid) . "/$id.json", json_encode($meta), LOCK_EX);
    rotation($cid);
    return $meta;
}

function liste_sauvegardes(int $cid): array
{
    $l = [];
    foreach (glob(dossier_sauvegardes($cid) . '/*.json') ?: [] as $f) $l[] = json_decode((string)file_get_contents($f), true);
    usort($l, fn($a, $b) => strcmp($b['date'] . $b['id'], $a['date'] . $a['id']));
    return $l;
}

/** 7 quotidiennes automatiques + dernière de chaque mois (12 mois). Manuelles et pré-restauration : 30 jours. */
function rotation(int $cid): void
{
    $jours = $mois = [];
    foreach (liste_sauvegardes($cid) as $m) {
        $age = time() - strtotime($m['date']);
        $garde = $age < 30 * 86400 && $m['type'] !== 'auto';
        if ($m['type'] === 'auto') {
            $j = substr($m['date'], 0, 10);
            $mm = substr($m['date'], 0, 7);
            if (!isset($jours[$j]) && count($jours) < 7) { $jours[$j] = 1; $garde = true; }
            if (!isset($mois[$mm]) && count($mois) < 12) { $mois[$mm] = 1; $garde = true; }
        }
        if (!$garde) foreach (['msr', 'json'] as $x) @unlink(dossier_sauvegardes($cid) . "/{$m['id']}.$x");
    }
}

function chemin_sauvegarde(int $cid, string $id): string
{
    if (!preg_match('/^' . $cid . '-\d{8}-\d{6}-[a-f0-9]{6}$/', $id)) throw new Refus('introuvable', 404);
    $f = dossier_sauvegardes($cid) . "/$id.msr";
    if (!is_file($f)) throw new Refus('introuvable', 404);
    return $f;
}

/** Restaure un seul espace, après vérification du manifeste et sauvegarde préalable. */
function restaurer(int $cid, string $contenu): void
{
    $clair = openssl_decrypt(substr($contenu, 28), 'aes-256-gcm', cle_sauvegarde(), OPENSSL_RAW_DATA, substr($contenu, 0, 12), substr($contenu, 12, 16));
    $clair = $clair === false ? false : @gzdecode($clair);
    if ($clair === false) throw new Refus('fichier_invalide', 422);
    [$entete, $corps] = explode("\n", $clair, 2) + [1 => ''];
    $m = json_decode($entete, true);
    if (($m['application'] ?? '') !== 'masar' || ($m['portee'] ?? '') !== 'espace' || ($m['espace'] ?? '') !== (string)$cid) throw new Refus('mauvais_espace', 409);
    if (($m['schema'] ?? 99) > SCHEMA_VERSION || !hash_equals((string)$m['sha256'], hash('sha256', $corps))) throw new Refus('fichier_invalide', 422);
    $d = json_decode($corps, true, 512, JSON_THROW_ON_ERROR);
    sauvegarder($cid, 'avant_restauration');
    espace($cid);
    transaction(function () use ($d, $cid) {
        q('DELETE FROM m_logins WHERE client_id=?', [$cid]);
        foreach (array_keys(TABLES) as $t) {
            q('DELETE FROM {' . $t . '}');
            foreach ($d['donnees'][$t] ?? [] as $l) {
                foreach (array_keys($l) as $col) if (!preg_match('/^\w+$/', $col)) throw new Refus('fichier_invalide', 422);
                inserer($t, $l);
            }
        }
        foreach ($d['donnees']['utilisateurs'] as $u)
            if ($u['actif']) q('INSERT INTO m_logins (identifiant,client_id,utilisateur_id) VALUES (?,?,?)', [$u['identifiant'], $cid, $u['id']]);
    });
    foreach (glob(stockage("pieces/$cid") . '/*') ?: [] as $f) unlink($f);
    foreach ($d['fichiers'] as $nom => $b) if (preg_match('/^[a-f0-9]{32}$/', (string)$nom)) file_put_contents(stockage("pieces/$cid") . "/$nom", base64_decode($b));
}
