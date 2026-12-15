<?php
declare(strict_types=1);

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('bughunter_pr15');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function validCsrf(mixed $token): bool
{
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function validateCredentials(string $email, string $password): ?string
{
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Введите корректный email.';
    }
    // PASSWORD_DEFAULT использует bcrypt в PHP 8.1. Его предел составляет 72 байта.
    if (mb_strlen($password, 'UTF-8') < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        return 'Пароль должен содержать от 8 символов и не более 72 байт.';
    }
    return null;
}

function registerUser(PDO $pdo, string $email, string $password, string $name): void
{
    $email = strtolower(trim($email));
    $error = validateCredentials($email, $password);
    if ($error !== null || trim($name) === '' || mb_strlen($name, 'UTF-8') > 100) {
        throw new InvalidArgumentException($error ?? 'Введите имя длиной до 100 символов.');
    }
    $statement = $pdo->prepare(
        "INSERT INTO users (full_name, email, password_hash, role) VALUES (:name, :email, :hash, 'tester')"
    );
    try {
        $statement->execute(['name' => trim($name), 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            throw new InvalidArgumentException('Учётная запись с таким email уже существует.');
        }
        throw $error;
    }
}

function authenticate(PDO $pdo, string $email, string $password): ?array
{
    $statement = $pdo->prepare('SELECT user_id, full_name, password_hash, role FROM users WHERE email = :email');
    $statement->execute(['email' => strtolower(trim($email))]);
    $user = $statement->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        return null;
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $update = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :id');
        $update->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user['user_id']]);
    }
    unset($user['password_hash']);
    return $user;
}

function signIn(array $user): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'user_id' => (int) $user['user_id'],
        'role' => $user['role'],
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

function currentUser(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $statement = $pdo->prepare('SELECT user_id, full_name, role FROM users WHERE user_id = :id');
    $statement->execute(['id' => (int) $_SESSION['user_id']]);
    $user = $statement->fetch();
    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['role']);
        return null;
    }
    // Права берутся из БД при каждом запросе, включая изменения роли.
    $_SESSION['role'] = $user['role'];
    return $user;
}

function signOut(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

function isAdmin(array $user): bool
{
    return $user['role'] === 'admin';
}
