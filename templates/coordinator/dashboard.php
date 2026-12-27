<h1>Overview</h1>
<ul class="tasks">
    <?php foreach ($tasks as $task): ?><li><a href="<?= e(url($task['link'])) ?>"<?= $task['count'] === 0 ? ' class="none"' : '' ?>><b><?= e($task['count']) ?></b><?= e($task['label']) ?></a></li><?php endforeach ?>
</ul>
<h2>Students on attachment</h2>
<?php if ($placed === []): ?>
    <p class="empty">Nobody is on attachment yet. <a href="<?= e(url('/placements')) ?>">Match students to organisations</a> to get started.</p>
<?php else: ?>
<p>Students with the most overdue logbooks are listed first.<?php if ($placedTotal > count($placed)): ?> Showing <?= count($placed) ?> of <?= e($placedTotal) ?>. <a href="<?= e(url('/students?show=placed')) ?>">See everyone</a>.<?php endif ?></p>
<div class="table-wrap"><table>
    <thead><tr><th>Student</th><th>Organisation</th><th>Logbook by week</th><th class="number">Overdue</th></tr></thead>
    <tbody><?php foreach ($placed as $s): ?>
        <tr><td><a href="<?= e(url('/students/' . $s['id'])) ?>"><?= e($s['full_name']) ?></a></td><td><?= e($s['organization']) ?></td><td><?= $this->partial('_weeks', ['plan' => $s['plan'], 'small' => true]) ?></td><td class="number"><?= e($s['overdue']) ?></td></tr>
    <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
