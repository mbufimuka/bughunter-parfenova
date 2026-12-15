<?php
declare(strict_types=1);
require_once __DIR__ . '/../ui/journal.php';
journalTheme();
require __DIR__ . '/db.php';

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr($_GET['q'], 0, 100) : '';
$error = null;
$bugs = [];
try {
    $bugs = findBugs(connectDatabase(), $search);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось прочитать базу. Проверьте настройку и выполните php init.php.';
}
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BugHunter · ПР 14</title>
    <style><?php journalStyles(); ?></style>
</head>
<body class="<?= journalDark() ? 'dark' : 'light' ?>">
<div class="bg" aria-hidden="true"><i></i><i></i><i></i></div><header class="nav"><a class="logo" href="/">bug<i>.</i>hunter<i>.</i></a><nav class="links"><a href="/">Реестр дефектов</a></nav><div class="acts"><?php journalThemeLink(); ?></div></header>
<main class="stage">
    <h1>Реестр дефектов</h1>
    <p>ПР 14 · Парфёнова Д. Г. · Проверочная выборка SQLite через PDO</p>
    <section class="card">
        <h2>Дефекты</h2>
        <form method="get" action="/">
            <label for="q">Название</label>
            <input id="q" name="q" maxlength="100" value="<?= escapeHtml($search) ?>" placeholder="Поиск по названию">
            <button type="submit">Найти</button>
        </form>
        <?php if ($error !== null): ?>
            <p class="error" role="alert"><?= escapeHtml($error) ?></p>
        <?php elseif (!$bugs): ?>
            <p>Записей не найдено.</p>
        <?php else: ?>
        <div class="scroll"><table>
            <thead><tr><th>ID</th><th>Название</th><th>Проект</th><th>Автор</th><th>Приоритет</th><th>Статус</th></tr></thead>
            <tbody>
            <?php foreach ($bugs as $bug): ?>
                <tr>
                    <td><?= (int) $bug['bug_id'] ?></td>
                    <td><?= escapeHtml($bug['title']) ?></td>
                    <td><?= escapeHtml($bug['project_name']) ?></td>
                    <td><?= escapeHtml($bug['author_name']) ?></td>
                    <td><?= escapeHtml($bug['priority']) ?></td>
                    <td class="tag"><?= escapeHtml($bug['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p><small>Найдено записей: <?= count($bugs) ?></small></p>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
