<?php if (!defined('BUGHUNTER_APP')) { exit; } ?>
<?php if (!$projects): ?><p>Сначала <a href="/?page=project-create">создайте проект</a>.</p>
<?php else: ?>
<form class="narrow" method="post" action="/?page=<?= $editing ? 'bug-edit' : 'bug-create' ?>">
<?php tokenField($token); ?>
<?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $bug['bug_id'] ?>"><?php endif; ?>
<label for="project">Проект</label>
<select id="project" name="project" required><?php foreach ($projects as $p): ?>
<option value="<?= (int) $p['project_id'] ?>"<?= (int) ($bug['project_id'] ?? 0) === (int) $p['project_id'] ? ' selected' : '' ?>><?= h($p['name']) ?></option>
<?php endforeach; ?></select>
<label for="title">Название</label><input id="title" name="title" required maxlength="160" value="<?= h($bug['title'] ?? '') ?>">
<?php foreach (['description' => 'Описание', 'steps' => 'Шаги воспроизведения',
    'expected_result' => 'Ожидаемый результат', 'actual_result' => 'Фактический результат'] as $key => $label): ?>
<label for="<?= $key ?>"><?= $label ?></label><textarea id="<?= $key ?>" name="<?= $key ?>" required maxlength="4000" rows="3"><?= h($bug[$key] ?? '') ?></textarea>
<?php endforeach; ?>
<label for="priority">Приоритет</label><select id="priority" name="priority">
<?php foreach (['Low','Medium','High','Critical'] as $priority): ?>
<option<?= ($bug['priority'] ?? 'Medium') === $priority ? ' selected' : '' ?>><?= $priority ?></option>
<?php endforeach; ?></select>
<label for="assignee">Исполнитель</label><select id="assignee" name="assignee">
<option value="">Не назначен</option>
<?php foreach ($assignees as $a): ?><option value="<?= (int) $a['user_id'] ?>"<?= (int) ($bug['assignee_id'] ?? 0) === (int) $a['user_id'] ? ' selected' : '' ?>><?= h($a['full_name']) ?></option><?php endforeach; ?>
</select>
<div class="actions"><button>Сохранить</button><a href="/?page=bugs">Отмена</a></div>
</form>
<?php endif; ?>
