<?php
declare(strict_types=1);
require_once __DIR__ . '/../ui/journal.php';
journalTheme();
require __DIR__ . '/db.php';
require __DIR__ . '/../pr15/auth.php';
require __DIR__ . '/workflow.php';
require __DIR__ . '/analytics.php';
require __DIR__ . '/projects.php';
require __DIR__ . '/bug-service.php';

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
$error = $user = $project = $bug = null;
$projects = $bugs = $assignees = $comments = $history = $stats = $filters = [];
$total = $pagesCount = $currentPage = 0;
try {
    $pdo = bugDatabase();
    $user = currentUser($pdo);
    $pages = ['login','register','logout','projects','project-view','project-create','project-edit',
        'project-delete','bugs','dashboard','audit','bug-create','bug-view','bug-edit','status','comment'];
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
            $page = 'rejected';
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
                    if (!in_array($user['role'], ['tester', 'admin'], true)) { throw new DomainException('Недостаточно прав.'); }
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
                case 'bug-edit':
                    if (!in_array($user['role'], ['tester', 'admin'], true)) { throw new DomainException('Недостаточно прав.'); }
                    $id = $page === 'bug-edit' ? positiveId(field('id')) : null;
                    $data = [];
                    foreach (['project','assignee','title','description','steps','expected_result','actual_result','priority'] as $key) {
                        $data[$key] = field($key);
                    }
                    $id = saveBugCard($pdo, $user, $id, $data);
                    $_SESSION['notice'] = 'Карточка сохранена.';
                    go('bug-view', $id);
                case 'status':
                    transitionBug($pdo, $user, positiveId(field('bug')), field('status'));
                    $_SESSION['notice'] = 'Статус обновлён.';
                    go('bug-view', positiveId(field('bug')));
                case 'comment':
                    addBugComment($pdo, $user, positiveId(field('bug')), field('comment'));
                    $_SESSION['notice'] = 'Комментарий добавлен.';
                    go('bug-view', positiveId(field('bug')));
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
    if ($page === 'projects' || in_array($page, ['bug-create','bug-edit'], true)) {
        $projects = listProjects($pdo);
    }
    if ($page === 'project-create' && !in_array($user['role'], ['tester', 'admin'], true)) { throw new DomainException('Недостаточно прав.'); }
    if ($page === 'bug-create' && !in_array($user['role'], ['tester', 'admin'], true)) { throw new DomainException('Недостаточно прав.'); }
    if ($page === 'bugs') {
        [$bugs, $filters, $total, $currentPage, $pagesCount] = searchBugs($pdo, $_GET, $user);
        $projects = listProjects($pdo);
    }
    if ($page === 'audit' && !isAdmin($user)) { throw new DomainException('Недостаточно прав.'); }
    if ($page === 'dashboard') { $stats = dashboardStats($pdo, $user); }
    if (in_array($page, ['bug-view','bug-edit'], true)) {
        $id = positiveId($method === 'POST' ? field('id') : ($_GET['id'] ?? null));
        if ($page === 'bug-edit' && !in_array($user['role'], ['tester', 'admin'], true)) { throw new DomainException('Недостаточно прав.'); }
        $bug = $page === 'bug-view' ? visibleBug($pdo, $user, $id) : getBugCard($pdo, $user, $id);
    }
    if ($page === 'bug-view' && $bug) {
        [$comments, $history] = bugDiscussion($pdo, (int) $bug['bug_id']);
    }
    if (in_array($page, ['bug-create','bug-edit'], true)) {
        $assignees = $pdo->query('SELECT user_id, full_name FROM users ORDER BY full_name')->fetchAll();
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
    $project = $bug = null;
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
<?php define('BUGHUNTER_APP', true); ?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>BugHunter · ПР 20</title>
<style><?php journalStyles(); ?></style>
</head>
<body class="<?= journalDark() ? 'dark' : 'light' ?>">
<?php journalNav($user, $token, 20); ?>
<main class="stage">
<p class="muted">ПР 20 · Парфёнова Д. Г. · Итоговое тестирование</p>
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
    <?php if (in_array($user['role'], ['tester', 'admin'], true)): ?><div class="actions"><a class="button" href="/?page=project-create">Создать проект</a></div><?php endif; ?>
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
<?php elseif ($page === 'audit' && $user && isAdmin($user)): ?>
    <?php require __DIR__ . '/audit.php'; ?>
<?php elseif ($page === 'dashboard' && $user): ?>
    <?php require __DIR__ . '/dashboard.php'; ?>
<?php elseif ($page === 'bugs' && $user): ?>
    <?php require __DIR__ . '/bugs.php'; ?>
<?php elseif ($page === 'bug-create' && $user): ?>
    <?php require __DIR__ . '/bug_create.php'; ?>
<?php elseif ($page === 'bug-view' && $bug): ?>
    <?php require __DIR__ . '/bug_view.php'; ?>
<?php elseif ($page === 'bug-edit' && $bug): ?>
    <?php require __DIR__ . '/bug_edit.php'; ?>
<?php endif; ?>
</main>
</body>
</html>
