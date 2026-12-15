<?php if (!defined('BUGHUNTER_APP')) { exit; } ?>
<section class="card">
<h1>Dashboard</h1>
<?php if (isAdmin($user)): ?><p><a href="/?page=audit">Результаты итогового тестирования</a></p><?php endif; ?>
<?php $summary = $stats['summary']; $all = (int) $summary['total']; ?>
<p>Всего дефектов <b><?= $all ?></b> · Закрыто <b><?= (int) $summary['closed'] ?></b>
· Доля закрытых <b><?= $all ? round(100 * $summary['closed'] / $all, 1) : 0 ?>%</b></p>
<p>Средний приоритет по шкале 1–4 · <b><?= $summary['avg_priority'] === null ? '—' : number_format((float) $summary['avg_priority'], 2, '.', '') ?></b></p>
<?php foreach (['status' => 'По статусам', 'priority' => 'По приоритетам', 'project' => 'По проектам'] as $key => $label): ?>
<h2><?= $label ?></h2>
<?php if (!$stats[$key]): ?><p>Данных пока нет.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Название</th><th>Количество</th><th>Доля</th></tr></thead><tbody>
<?php foreach ($stats[$key] as $row): $percent = $all ? 100 * (int) $row['n'] / $all : 0; ?>
<tr><td><?= h($row['label']) ?></td><td><?= (int) $row['n'] ?></td><td>
<meter min="0" max="100" value="<?= $percent ?>"><?= round($percent, 1) ?>%</meter> <?= round($percent, 1) ?>%
</td></tr><?php endforeach; ?></tbody></table></div>
<?php endif; endforeach; ?>
<p><a href="/?page=bugs">Перейти к поиску дефектов</a></p>
</section>
