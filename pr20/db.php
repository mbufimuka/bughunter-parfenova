<?php
declare(strict_types=1);
require_once __DIR__ . '/../pr14/db.php';

function bugDatabasePath(): string
{
    $path = getenv('BUGHUNTER_DB');
    return $path !== false && $path !== '' ? $path : __DIR__ . '/data/bughunter.db';
}

function bugDatabase(): PDO
{
    return connectDatabase(bugDatabasePath());
}
