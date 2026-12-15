<?php if (!defined('BUGHUNTER_APP')) { exit; } ?>
<h1><?= h($bug['title']) ?></h1>
<table><tbody>
<?php foreach (['bug_id' => 'ID', 'project_name' => 'Проект', 'author_name' => 'Автор',
    'assignee_name' => 'Исполнитель', 'priority' => 'Приоритет', 'status' => 'Статус',
    'created_at' => 'Дата создания'] as $key => $label): ?>
<tr><th><?= $label ?></th><td><?= h((string) ($bug[$key] ?? 'Не назначен')) ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php foreach (['description' => 'Описание', 'steps' => 'Шаги воспроизведения',
    'expected_result' => 'Ожидаемый результат', 'actual_result' => 'Фактический результат'] as $key => $label): ?>
<h2><?= $label ?></h2><p><?= nl2br(h($bug[$key] !== '' ? $bug[$key] : 'Не указано')) ?></p>
<?php endforeach; ?>
<div class="actions"><a href="/?page=bug-edit&amp;id=<?= (int) $bug['bug_id'] ?>">Изменить</a><a href="/?page=bugs">К списку дефектов</a></div>
<?php if (isAdmin($user)): ?>
<form class="inline" method="post" action="/?page=status"><?php tokenField($token); ?>
<input type="hidden" name="bug" value="<?= (int) $bug['bug_id'] ?>">
<label for="status">Статус</label><select id="status" name="status">
<?php foreach (['New','Assigned','In Progress','Fixed','Closed','Reopened'] as $status): ?>
<option<?= $status === $bug['status'] ? ' selected' : '' ?>><?= $status ?></option>
<?php endforeach; ?></select><button>Сохранить статус</button></form>
<?php endif; ?>
