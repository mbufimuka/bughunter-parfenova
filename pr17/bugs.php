<?php if (!defined('BUGHUNTER_APP')) { exit; } ?>
<section>
<h1><?= isAdmin($user) ? 'Все дефекты' : 'Мои дефекты' ?></h1>
<p><a href="/?page=bug-create">Создать дефект</a></p>
<?php if (!$bugs): ?><p>Дефектов пока нет.</p><?php else: ?>
<div class="scroll"><table>
<thead><tr><th>ID</th><th>Название</th><th>Проект</th><th>Автор</th><th>Приоритет</th><th>Статус</th></tr></thead>
<tbody><?php foreach ($bugs as $item): ?><tr>
<td><?= (int) $item['bug_id'] ?></td>
<td><a href="/?page=bug-view&amp;id=<?= (int) $item['bug_id'] ?>"><?= h($item['title']) ?></a></td>
<td><?= h($item['project_name']) ?></td><td><?= h($item['author_name']) ?></td>
<td><?= h($item['priority']) ?></td><td><?= h($item['status']) ?></td>
</tr><?php endforeach; ?></tbody></table></div>
<p>Найдено записей: <?= count($bugs) ?></p>
<?php endif; ?>
</section>
