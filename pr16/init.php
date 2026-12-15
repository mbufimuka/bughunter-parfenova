<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/db.php';
$path = projectDatabasePath();
try {
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) {
        throw new RuntimeException('Не удалось создать каталог данных.');
    }
    if (isset($argv[1])) {
        if ($argv[1] !== '--from' || !isset($argv[2]) || !is_file($argv[2]) || file_exists($path)) {
            throw new InvalidArgumentException('Для копирования укажите --from существующая_БД и новый путь назначения.');
        }
        $source = connectDatabase($argv[2]);
        if ((int) $source->query('PRAGMA user_version')->fetchColumn() !== 1) {
            throw new RuntimeException('Ожидается база ПР 15 версии 1.');
        }
        $source->exec('VACUUM INTO ' . $source->quote($path));
        $pdo = connectDatabase($path);
    } elseif (is_file($path)) {
        $pdo = connectDatabase($path);
    } else {
        $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $schema = file_get_contents(__DIR__ . '/../pr14/schema.sql');
        if ($schema === false) {
            throw new RuntimeException('Не удалось прочитать схему ПР 14.');
        }
        $pdo->beginTransaction();
        $pdo->exec($schema);
        $pdo->exec('PRAGMA user_version = 1');
        $pdo->commit();
    }
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version === 2) {
        echo "База ПР 16 уже готова.\n";
        exit(0);
    }
    if ($version !== 1) {
        throw new RuntimeException('Неизвестная версия базы.');
    }
    $migration = file_get_contents(__DIR__ . '/migration.sql');
    if ($migration === false) {
        throw new RuntimeException('Не удалось прочитать миграцию.');
    }
    $pdo->beginTransaction();
    $pdo->exec($migration);
    $pdo->exec('PRAGMA user_version = 2');
    $pdo->commit();
    echo "База ПР 16 готова.\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Ошибка: " . $error->getMessage() . "\n");
    exit(1);
}
