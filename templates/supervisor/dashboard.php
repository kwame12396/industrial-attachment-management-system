<h1>Your students</h1>
<?php if ($students === []): ?>
    <p class="empty"><?= $industrial ? 'No students have been placed with your organisation yet.' : 'The coordinator has not assigned any students to you yet.' ?></p>
<?php else: ?>
<div class="table-wrap"><table>
    <thead><tr><th>Student</th><th>Logbook by week</th><th><?= $industrial ? 'To review' : 'Visits done' ?></th><?php if ($industrial): ?><th>Performance report</th><?php endif ?></tr></thead>
    <tbody>
    <?php foreach ($students as $s): ?>
        <tr>
            <td><a href="<?= e(url('/students/' . $s['id'])) ?>"><strong><?= e($s['full_name']) ?></strong></a><br><span class="muted"><?= e($industrial ? $s['programme'] : $s['organization']) ?></span></td>
            <td><?= $this->partial('_weeks', ['plan' => $s['plan'], 'small' => true]) ?></td>
            <td><?= $industrial ? ((int) $s['waiting'] > 0 ? '<span class="state state-overdue">' . e($s['waiting']) . ' waiting</span>' : 'None') : e($s['visits']) . ' of 2' ?></td>
            <?php if ($industrial): ?><td><?= (int) $s['performance'] > 0 ? 'Submitted' : 'Not yet' ?></td><?php endif ?>
        </tr>
    <?php endforeach ?>
    </tbody>
</table></div>
<?php endif ?>
