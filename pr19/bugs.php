<?php if (!defined('BUGHUNTER_APP')) { exit; } ?>
<section class="card">
<h1>Поиск дефектов</h1>
<form method="get" action="/">
<input type="hidden" name="page" value="bugs">
<label for="q">Название, описание или шаги</label>
<input id="q" name="q" maxlength="200" value="<?= h($filters['q'] ?? '') ?>">
<label for="project">Проект</label><select id="project" name="project">
<option value="">Все проекты</option>
<?php foreach ($projects as $p): ?><option value="<?= (int) $p['project_id'] ?>"<?= ($filters['project'] ?? '') === (string) $p['project_id'] ? ' selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?>
</select>
<?php foreach (['status' => ['Статус',['New','Review','Confirmed','Rejected','In Progress','Fixed','Closed']],
    'priority' => ['Приоритет',['Low','Medium','High','Critical']], 'sort' => ['Сортировка',['date','priority','status']],
    'dir' => ['Порядок',['desc','asc']]] as $key => [$label,$options]): ?>
<label for="<?= $key ?>"><?= $label ?></label><select id="<?= $key ?>" name="<?= $key ?>">
<?php if (in_array($key, ['status','priority'], true)): ?><option value="">Все</option><?php endif; ?>
<?php foreach ($options as $option): ?><option value="<?= h($option) ?>"<?= ($filters[$key] ?? '') === $option ? ' selected' : '' ?>><?= h($option) ?></option><?php endforeach; ?>
</select><?php endforeach; ?>
<div class="actions"><button>Найти</button><a href="/?page=bugs">Сбросить</a></div>
</form>
<?php if ($filters): ?>
<p>Найдено записей: <?= $total ?></p>
<?php if (!$bugs): ?><p>Дефектов не найдено.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>ID</th><th>Название</th><th>Проект</th><th>Автор</th><th>Приоритет</th><th>Статус</th></tr></thead>
<tbody><?php foreach ($bugs as $item): ?><tr>
<td><?= (int) $item['bug_id'] ?></td><td><a href="/?page=bug-view&amp;id=<?= (int) $item['bug_id'] ?>"><?= h($item['title']) ?></a></td>
<td><?= h($item['project_name']) ?></td><td><?= h($item['author_name']) ?></td>
<td><?= h($item['priority']) ?></td><td><?= h($item['status']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<nav aria-label="Страницы" class="actions">
<?php foreach ([max(1,$currentPage-1) => 'Назад', min($pagesCount,$currentPage+1) => 'Далее'] as $number => $label): ?>
<?php $query = $filters; $query['page'] = 'bugs'; $query['p'] = (string) $number; ?>
<?php if ($number !== $currentPage): ?><a href="/?<?= h(http_build_query($query)) ?>"><?= $label ?></a><?php endif; ?>
<?php endforeach; ?>
<span>Страница <?= $currentPage ?> из <?= $pagesCount ?></span>
</nav><?php endif; endif; ?>
</section>
