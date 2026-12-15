<?php
declare(strict_types=1);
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
    <style>
        *{box-sizing:border-box}body{margin:0;font:16px Arial,sans-serif;color:#23384a;background:#edf5fc}
        header{background:#123d64;color:white;padding:22px max(5%,calc((100% - 1100px)/2))}
        header strong{font-size:23px}main{max-width:1100px;margin:32px auto;padding:0 20px}
        h1{color:#174c78;margin-bottom:8px}p{line-height:1.55}.card{background:white;border:1px solid #c9ddec;border-radius:10px;padding:22px;margin-top:22px}
        form{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0}input,button{font:inherit;padding:10px 14px;border:1px solid #a7c3d9;border-radius:6px}
        button{background:#1767a6;color:white;cursor:pointer}.scroll{overflow-x:auto}table{border-collapse:collapse;width:100%;text-align:left}
        th,td{padding:12px;border-bottom:1px solid #d5e4ef}th{background:#e2f0fb}.tag{color:#145487;font-weight:bold}
        .error{color:#8f2424;background:#fff0f0;padding:12px;border-radius:6px}small{color:#526d83}
    </style>
</head>
<body>
<header><strong>BugHunter</strong> · База данных</header>
<main>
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
