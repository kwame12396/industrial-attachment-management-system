<?php $pending = array_filter($placements, static fn (array $p): bool => $p['status'] === 'pending'); $others = array_filter($placements, static fn (array $p): bool => $p['status'] !== 'pending'); ?>
<h1>Placements</h1>
<h2>Match students automatically</h2>
<p>Each student is scored against each organisation: location 30, field 40 and skills 30. The system then picks the set of placements with the best total score. Confirmed placements are never changed.</p>
<?= $form->open('/placements/match', false, 'form') ?>
    <div class="form-row"><?= $form->input('start_date', 'First day (a Monday)', 'date', $nextMonday) ?><?= $form->input('weeks', 'Number of weeks', 'number', 8, '', ['min' => 1, 'max' => 52]) ?><div class="field"><button>Propose placements</button></div></div>
</form>
<?php if ($pending !== []): ?>
    <h2>Proposed, waiting for you</h2>
    <p>Nobody has been told about these yet.</p>
    <?= $form->button('/placements/confirm-all', 'Confirm all ' . count($pending), 'button', 'Confirm every proposed placement and notify everyone?') ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Student</th><th>Wants</th><th>Organisation</th><th class="number">Score</th><th></th></tr></thead>
        <tbody><?php foreach ($pending as $p): ?>
            <tr><td><a href="<?= e(url('/students/' . $p['student_id'])) ?>"><?= e($p['full_name']) ?></a></td><td><?= e($p['preferred_field']) ?>, <?= e($p['preferred_location']) ?></td><td><?= e($p['organization']) ?>, <?= e($p['location']) ?></td><td class="number"><?= e($p['match_score']) ?></td>
                <td><div class="actions"><?= $form->button("/placements/{$p['id']}/confirm", 'Confirm', 'button') ?><?= $form->button("/placements/{$p['id']}/remove", 'Remove') ?></div></td></tr>
        <?php endforeach ?></tbody>
    </table></div>
<?php endif ?>
<h2>Place one student yourself</h2>
<?php if ($unplaced === [] || $organizations === []): ?>
    <p class="muted"><?= $unplaced === [] ? 'Every active student has a placement.' : 'No approved organisation has places left.' ?></p>
<?php else: ?>
<details><summary>Choose a student and an organisation</summary>
<?= $form->open('/placements') ?>
    <div class="form-row"><?= $form->select('student_id', 'Student', $unplaced) ?><?= $form->select('organization_id', 'Organisation', $organizations) ?></div>
    <div class="form-row">
        <div class="field"><label for="manual-start">First day (a Monday)</label><input id="manual-start" type="date" name="start_date" value="<?= e($nextMonday) ?>"></div>
        <div class="field"><label for="manual-weeks">Number of weeks</label><input id="manual-weeks" type="number" name="weeks" value="8" min="1" max="52"></div>
    </div>
    <button>Place student</button>
</form></details>
<?php endif ?>
<h2>Confirmed and completed</h2>
<?php if ($others === []): ?><p class="empty">No confirmed placements yet.</p><?php else: ?>
<div class="table-wrap"><table>
    <thead><tr><th>Student</th><th>Organisation</th><th>Dates</th><th>University supervisor</th><th></th></tr></thead>
    <tbody><?php foreach ($others as $p): ?>
        <tr>
            <td><a href="<?= e(url('/students/' . $p['student_id'])) ?>"><?= e($p['full_name']) ?></a><br><span class="state state-<?= e($p['status']) ?>"><?= $p['status'] === 'completed' ? 'Completed' : 'Confirmed' ?></span></td>
            <td><?= e($p['organization']) ?></td>
            <td><?= e(show_date($p['start_date'])) ?>, <?= e($p['weeks']) ?> weeks</td>
            <td><?= $form->open("/placements/{$p['id']}/supervisor", false, 'row-form') ?><label class="hidden-text" for="sup-<?= e($p['id']) ?>">University supervisor for <?= e($p['full_name']) ?></label>
                <select id="sup-<?= e($p['id']) ?>" name="supervisor_id"><option value="">Not assigned</option><?php if ($p['university_supervisor_id'] !== null && !isset($supervisors[$p['university_supervisor_id']])): ?><option value="<?= e($p['university_supervisor_id']) ?>" selected><?= e($p['supervisor']) ?> (account locked)</option><?php endif ?><?php foreach ($supervisors as $id => $name): ?><option value="<?= e($id) ?>"<?= $id === $p['university_supervisor_id'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select>
                <button class="button-quiet">Save</button></form></td>
            <td><?php if ($p['status'] === 'confirmed'): ?><div class="actions"><?= $form->button("/placements/{$p['id']}/complete", 'Mark complete', 'button button-quiet', 'Mark this placement as complete? Logbooks will close.') ?><?= $form->button("/placements/{$p['id']}/remove", 'Remove', 'button button-danger', 'Remove this placement?') ?></div>
                <?php if ($organizations !== []): ?><details><summary>Move to another organisation</summary><p class="hint">Dates, logbooks and visits stay with the student. The new organisation can read them.</p><?= $form->open("/placements/{$p['id']}/move", false, 'row-form') ?><label class="hidden-text" for="move-<?= e($p['id']) ?>">New organisation for <?= e($p['full_name']) ?></label><select id="move-<?= e($p['id']) ?>" name="organization_id"><?php foreach ($organizations as $id => $name): ?><?php if ($id !== $p['organization_id']): ?><option value="<?= e($id) ?>"><?= e($name) ?></option><?php endif ?><?php endforeach ?></select><button class="button-quiet">Move</button></form></details><?php endif ?>
                <?php elseif ($p['status'] === 'completed'): ?><?= $form->button("/placements/{$p['id']}/reopen", 'Reopen', 'button button-quiet', 'Reopen this placement? The student can write logbooks again.') ?><?php endif ?></td>
        </tr>
    <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
