<h1>Students</h1>
<form class="filters" method="get" action="<?= e(url('/students')) ?>">
    <div class="field"><label for="q">Name or student number</label><input id="q" name="q" type="search" value="<?= e($search) ?>"></div>
    <div class="field"><label for="show">Show</label><select id="show" name="show"><?php foreach (['' => 'All students', 'unplaced' => 'Without a placement', 'placed' => 'On attachment', 'completed' => 'Completed', 'reports' => 'Final report to review'] as $value => $label): ?><option value="<?= e($value) ?>"<?= $value === $show ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
    <button>Search</button>
    <a class="button button-quiet" href="<?= e(url('/students/export')) ?>">Download results (CSV)</a>
</form>
<p class="muted"><?= e($total) ?> <?= $total === 1 ? 'student' : 'students' ?></p>
<?php if ($students !== []): ?>
<div class="table-wrap"><table>
    <thead><tr><th>Student</th><th>Programme</th><th>Placement</th><th>Final report</th></tr></thead>
    <tbody><?php foreach ($students as $s): ?>
        <tr>
            <td><a href="<?= e(url('/students/' . $s['id'])) ?>"><?= e($s['full_name']) ?></a><br><span class="muted"><?= e($s['student_number']) ?></span><?php if ($s['account'] === 'locked'): ?> <span class="state state-locked">Locked</span><?php endif ?></td>
            <td><?= e($s['programme']) ?>, year <?= e($s['year_of_study']) ?></td>
            <td><?= e($s['organization'] ?? 'None') ?><?php if ($s['status'] !== null): ?> <span class="state state-<?= e($s['status']) ?>"><?= e(['pending' => 'Proposed', 'confirmed' => 'Confirmed', 'completed' => 'Completed'][$s['status']]) ?></span><?php endif ?></td>
            <td><?= e(['submitted' => 'To review', 'returned' => 'Returned', 'reviewed' => 'Accepted'][$s['report'] ?? ''] ?? 'Not submitted') ?></td>
        </tr>
    <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
<?= $this->partial('_pager', ['path' => '/students', 'page' => $page, 'pages' => $pages, 'query' => ['q' => $search, 'show' => $show]]) ?>
