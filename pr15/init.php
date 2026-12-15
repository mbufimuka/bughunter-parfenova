<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/db.php';
$path = databasePath();
try {
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) {
        throw new RuntimeException('Не удалось создать каталог данных.');
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version === 1) {
        echo "База уже создана.\n";
        exit(0);
    }
    if ($version !== 0 || (int) $pdo->query(
        "SELECT count(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"
    )->fetchColumn() !== 0) {
        throw new RuntimeException('Обнаружена неизвестная схема базы.');
    }
    $schema = file_get_contents(__DIR__ . '/../pr14/schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Не удалось прочитать схему ПР 14.');
    }
    $pdo->beginTransaction();
    $pdo->exec($schema);
    $query = $pdo->prepare('INSERT INTO projects (code, name, description) VALUES (?, ?, ?)');
    $query->execute(['BH-DEMO', 'Учебный портал', 'Демонстрационный проект']);
    $pdo->exec('PRAGMA user_version = 1');
    $pdo->commit();
    echo "База создана. Зарегистрируйте пользователя через форму или создайте администратора командой php create-admin.php.\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Ошибка: " . $error->getMessage() . "\n");
    exit(1);
}
