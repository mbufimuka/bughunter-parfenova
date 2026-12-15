<?php if (!defined('BUGHUNTER_APP') || !isAdmin($user)) { exit; } ?>
<?php
$file = __DIR__ . '/test-results.json';
$cases = is_file($file) ? json_decode(file_get_contents($file), true) : [];
$cases = is_array($cases) ? $cases : [];
$passed = count(array_filter($cases, static fn(array $case): bool => $case['status'] === 'PASS'));
?>
<section class="card">
<h1>Итоговое тестирование</h1>
<p>Записанный результат автоматического прогона на временной базе.</p>
<p>Успешно <b><?= $passed ?></b> из <b><?= count($cases) ?></b></p>
<div class="scroll"><table><thead><tr><th>ID</th><th>Сценарий</th><th>Ожидалось</th><th>Получено</th><th>Статус</th></tr></thead>
<tbody><?php foreach ($cases as $case): ?><tr>
<td><?= h($case['id']) ?></td><td><?= h($case['name']) ?></td><td><?= h($case['expected']) ?></td>
<td><?= h($case['actual']) ?></td><td><?= h($case['status']) ?></td>
</tr><?php endforeach; ?></tbody></table></div>
</section>
