<?php
declare(strict_types=1);
/* Console de l'éditeur (séparée de l'application) : auto-écoles, essais, licences, sauvegardes. */
require __DIR__ . '/inc/noyau.php';
require __DIR__ . '/inc/schema.php';
require __DIR__ . '/inc/sauvegarde.php';
require __DIR__ . '/inc/clients.php';

ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_name('masar_ed');
session_start();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'none'; form-action 'self'; frame-ancestors 'none'");

$L = in_array($_GET['l'] ?? '', ['en', 'ar'], true) ? $_GET['l'] : 'fr';
function T(string $fr, string $en, string $ar): string { global $L; return ['fr' => $fr, 'en' => $en, 'ar' => $ar][$L]; }
function h(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES); }
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$msg = '';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) throw new Refus('csrf', 403);
        $a = (string)($_POST['a'] ?? '');
        if ($a === 'connexion') {
            debit('ed:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 8, 900);
            $e = ligne('SELECT * FROM m_editeurs WHERE identifiant=?', [mb_strtolower(trim((string)$_POST['identifiant']))]);
            if (!$e || !password_verify((string)$_POST['mot_de_passe'], $e['hash'])) throw new Refus('identifiants_invalides', 401);
            session_regenerate_id(true);
            $_SESSION['ed'] = (int)$e['id'];
        } elseif ($a === 'sortir') {
            session_destroy();
            header('Location: editeur.php');
            exit;
        } elseif (empty($_SESSION['ed'])) throw new Refus('non_connecte', 401);
        elseif ($a === 'essai') { evaluation((string)$_POST['nom'], (string)$_POST['email'], (int)$_POST['jours']); $msg = T('Essai créé, invitation envoyée.', 'Trial created, invitation sent.', 'تم إنشاء التجربة وإرسال الدعوة.'); }
        elseif ($a === 'licence') { action_licence((int)$_POST['id'], (string)$_POST['action'], $_POST); $msg = T('Licence mise à jour.', 'Licence updated.', 'تم تحديث الرخصة.'); }
        elseif ($a === 'sauvegarde') { sauvegarder((int)client((int)$_POST['id'])['id'], 'manuelle'); $msg = T('Sauvegarde faite.', 'Backup done.', 'تم النسخ الاحتياطي.'); }
    }
} catch (Refus $e) {
    $msg = T('Refusé', 'Refused', 'مرفوض') . ' : ' . $e->getMessage();
}
$csrf = '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
?>
<!doctype html>
<html lang="<?= $L ?>" dir="<?= $L === 'ar' ? 'rtl' : 'ltr' ?>">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Masar — <?= T('éditeur', 'publisher', 'الناشر') ?></title>
<style>body{font:15px system-ui,sans-serif;margin:0 auto;max-width:900px;padding:16px;color-scheme:light dark}input,select,button{font:inherit;padding:6px;margin:3px;max-width:100%}fieldset,article{border:1px solid #8886;border-radius:10px;margin:0 0 12px;padding:10px}form{display:inline}</style>
<p><a href="?l=fr">Français</a> · <a href="?l=en">English</a> · <a href="?l=ar">العربية</a></p>
<h1>Masar — <?= T('console de l’éditeur', 'publisher console', 'لوحة الناشر') ?></h1>
<?php if ($msg): ?><p role="status"><b><?= h($msg) ?></b></p><?php endif ?>
<?php if (empty($_SESSION['ed'])): ?>
<form method="post" action="?l=<?= $L ?>"><?= $csrf ?><input type="hidden" name="a" value="connexion">
<input name="identifiant" required placeholder="<?= T('Identifiant', 'Username', 'اسم المستخدم') ?>"><input name="mot_de_passe" type="password" required placeholder="<?= T('Mot de passe', 'Password', 'كلمة السر') ?>"><button><?= T('Se connecter', 'Sign in', 'دخول') ?></button></form>
<?php else: ?>
<form method="post" action="?l=<?= $L ?>"><?= $csrf ?><input type="hidden" name="a" value="sortir"><button><?= T('Se déconnecter', 'Sign out', 'خروج') ?></button></form>
<fieldset><legend><?= T('Nouvel essai', 'New trial', 'تجربة جديدة') ?></legend><form method="post" action="?l=<?= $L ?>"><?= $csrf ?><input type="hidden" name="a" value="essai">
<input name="nom" required placeholder="<?= T('Auto-école', 'Driving school', 'مدرسة السياقة') ?>"><input name="email" type="email" required placeholder="E-mail">
<input name="jours" type="number" min="1" max="60" value="14" required> <?= T('jours', 'days', 'يوم') ?> <button><?= T('Créer', 'Create', 'إنشاء') ?></button></form></fieldset>
<?php foreach (clients_liste() as $c): $lic = $c['licence']; ?>
<article><b><?= h($c['nom']) ?></b> · <?= h($c['contact_email']) ?><br>
<?= h($lic['type']) ?> · <?= h($lic['statut']) ?> · <?= h($lic['fin'] ?? '∞') ?> · <?= T('utilisateurs', 'users', 'المستخدمون') ?> : <?= $c['utilisateurs'] ?><br>
<?php $f = fn(string $action) => '<form method="post" action="?l=' . $L . '">' . $csrf . '<input type="hidden" name="a" value="licence"><input type="hidden" name="id" value="' . h($c['id']) . '"><input type="hidden" name="action" value="' . $action . '">'; ?>
<?= $f('prolonger') ?><input name="jours" type="number" min="1" max="1100" value="30"><button><?= T('Prolonger', 'Extend', 'تمديد') ?></button></form>
<?= $f($lic['statut'] === 'suspendu' ? 'reactiver' : 'suspendre') ?><button><?= $lic['statut'] === 'suspendu' ? T('Réactiver', 'Reactivate', 'إعادة التفعيل') : T('Suspendre', 'Suspend', 'تعليق') ?></button></form>
<?php if ($lic['type'] === 'essai'): ?><?= $f('convertir') ?><select name="type"><option value="annuel"><?= T('annuel', 'yearly', 'سنوي') ?></option><option value="mensuel"><?= T('mensuel', 'monthly', 'شهري') ?></option></select><input type="date" name="fin" required><button><?= T('Convertir', 'Convert', 'تحويل') ?></button></form><?php endif ?>
<form method="post" action="?l=<?= $L ?>"><?= $csrf ?><input type="hidden" name="a" value="sauvegarde"><input type="hidden" name="id" value="<?= h($c['id']) ?>"><button><?= T('Sauvegarder', 'Back up', 'نسخ احتياطي') ?></button></form>
</article>
<?php endforeach; endif ?>
</html>
