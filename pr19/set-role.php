<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/db.php';
if (count($argv) !== 3 || !filter_var($argv[1], FILTER_VALIDATE_EMAIL)
    || !in_array($argv[2], ['customer','tester','developer','admin'], true)) {
    fwrite(STDERR, "Использование: php set-role.php email роль\n");
    exit(1);
}
try {
    $pdo = bugDatabase();
    $query = $pdo->prepare('UPDATE users SET role = ? WHERE email = ?');
    $query->execute([$argv[2], strtolower($argv[1])]);
    if (!$query->rowCount()) { throw new RuntimeException('Пользователь не найден.'); }
    echo "Роль обновлена.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
