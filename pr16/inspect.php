<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/db.php';
$pdo = projectDatabase();
$columns = $pdo->query('PRAGMA table_info(projects)')->fetchAll();
$keys = $pdo->query('PRAGMA foreign_key_list(projects)')->fetchAll();
echo json_encode(['columns' => $columns, 'foreign_keys' => $keys], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
