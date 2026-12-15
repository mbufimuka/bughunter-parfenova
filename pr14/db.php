<?php
declare(strict_types=1);

function connectDatabase(?string $path = null): PDO
{
    $path ??= __DIR__ . '/data/bughunter.db';
    if ($path !== ':memory:' && !is_file($path)) {
        throw new RuntimeException('База не создана. Выполните php init.php.');
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function findBugs(PDO $pdo, string $search = ''): array
{
    $query = $pdo->prepare(
        'SELECT b.bug_id, b.title, b.status, b.priority, b.created_at,
                p.name AS project_name, u.full_name AS author_name
         FROM bugs b
         JOIN projects p ON p.project_id = b.project_id
         JOIN users u ON u.user_id = b.author_id
         WHERE b.title LIKE :search ESCAPE "\\"
         ORDER BY b.bug_id'
    );
    $literal = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
    $query->execute(['search' => '%' . $literal . '%']);
    return $query->fetchAll();
}
