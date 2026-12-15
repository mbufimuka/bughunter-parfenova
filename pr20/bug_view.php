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
<div class="actions">
<?php if (canManageBug($user, $bug) && $user['role'] !== 'customer'): ?>
<a class="button" href="/?page=bug-edit&amp;id=<?= (int) $bug['bug_id'] ?>">Изменить</a>
<?php endif; ?><a href="/?page=bugs">К списку дефектов</a></div>
<?php $next = allowedStatuses($bug['status'], $user['role']); if ($user['role'] === 'developer' && (int) ($bug['assignee_id'] ?? 0) !== (int) $user['user_id']) { $next = []; } ?>
<?php if ($next): ?>
<h2>Изменение статуса</h2>
<form class="inline" method="post" action="/?page=status"><?php tokenField($token); ?>
<input type="hidden" name="bug" value="<?= (int) $bug['bug_id'] ?>">
<label for="status">Новый статус</label><select id="status" name="status">
<?php foreach ($next as $status): ?><option><?= h($status) ?></option><?php endforeach; ?>
</select><button>Сохранить статус</button></form>
<?php endif; ?>
<h2>Комментарии</h2>
<?php foreach ($comments as $comment): ?>
<p><b><?= h($comment['full_name']) ?></b> · <?= h($comment['created_at']) ?><br><?= nl2br(h($comment['body'])) ?></p>
<?php endforeach; ?>
<?php if (!$comments): ?><p>Комментариев пока нет.</p><?php endif; ?>
<form class="narrow" method="post" action="/?page=comment"><?php tokenField($token); ?>
<input type="hidden" name="bug" value="<?= (int) $bug['bug_id'] ?>">
<label for="comment">Новый комментарий</label><textarea id="comment" name="comment" required maxlength="4000" rows="3"></textarea>
<div class="actions"><button>Добавить комментарий</button></div></form>
<h2>История статусов</h2>
<?php if (!$history): ?><p>Изменений статуса пока нет.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Дата</th><th>Автор</th><th>Было</th><th>Стало</th></tr></thead>
<tbody><?php foreach ($history as $entry): ?><tr><td><?= h($entry['created_at']) ?></td>
<td><?= h($entry['full_name']) ?></td><td><?= h($entry['old_status']) ?></td><td><?= h($entry['new_status']) ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
