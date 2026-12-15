<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/db.php';
$path = bugDatabasePath();
try {
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) {
        throw new RuntimeException('Не удалось создать каталог данных.');
    }
    if (isset($argv[1])) {
        if ($argv[1] !== '--from' || !isset($argv[2]) || !is_file($argv[2]) || file_exists($path)) {
            throw new InvalidArgumentException('Укажите --from существующая_БД и новый путь назначения.');
        }
        $source = connectDatabase($argv[2]);
        if (!in_array((int) $source->query('PRAGMA user_version')->fetchColumn(), [4, 5], true)) {
            throw new RuntimeException('Ожидается база ПР 18 или ПР 19.');
        }
        $source->exec('VACUUM INTO ' . $source->quote($path));
        $pdo = connectDatabase($path);
    } elseif (is_file($path)) {
        $pdo = connectDatabase($path);
    } else {
        $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->beginTransaction();
        foreach (['/../pr14/schema.sql', '/../pr16/migration.sql', '/../pr17/migration.sql', '/../pr18/migration.sql'] as $file) {
            $sql = file_get_contents(__DIR__ . $file);
            if ($sql === false) { throw new RuntimeException('Не удалось прочитать схему.'); }
            $pdo->exec($sql);
        }
        $pdo->exec('PRAGMA user_version = 4');
        $pdo->commit();
    }
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version === 5) { echo "База ПР 20 уже готова.\n"; exit(0); }
    if ($version !== 4) { throw new RuntimeException('Неизвестная версия базы.'); }
    $sql = file_get_contents(__DIR__ . '/migration.sql');
    if ($sql === false) { throw new RuntimeException('Не удалось прочитать миграцию.'); }
    $pdo->beginTransaction();
    $pdo->exec($sql);
    $pdo->exec('PRAGMA user_version = 5');
    $pdo->commit();
    echo "База ПР 20 готова.\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    fwrite(STDERR, "Ошибка: " . $error->getMessage() . "\n");
    exit(1);
}
