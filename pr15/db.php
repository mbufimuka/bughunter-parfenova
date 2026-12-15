<?php
declare(strict_types=1);
require_once __DIR__ . '/../pr14/db.php';

function databasePath(): string
{
    $configured = getenv('BUGHUNTER_DB');
    return $configured !== false && $configured !== '' ? $configured : __DIR__ . '/data/bughunter.db';
}

function appDatabase(): PDO
{
    return connectDatabase(databasePath());
}
