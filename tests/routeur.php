<?php // serveur de test : reproduit les règles du .htaccess
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Même politique de contenu qu'en production : la page est servie ici pour pouvoir poser l'en-tête.
if ($p === '/' && preg_match('/Content-Security-Policy "([^"]+)"/', file_get_contents(__DIR__ . '/../web/.htaccess'), $m)) {
    header('Content-Security-Policy: ' . $m[1]); header('Content-Type: text/html; charset=utf-8'); readfile(__DIR__ . '/../web/index.html'); return true;
}
if (str_starts_with($p, '/jawla-admin/v1/')) { require __DIR__ . '/../web/jawla-admin.php'; return true; }
if (preg_match('#^/(inc|storage|config)#', $p)) { http_response_code(403); return true; }
return false;
