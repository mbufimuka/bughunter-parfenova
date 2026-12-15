<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/db.php';

$directory = __DIR__ . '/data';
$path = $directory . '/bughunter.db';
try {
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Не удалось создать каталог data.');
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version === 1) {
        echo "База уже инициализирована: $path\n";
        exit(0);
    }
    if ($version !== 0 || (int) $pdo->query(
        "SELECT count(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
    )->fetchColumn() !== 0) {
        throw new RuntimeException('Файл содержит неизвестную схему. Сохраните его и проверьте версию.');
    }
    $schema = file_get_contents(__DIR__ . '/schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Не удалось прочитать schema.sql.');
    }
    $pdo->beginTransaction();
    $pdo->exec($schema);
    $user = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)');
    foreach ([
        ['Анна Миронова', 'anna@example.test', 'tester'],
        ['Илья Серов', 'ilya@example.test', 'developer'],
    ] as [$name, $email, $role]) {
        $user->execute([$name, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $role]);
    }
    $project = $pdo->prepare('INSERT INTO projects (code, name, description) VALUES (?, ?, ?)');
    $project->execute(['BH-DEMO', 'Учебный портал', 'Демонстрационный проект']);
    $bug = $pdo->prepare('INSERT INTO bugs (project_id, author_id, title, description, priority) VALUES (?, ?, ?, ?, ?)');
    $bug->execute([1, 1, 'Ошибка входа', 'Форма не принимает корректный email.', 'High']);
    $bug->execute([1, 2, 'Сбой отчёта', 'Отчёт не открывается после фильтрации.', 'Medium']);
    $pdo->exec('PRAGMA user_version = 1');
    $pdo->commit();
    echo "База создана: $path\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Ошибка инициализации: " . $error->getMessage() . "\n");
    exit(1);
}
