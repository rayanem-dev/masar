<?php
declare(strict_types=1);
/* Noyau : configuration, base, multisite (préfixe de tables par auto-école), licences, outils. */
date_default_timezone_set('Africa/Algiers');
const RACINE = __DIR__ . '/..';
const GRACE_JOURS = 7;

function cfg(string $k, string $def = ''): string
{
    static $c = null;
    if ($c === null) {
        $f = getenv('MASAR_CONFIG') ?: RACINE . '/config.php';
        $c = is_file($f) ? (array)require $f : [];
    }
    return (string)($c[$k] ?? $def);
}
function stockage(string $sous = ''): string
{
    $d = rtrim(cfg('stockage', RACINE . '/storage'), '/') . ($sous !== '' ? "/$sous" : '');
    if (!is_dir($d)) mkdir($d, 0750, true);
    $base = rtrim(cfg('stockage', RACINE . '/storage'), '/');
    if (!is_file("$base/.htaccess")) @file_put_contents("$base/.htaccess", "Require all denied\n");
    return $d;
}
function version_app(): string { return (string)(json_decode((string)file_get_contents(RACINE . '/version.json'), true)['version'] ?? ''); }

function db(): PDO
{
    static $p = null;
    if (!$p) {
        $p = new PDO(cfg('db_dsn'), cfg('db_user'), cfg('db_pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_STRINGIFY_FETCHES => false]);
        $p->exec("SET NAMES utf8mb4");
    }
    return $p;
}

/* Espace courant : {table} dans le SQL devient c<ID>_table. Les tables centrales s'écrivent m_xxx. */
function espace(?int $id = null): int
{
    static $e = 0;
    if ($id !== null) $e = $id;
    return $e;
}
function sql(string $s): string
{
    return preg_replace_callback('/\{(\w+)\}/', function ($m) {
        if (!espace()) throw new RuntimeException('espace non défini');
        return 'c' . espace() . '_' . $m[1];
    }, $s);
}
function q(string $s, array $p = []): PDOStatement
{
    $st = db()->prepare(sql($s));
    foreach (array_values($p) as $i => $v) $st->bindValue($i + 1, is_bool($v) ? (int)$v : $v, is_int($v) || is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
    $st->execute();
    return $st;
}
function lignes(string $s, array $p = []): array { return q($s, $p)->fetchAll(); }
function ligne(string $s, array $p = []): ?array { return q($s, $p)->fetch() ?: null; }
function val(string $s, array $p = []): mixed { $v = q($s, $p)->fetchColumn(); return $v === false ? null : $v; }
function inserer(string $table, array $d): int
{
    $t = str_starts_with($table, 'm_') ? $table : '{' . $table . '}';
    q("INSERT INTO $t (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
    return (int)db()->lastInsertId();
}
function maj(string $table, int $id, array $d): void
{
    if (!$d) return;
    $t = str_starts_with($table, 'm_') ? $table : '{' . $table . '}';
    q("UPDATE $t SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE id=?', [...array_values($d), $id]);
}
function transaction(callable $f): mixed
{
    if (db()->inTransaction()) return $f();
    db()->beginTransaction();
    try { $r = $f(); db()->commit(); return $r; }
    catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}

class Refus extends RuntimeException
{
    function __construct(string $code, public int $http = 400, public array $plus = []) { parent::__construct($code); }
}

function journal(string $action, string $detail = '', ?int $utilisateur = null): void
{
    inserer('journal', ['utilisateur_id' => $utilisateur ?? ($_SESSION['uid'] ?? null), 'action' => $action, 'detail' => mb_substr($detail, 0, 250), 'quand' => date('Y-m-d H:i:s')]);
}
/** Limite de débit : $max essais par tranche de $secondes pour la clé donnée. */
function debit(string $cle, int $max, int $secondes): void
{
    $cle = hash('sha256', $cle);
    $depuis = time() - $secondes;
    q('DELETE FROM m_essais WHERE quand < ?', [time() - 86400]);
    if ((int)val('SELECT COUNT(*) FROM m_essais WHERE cle=? AND quand>?', [$cle, $depuis]) >= $max) throw new Refus('trop_essais', 429);
    q('INSERT INTO m_essais (cle,quand) VALUES (?,?)', [$cle, time()]);
}
function mot_de_passe_valide(string $m): void { if (mb_strlen($m) < 8) throw new Refus('mot_de_passe_court', 422); }
function ajouter_jours(string $date, int $j): string { return date('Y-m-d', strtotime("$date $j days")); }

/* ---------- Licence d'une auto-école ---------- */
function licence_etat(array $c, ?string $jour = null): string
{
    $jour ??= date('Y-m-d');
    if ($c['suspendu']) return 'suspendu';
    if (!$c['fin'] || $jour <= $c['fin']) return $c['type'] === 'essai' ? 'essai' : 'actif';
    return $jour <= ajouter_jours($c['fin'], GRACE_JOURS) ? 'grace' : 'expire';
}
