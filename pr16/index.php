<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/../pr15/auth.php';
require __DIR__ . '/../pr15/bugs.php';
require __DIR__ . '/projects.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function field(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}
function go(string $page, ?int $id = null): never
{
    header('Location: /?page=' . rawurlencode($page) . ($id === null ? '' : '&id=' . $id), true, 303);
    exit;
}
function positiveId(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new InvalidArgumentException('Некорректный ID.');
    }
    return $id;
}
function tokenField(string $token): void
{
    echo '<input type="hidden" name="csrf" value="' . h($token) . '">';
}

startSecureSession();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'projects';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$error = $user = $project = null;
$projects = $bugs = [];
try {
    $pdo = projectDatabase();
    $user = currentUser($pdo);
    $pages = ['login','register','logout','projects','project-view','project-create','project-edit',
        'project-delete','bugs','bug-create','status'];
    if (!in_array($page, $pages, true)) {
        http_response_code(404);
        $page = 'missing';
        $error = 'Страница не найдена.';
    } elseif (!$user && !in_array($page, ['login','register'], true)) {
        go('login');
    } elseif ($user && in_array($page, ['login','register'], true)) {
        go('projects');
    }
    if ($method === 'POST' && $page !== 'missing') {
        if (!validCsrf(field('csrf'))) {
            http_response_code(403);
            $error = 'Форма устарела. Обновите страницу.';
        } else {
            switch ($page) {
                case 'register':
                    registerUser($pdo, field('email'), field('password'), field('name'));
                    $_SESSION['notice'] = 'Регистрация завершена. Войдите в систему.';
                    go('login');
                case 'login':
                    $email = strtolower(trim(field('email')));
                    $password = field('password');
                    if (validateCredentials($email, $password) !== null || !($account = authenticate($pdo, $email, $password))) {
                        throw new InvalidArgumentException('Неверный email или пароль.');
                    }
                    signIn($account);
                    go('projects');
                case 'logout':
                    signOut();
                    go('login');
                case 'project-create':
                case 'project-edit':
                    $id = $page === 'project-edit' ? positiveId(field('id')) : null;
                    if ($id !== null) {
                        $project = getProject($pdo, $id);
                        if (!canManageProject($user, $project)) {
                            throw new DomainException('Недостаточно прав.');
                        }
                    }
                    $id = saveProject($pdo, $user, $id, field('code'), field('name'), field('description'));
                    $_SESSION['notice'] = 'Проект сохранён.';
                    go('project-view', $id);
                case 'project-delete':
                    deleteProject($pdo, $user, positiveId(field('id')));
                    $_SESSION['notice'] = 'Проект удалён.';
                    go('projects');
                case 'bug-create':
                    createBug($pdo, $user, positiveId(field('project')), field('title'), field('description'));
                    $_SESSION['notice'] = 'Дефект создан.';
                    go('bugs');
                case 'status':
                    updateStatus($pdo, $user, positiveId(field('bug')), field('status'));
                    $_SESSION['notice'] = 'Статус обновлён.';
                    go('bugs');
                default:
                    http_response_code(405);
                    $error = 'Метод не поддерживается.';
            }
        }
    } elseif ($method !== 'GET') {
        http_response_code(405);
        $error = 'Метод не поддерживается.';
    }
    if (in_array($page, ['project-view','project-edit','project-delete'], true)) {
        $id = positiveId($method === 'POST' ? field('id') : ($_GET['id'] ?? null));
        $project = getProject($pdo, $id);
        if ($page !== 'project-view' && !canManageProject($user, $project)) {
            throw new DomainException('Недостаточно прав.');
        }
    }
    if ($page === 'projects' || $page === 'bug-create') {
        $projects = listProjects($pdo);
    }
    if ($page === 'bugs') {
        $bugs = visibleBugs($pdo, $user);
    }
    if (($page === 'logout' || $page === 'status') && $method === 'GET') {
        http_response_code(405);
        $error = 'Используйте форму для выполнения действия.';
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    $error = $exception->getMessage();
} catch (OutOfBoundsException $exception) {
    http_response_code(404);
    $error = $exception->getMessage();
} catch (DomainException $exception) {
    $project = null;
    http_response_code(403);
    $error = 'Недостаточно прав для этого действия.';
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось выполнить запрос. Проверьте настройку базы.';
}
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
$token = csrfToken();
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>BugHunter · Проекты</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#edf5fc;color:#23384a;font:16px Arial,sans-serif}
header{background:#123d64;color:white;padding:18px max(5%,calc((100% - 1100px)/2));display:flex;align-items:center;gap:18px;flex-wrap:wrap}
header strong{font-size:23px}header a{color:white;text-decoration:none}header form{margin:0}
main{max-width:1100px;margin:32px auto;padding:0 20px}h1,h2{color:#174c78}p{line-height:1.55}
.card{background:white;border:1px solid #c9ddec;border-radius:10px;padding:22px;margin-top:20px}.narrow{max-width:560px}
label{display:block;margin:12px 0 5px}input,textarea,select,button,.button{font:inherit;padding:10px 12px;border:1px solid #a7c3d9;border-radius:6px}
input:not([type=hidden]),textarea,select{width:100%}button,.button{background:#1767a6;color:white;cursor:pointer;text-decoration:none;display:inline-block}
.danger{background:#a23535}.actions{margin-top:16px;display:flex;gap:10px;flex-wrap:wrap}form{margin:0}
.scroll{overflow-x:auto}table{border-collapse:collapse;width:100%;text-align:left}th,td{padding:10px;border-bottom:1px solid #d5e4ef;vertical-align:top}th{background:#e2f0fb}
.error,.notice{padding:12px;border-radius:6px}.error{background:#fff0f0;color:#8f2424}.notice{background:#e3f3ff;color:#174c78}
.muted{color:#526d83}a{color:#145487}.inline{display:flex;gap:6px;flex-wrap:wrap}.inline select{width:auto}
</style>
</head>
<body>
<header><strong>BugHunter</strong>
<?php if ($user): ?>
    <a href="/?page=projects">Проекты</a><a href="/?page=bugs">Дефекты</a>
    <span><?= h($user['full_name']) ?> · <?= isAdmin($user) ? 'admin' : 'user' ?></span>
    <form method="post" action="/?page=logout"><?php tokenField($token); ?><button>Выйти</button></form>
<?php else: ?>
    <a href="/?page=login">Вход</a><a href="/?page=register">Регистрация</a>
<?php endif; ?>
</header>
<main>
<p class="muted">ПР 16 · Парфёнова Д. Г. · Управление проектами</p>
<?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
<?php if ($page === 'login' || $page === 'register'): ?>
    <section class="card narrow"><h1><?= $page === 'login' ? 'Вход' : 'Регистрация' ?></h1>
    <form method="post" action="/?page=<?= h($page) ?>"><?php tokenField($token); ?>
        <?php if ($page === 'register'): ?><label for="name">Имя</label><input id="name" name="name" required maxlength="100" autocomplete="name"><?php endif; ?>
        <label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email">
        <label for="password">Пароль</label><input id="password" name="password" type="password" required minlength="8" autocomplete="<?= $page === 'login' ? 'current-password' : 'new-password' ?>">
        <div class="actions"><button><?= $page === 'login' ? 'Войти' : 'Зарегистрироваться' ?></button></div>
    </form></section>
<?php elseif ($page === 'projects' && $user): ?>
    <section class="card"><h1>Проекты</h1>
    <div class="actions"><a class="button" href="/?page=project-create">Создать проект</a></div>
    <?php if (!$projects): ?><p>Проектов пока нет.</p><?php else: ?>
    <div class="scroll"><table><thead><tr><th>Код</th><th>Название</th><th>Владелец</th><th>Дефекты</th><th>Действия</th></tr></thead>
    <tbody><?php foreach ($projects as $p): ?><tr>
        <td><?= h($p['code']) ?></td><td><a href="/?page=project-view&amp;id=<?= (int) $p['project_id'] ?>"><?= h($p['name']) ?></a></td>
        <td><?= h($p['owner_name'] ?? 'Не назначен') ?></td><td><?= (int) $p['bug_count'] ?></td>
        <td><?php if (canManageProject($user, $p)): ?>
            <a href="/?page=project-edit&amp;id=<?= (int) $p['project_id'] ?>">Изменить</a>
            <?php if (!(int) $p['bug_count']): ?> · <a href="/?page=project-delete&amp;id=<?= (int) $p['project_id'] ?>">Удалить</a><?php endif; ?>
        <?php else: ?><span class="muted">Просмотр</span><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?></section>
<?php elseif ($page === 'project-view' && $project): ?>
    <section class="card"><h1><?= h($project['name']) ?></h1>
    <p>Код: <?= h($project['code']) ?></p><p><?= nl2br(h($project['description'])) ?></p>
    <p>Владелец: <?= h($project['owner_name'] ?? 'Не назначен') ?></p><p>Дефектов: <?= (int) $project['bug_count'] ?></p>
    <?php if (canManageProject($user, $project)): ?><div class="actions">
    <a class="button" href="/?page=project-edit&amp;id=<?= (int) $project['project_id'] ?>">Изменить</a>
    <?php if (!(int) $project['bug_count']): ?><a class="button danger" href="/?page=project-delete&amp;id=<?= (int) $project['project_id'] ?>">Удалить</a><?php endif; ?>
    </div><?php endif; ?><p><a href="/?page=projects">К списку проектов</a></p></section>
<?php elseif (($page === 'project-create' || $page === 'project-edit') && $user && ($page === 'project-create' || $project)): ?>
    <section class="card narrow"><h1><?= $page === 'project-create' ? 'Новый проект' : 'Редактирование проекта' ?></h1>
    <form method="post" action="/?page=<?= h($page) ?>"><?= '' ?><?php tokenField($token); ?>
        <?php if ($project): ?><input type="hidden" name="id" value="<?= (int) $project['project_id'] ?>"><?php endif; ?>
        <label for="code">Код</label><input id="code" name="code" required maxlength="20" value="<?= h($project['code'] ?? '') ?>" placeholder="BH-01">
        <label for="name">Название</label><input id="name" name="name" required maxlength="120" value="<?= h($project['name'] ?? '') ?>">
        <label for="description">Описание</label><textarea id="description" name="description" maxlength="2000" rows="5"><?= h($project['description'] ?? '') ?></textarea>
        <div class="actions"><button>Сохранить</button><a href="/?page=projects">Отмена</a></div>
    </form></section>
<?php elseif ($page === 'project-delete' && $project): ?>
    <section class="card narrow"><h1>Удаление проекта</h1><p>Удалить «<?= h($project['name']) ?>»?</p>
    <?php if ((int) $project['bug_count']): ?><p class="error">Проект с дефектами удалить нельзя.</p>
    <?php else: ?><form method="post" action="/?page=project-delete"><?php tokenField($token); ?>
    <input type="hidden" name="id" value="<?= (int) $project['project_id'] ?>">
    <div class="actions"><button class="danger">Подтвердить удаление</button><a href="/?page=projects">Отмена</a></div></form>
    <?php endif; ?></section>
<?php elseif ($page === 'bugs' && $user): ?>
    <section class="card"><h1>Дефекты</h1><div class="actions"><a class="button" href="/?page=bug-create">Создать дефект</a></div>
    <?php if (!$bugs): ?><p>Дефектов пока нет.</p><?php else: ?>
    <div class="scroll"><table><thead><tr><th>Название</th><th>Проект</th><th>Автор</th><th>Статус</th></tr></thead>
    <tbody><?php foreach ($bugs as $bug): ?><tr><td><?= h($bug['title']) ?></td><td><?= h($bug['project_name']) ?></td>
    <td><?= h($bug['author_name']) ?></td><td><?= h($bug['status']) ?>
    <?php if (isAdmin($user)): ?><form class="inline" method="post" action="/?page=status"><?php tokenField($token); ?>
    <input type="hidden" name="bug" value="<?= (int) $bug['bug_id'] ?>"><select name="status" aria-label="Статус">
    <?php foreach (['New','Assigned','In Progress','Fixed','Closed','Reopened'] as $s): ?><option<?= $s === $bug['status'] ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
    </select><button>Сохранить</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?></section>
<?php elseif ($page === 'bug-create' && $user): ?>
    <section class="card narrow"><h1>Новый дефект</h1>
    <?php if (!$projects): ?><p>Сначала <a href="/?page=project-create">создайте проект</a>.</p><?php else: ?>
    <form method="post" action="/?page=bug-create"><?php tokenField($token); ?>
    <label for="project">Проект</label><select id="project" name="project"><?php foreach ($projects as $p): ?>
    <option value="<?= (int) $p['project_id'] ?>"><?= h($p['name']) ?></option><?php endforeach; ?></select>
    <label for="title">Название</label><input id="title" name="title" required maxlength="160">
    <label for="description">Описание</label><textarea id="description" name="description" maxlength="4000"></textarea>
    <div class="actions"><button>Создать</button></div></form><?php endif; ?></section>
<?php endif; ?>
</main>
</body>
</html>
