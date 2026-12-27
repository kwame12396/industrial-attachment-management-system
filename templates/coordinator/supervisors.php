<h1>Supervisors</h1>
<h2>At organisations</h2>
<?php if ($industrial === []): ?><p class="empty">No industrial supervisors yet.</p><?php else: ?>
<div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Organisation</th><th>Account</th><th></th></tr></thead>
    <tbody><?php foreach ($industrial as $s): ?>
        <tr><td><?= e($s['full_name']) ?><br><span class="muted"><?= e($s['email']) ?></span></td><td><?= e($s['organization']) ?><br><span class="muted"><?= e($s['position']) ?></span></td><td><span class="state state-<?= e($s['status']) ?>"><?= e(ucfirst($s['status'])) ?></span></td>
            <td><?php if ($s['status'] === 'pending' && $s['organization_status'] !== 'approved'): ?><a href="<?= e(url('/organizations')) ?>">Approve the organisation first</a><?php else: ?><?= $this->partial('_status_button', ['form' => $form, 'id' => $s['id'], 'status' => $s['status'] === 'active' ? 'locked' : 'active', 'label' => ['pending' => 'Approve', 'active' => 'Lock', 'locked' => 'Unlock'][$s['status']], 'class' => $s['status'] === 'active' ? 'button-danger' : 'button']) ?><?php if ($s['status'] === 'pending'): ?> <?= $form->button("/users/{$s['id']}/remove", 'Turn down', 'button button-danger', "Turn down {$s['full_name']}? Their registration will be deleted.") ?><?php endif ?><?php endif ?></td></tr>
    <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
<h2>At the university</h2>
<?php if ($university !== []): ?>
<div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Department</th><th class="number">Students</th><th>Account</th><th></th></tr></thead>
    <tbody><?php foreach ($university as $s): ?>
        <tr><td><?= e($s['full_name']) ?><br><span class="muted"><?= e($s['email']) ?></span></td><td><?= e($s['department']) ?></td><td class="number"><?= e($s['students']) ?></td><td><span class="state state-<?= e($s['status']) ?>"><?= e(ucfirst($s['status'])) ?></span></td>
            <td><?= $this->partial('_status_button', ['form' => $form, 'id' => $s['id'], 'status' => $s['status'] === 'active' ? 'locked' : 'active', 'label' => $s['status'] === 'active' ? 'Lock' : 'Unlock', 'class' => $s['status'] === 'active' ? 'button-danger' : 'button']) ?></td></tr>
    <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
<details<?= $errors ?? [] ? ' open' : '' ?>><summary>Add a university supervisor</summary>
<p>They get an email with a link to choose their own password.</p>
<?= $form->summary() ?>
<?= $form->open('/supervisors') ?>
    <div class="form-row"><?= $form->input('full_name', 'Full name') ?><?= $form->input('email', 'Email', 'email') ?><?= $form->input('employee_number', 'Employee number') ?><?= $form->input('department', 'Department') ?></div>
    <button>Add supervisor</button>
</form></details>
