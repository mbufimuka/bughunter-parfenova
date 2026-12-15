<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
if ($argc !== 3) {
    fwrite(STDERR, "Использование: php create-admin.php email \"Имя\"\nПароль передайте через стандартный ввод.\n");
    exit(1);
}
try {
    $password = rtrim(stream_get_contents(STDIN), "\r\n");
    $email = strtolower(trim($argv[1]));
    $error = validateCredentials($email, $password);
    if ($error !== null || trim($argv[2]) === '' || mb_strlen($argv[2], 'UTF-8') > 100) {
        throw new InvalidArgumentException($error ?? 'Некорректное имя.');
    }
    $pdo = appDatabase();
    $query = $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, 'admin')");
    $query->execute([trim($argv[2]), $email, password_hash($password, PASSWORD_DEFAULT)]);
    echo "Администратор создан.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Не удалось создать администратора: " . $error->getMessage() . "\n");
    exit(1);
}
