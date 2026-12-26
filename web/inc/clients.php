<?php
declare(strict_types=1);
/* Gestion des auto-écoles clientes (console éditeur et route /jawla-admin). La démo n'est pas un client. */

function ids_clients(): array { return array_map('intval', array_column(lignes('SELECT id FROM m_clients WHERE demo=0 ORDER BY id LIMIT 2000'), 'id')); }
function client(int $id): array
{
    return ligne('SELECT * FROM m_clients WHERE id=? AND demo=0', [$id]) ?? throw new Refus('client_inconnu', 404);
}
function journal_editeur(string $action, string $detail, int $cid): void
{
    inserer('m_journal', ['action' => $action, 'detail' => mb_substr($detail, 0, 250), 'client_id' => $cid, 'quand' => date('Y-m-d H:i:s')]);
}
function clients_liste(?int $seul = null): array
{
    $out = [];
    foreach (lignes('SELECT * FROM m_clients WHERE demo=0' . ($seul ? ' AND id=' . $seul : '') . ' ORDER BY id LIMIT 2000') as $c) {
        espace((int)$c['id']);
        $out[] = ['id' => (string)$c['id'], 'nom' => $c['nom'], 'contact_email' => $c['contact_email'],
            'licence' => ['type' => $c['type'], 'debut' => $c['debut'], 'fin' => $c['fin'], 'statut' => ['grace' => 'grace'][licence_etat($c)] ?? licence_etat($c)],
            'utilisateurs' => (int)val('SELECT COUNT(*) FROM {utilisateurs} WHERE actif=1'), 'limite_utilisateurs' => $c['limite_utilisateurs'] === null ? null : (int)$c['limite_utilisateurs'],
            'modules' => null, 'cree' => substr($c['cree'], 0, 10), 'derniere_connexion' => $c['derniere_connexion'] ? date('c', strtotime($c['derniere_connexion'])) : null];
    }
    return $out;
}

/** Essai de 1 à 60 jours : le gérant reçoit un lien pour choisir son mot de passe (jamais de mot de passe transmis). */
function evaluation(string $nom, string $email, int $jours): int
{
    $email = mb_strtolower(trim($email));
    if (trim($nom) === '' || mb_strlen($nom) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $jours < 1 || $jours > 60) throw new Refus('valeur_refusee', 422);
    [$cid, $uid] = creer_client($nom, $email, bin2hex(random_bytes(20)), ['type' => 'essai', 'fin' => ajouter_jours(date('Y-m-d'), $jours)], $email);
    journal_editeur('evaluation', "$jours jours", $cid);
    inviter($cid, $uid, $email);
    return $cid;
}
function inviter(int $cid, int $uid, string $email): string
{
    $j = bin2hex(random_bytes(32));
    q('DELETE FROM m_invitations WHERE client_id=? AND utilisateur_id=?', [$cid, $uid]);
    inserer('m_invitations', ['jeton' => hash('sha256', $j), 'client_id' => $cid, 'utilisateur_id' => $uid, 'expire' => date('Y-m-d H:i:s', time() + 7 * 86400)]);
    $lien = rtrim(cfg('url', 'https://masar.jawladev.com'), '/') . "/#/invitation/$j";
    $de = cfg('mail_from', 'masar@jawladev.com');
    if (!cfg('sans_mail'))
        @mail($email, '=?UTF-8?B?' . base64_encode('Masar : votre accès / Your access / حسابك') . '?=',
            "Bonjour,\nVotre espace Masar est prêt. Identifiant : $email\nChoisissez votre mot de passe (lien valable 7 jours) :\n$lien\n\nHello,\nYour Masar space is ready. Username: $email\nChoose your password (link valid for 7 days):\n$lien\n\nمرحبا،\nفضاؤكم في مسار جاهز. اسم المستخدم: $email\nاختاروا كلمة السر (الرابط صالح لمدة 7 أيام):\n$lien\n",
            "From: Masar <$de>\r\nContent-Type: text/plain; charset=utf-8");
    return $lien;
}

function action_licence(int $id, string $action, array $in): int
{
    $c = client($id);
    $date = function (mixed $d): string {
        if (!is_string($d) || !preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new Refus('valeur_refusee', 422);
        return $d;
    };
    switch ($action) {
        case 'prolonger':
            $j = (int)($in['jours'] ?? 0);
            if ($j < 1 || $j > 1100) throw new Refus('valeur_refusee', 422);
            if (!$c['fin']) throw new Refus('action_impossible', 409);
            $d = ['fin' => ajouter_jours(max($c['fin'], date('Y-m-d')), $j)];
            break;
        case 'fin': $d = ['fin' => $date($in['date'] ?? null)]; break;
        case 'suspendre': $d = ['suspendu' => 1]; break;
        case 'reactiver': $d = ['suspendu' => 0]; break;
        case 'convertir':
            if ($c['type'] !== 'essai') throw new Refus('action_impossible', 409);
            $type = in_array($in['type'] ?? '', ['mensuel', 'annuel'], true) ? $in['type'] : throw new Refus('valeur_refusee', 422);
            $lim = isset($in['limite_utilisateurs']) ? (int)$in['limite_utilisateurs'] : null;
            if ($lim !== null && $lim < 1) throw new Refus('valeur_refusee', 422);
            $d = ['type' => $type, 'fin' => $date($in['fin'] ?? null), 'debut' => date('Y-m-d'), 'limite_utilisateurs' => $lim];
            break;
        default: throw new Refus('valeur_refusee', 400);
    }
    maj('m_clients', $id, $d);
    journal_editeur("licence_$action", json_encode($d), $id);
    return $id;
}
