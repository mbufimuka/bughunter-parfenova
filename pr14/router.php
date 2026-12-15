<?php
declare(strict_types=1);
// Встроенный сервер PHP передаёт сюда все запросы. Файл базы остаётся закрытым.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
} else {
    http_response_code(404);
    echo 'Страница не найдена';
}
