<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/bugs.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function input(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}
function redirectTo(string $page): never
{
    header('Location: /?page=' . rawurlencode($page), true, 303);
    exit;
}

startSecureSession();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'bugs';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$error = null;
$user = null;
$bugs = [];
$projects = [];
try {
    $pdo = appDatabase();
    $user = currentUser($pdo);
    if (!in_array($page, ['login', 'register', 'logout', 'bugs', 'create', 'status'], true)) {
        http_response_code(404);
        $error = 'Страница не найдена.';
        $page = 'missing';
    } elseif (!$user && !in_array($page, ['login', 'register'], true)) {
        redirectTo('login');
    } elseif ($user && in_array($page, ['login', 'register'], true)) {
        redirectTo('bugs');
    }

    if ($method === 'POST' && $page !== 'missing') {
        if (!validCsrf(input('csrf'))) {
            http_response_code(403);
            $error = 'Форма устарела. Обновите страницу и повторите действие.';
        } else {
            switch ($page) {
                case 'register':
                    registerUser($pdo, input('email'), input('password'), input('name'));
                    $_SESSION['notice'] = 'Регистрация завершена. Войдите в систему.';
                    redirectTo('login');
                case 'login':
                    $email = strtolower(trim(input('email')));
                    $password = input('password');
                    if (validateCredentials($email, $password) !== null || !($account = authenticate($pdo, $email, $password))) {
                        throw new InvalidArgumentException('Неверный email или пароль.');
                    }
                    signIn($account);
                    redirectTo('bugs');
                case 'logout':
                    signOut();
                    redirectTo('login');
                case 'create':
                    createBug($pdo, $user, (int) input('project'), input('title'), input('description'));
                    $_SESSION['notice'] = 'Дефект создан.';
                    redirectTo('bugs');
                case 'status':
                    updateStatus($pdo, $user, (int) input('bug'), input('status'));
                    $_SESSION['notice'] = 'Статус обновлён.';
                    redirectTo('bugs');
                default:
                    http_response_code(405);
                    $error = 'Метод не поддерживается.';
            }
        }
    } elseif ($method !== 'GET') {
        http_response_code(405);
        $error = 'Метод не поддерживается.';
    }
    if ($page === 'logout' || $page === 'status') {
        if ($method === 'GET') {
            http_response_code(405);
            $error = 'Используйте форму для выполнения действия.';
        }
    }
    if ($page === 'bugs' && $user) {
        $bugs = visibleBugs($pdo, $user);
    }
    if ($page === 'create' && $user) {
        $projects = $pdo->query('SELECT project_id, name FROM projects ORDER BY name')->fetchAll();
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    $error = $exception->getMessage();
} catch (DomainException $exception) {
    http_response_code(403);
    $error = 'Недостаточно прав для этого действия.';
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось выполнить запрос. Проверьте настройку базы данных.';
}
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
$token = csrfToken();
function tokenField(string $token): void
{
    echo '<input type="hidden" name="csrf" value="' . h($token) . '">';
}
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>BugHunter · ПР 15</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#edf5fc;color:#23384a;font:16px Arial,sans-serif}
header{background:#123d64;color:white;padding:18px max(5%,calc((100% - 1100px)/2));display:flex;align-items:center;gap:18px;flex-wrap:wrap}
header strong{font-size:23px}header a{color:white;text-decoration:none}header form{margin:0}main{max-width:1100px;margin:32px auto;padding:0 20px}
h1,h2{color:#174c78}p{line-height:1.55}.card{background:white;border:1px solid #c9ddec;border-radius:10px;padding:22px;margin-top:20px}
.auth{max-width:480px}label{display:block;margin:12px 0 5px}input,textarea,select,button{font:inherit;padding:10px 12px;border:1px solid #a7c3d9;border-radius:6px}
input:not([type=hidden]),textarea,select{width:100%}button{background:#1767a6;color:white;cursor:pointer}form{margin:0}a{color:#145487}
.actions{margin-top:16px}.scroll{overflow-x:auto}table{border-collapse:collapse;width:100%;text-align:left}th,td{padding:10px;border-bottom:1px solid #d5e4ef;vertical-align:top}th{background:#e2f0fb}
.error,.notice{padding:12px;border-radius:6px}.error{background:#fff0f0;color:#8f2424}.notice{background:#e3f3ff;color:#174c78}
.inline{display:flex;gap:6px;flex-wrap:wrap}.inline select{width:auto}.muted{color:#526d83}
</style>
</head>
<body>
<header>
    <strong>BugHunter</strong>
    <?php if ($user): ?>
        <a href="/?page=bugs">Дефекты</a><a href="/?page=create">Создать</a>
        <span><?= h($user['full_name']) ?> · <?= isAdmin($user) ? 'admin' : 'user' ?></span>
        <form method="post" action="/?page=logout"><?php tokenField($token); ?><button type="submit">Выйти</button></form>
    <?php else: ?>
        <a href="/?page=login">Вход</a><a href="/?page=register">Регистрация</a>
    <?php endif; ?>
</header>
<main>
<p class="muted">ПР 15 · Парфёнова Д. Г. · Управление доступом</p>
<?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
<?php if ($page === 'login' || $page === 'register'): ?>
    <section class="card auth">
        <h1><?= $page === 'login' ? 'Вход' : 'Регистрация' ?></h1>
        <form method="post" action="/?page=<?= h($page) ?>">
            <?php tokenField($token); ?>
            <?php if ($page === 'register'): ?>
                <label for="name">Имя</label><input id="name" name="name" required maxlength="100" autocomplete="name">
            <?php endif; ?>
            <label for="email">Email</label><input id="email" name="email" type="email" required maxlength="254" autocomplete="email">
            <label for="password">Пароль</label><input id="password" name="password" type="password" required minlength="8" autocomplete="<?= $page === 'login' ? 'current-password' : 'new-password' ?>">
            <div class="actions"><button type="submit"><?= $page === 'login' ? 'Войти' : 'Зарегистрироваться' ?></button></div>
        </form>
    </section>
<?php elseif ($page === 'bugs' && $user): ?>
    <section class="card">
    <h1><?= isAdmin($user) ? 'Все дефекты' : 'Мои дефекты' ?></h1>
    <?php if (!$bugs): ?><p>Дефектов пока нет. <a href="/?page=create">Создать дефект</a></p>
    <?php else: ?>
    <div class="scroll"><table>
    <thead><tr><th>ID</th><th>Название</th><th>Проект</th><th>Автор</th><th>Статус</th></tr></thead>
    <tbody><?php foreach ($bugs as $bug): ?>
        <tr><td><?= (int) $bug['bug_id'] ?></td><td><?= h($bug['title']) ?></td>
        <td><?= h($bug['project_name']) ?></td><td><?= h($bug['author_name']) ?></td>
        <td><?= h($bug['status']) ?>
        <?php if (isAdmin($user)): ?>
            <form class="inline" method="post" action="/?page=status">
                <?php tokenField($token); ?><input type="hidden" name="bug" value="<?= (int) $bug['bug_id'] ?>">
                <select name="status" aria-label="Новый статус"><?php foreach (['New','Assigned','In Progress','Fixed','Closed','Reopened'] as $status): ?>
                <option<?= $status === $bug['status'] ? ' selected' : '' ?>><?= h($status) ?></option>
                <?php endforeach; ?></select><button type="submit">Сохранить</button>
            </form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
    </section>
<?php elseif ($page === 'create' && $user): ?>
    <section class="card auth"><h1>Новый дефект</h1>
    <form method="post" action="/?page=create">
        <?php tokenField($token); ?>
        <label for="project">Проект</label><select id="project" name="project" required>
        <?php foreach ($projects as $project): ?><option value="<?= (int) $project['project_id'] ?>"><?= h($project['name']) ?></option><?php endforeach; ?>
        </select>
        <label for="title">Название</label><input id="title" name="title" required maxlength="160">
        <label for="description">Описание</label><textarea id="description" name="description" maxlength="4000" rows="5"></textarea>
        <div class="actions"><button type="submit">Создать</button></div>
    </form></section>
<?php endif; ?>
</main>
</body>
</html>
