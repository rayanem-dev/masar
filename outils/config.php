<?php // Écrit web/config.php à partir des variables d'environnement (utilisé par la publication ; jamais dans le dépôt).
$v = fn(string $k) => (string)getenv($k);
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'INSTALL_KEY', 'JAWLA_ADMIN_KEY', 'BACKUP_KEY'] as $k)
    if ($v($k) === '') { fwrite(STDERR, "Secret manquant : $k\n"); exit(1); }
foreach (['INSTALL_KEY' => 16, 'JAWLA_ADMIN_KEY' => 32, 'BACKUP_KEY' => 32] as $k => $n)
    if (strlen($v($k)) < $n) { fwrite(STDERR, "Secret trop court : $k ($n caractères au moins)\n"); exit(1); }
$c = ['db_dsn' => 'mysql:host=' . $v('DB_HOST') . ';dbname=' . $v('DB_NAME') . ';charset=utf8mb4', 'db_user' => $v('DB_USER'), 'db_pass' => $v('DB_PASS'),
    'install_key' => $v('INSTALL_KEY'), 'jawla_admin_key' => $v('JAWLA_ADMIN_KEY'), 'backup_key' => $v('BACKUP_KEY'), 'url' => 'https://masar.jawladev.com', 'mail_from' => 'masar@jawladev.com'];
file_put_contents(__DIR__ . '/../web/config.php', '<?php return ' . var_export($c, true) . ";\n");
