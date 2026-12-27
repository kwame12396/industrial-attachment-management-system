<h1>Organisations</h1>
<?php if ($organizations === []): ?><p class="empty">No organisations have registered yet.</p><?php else: ?>
<div class="table-wrap"><table>
    <thead><tr><th>Organisation</th><th>Needs</th><th>Placed</th><th>Places and status</th></tr></thead>
    <tbody><?php foreach ($organizations as $o): ?>
        <tr>
            <td><strong><?= e($o['name']) ?></strong> <span class="state state-<?= e($o['status']) ?>"><?= e(ucfirst($o['status'])) ?></span><br><span class="muted"><?= e($o['registration_number']) ?>, <?= e($o['location']) ?><br><?= e($o['contact_email']) ?>, <?= e($o['contact_phone']) ?></span></td>
            <td><?= e($o['required_skills']) ?></td>
            <td><?= e($o['placed']) ?> of <?= e($o['capacity']) ?></td>
            <td><?= $form->open("/organizations/{$o['id']}", false, 'row-form') ?>
                <label class="hidden-text" for="cap-<?= e($o['id']) ?>">Places at <?= e($o['name']) ?></label><input id="cap-<?= e($o['id']) ?>" type="number" name="capacity" min="0" max="200" value="<?= e($o['capacity']) ?>">
                <label class="hidden-text" for="st-<?= e($o['id']) ?>">Status of <?= e($o['name']) ?></label><select id="st-<?= e($o['id']) ?>" name="status"><?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'suspended' => 'Suspended'] as $value => $label): if ($value === 'pending' && $o['status'] !== 'pending') { continue; } ?><option value="<?= e($value) ?>"<?= $value === $o['status'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
                <button class="button-quiet">Save</button></form><?php if ($o['status'] === 'pending'): ?><?= $form->button("/organizations/{$o['id']}/remove", 'Turn down', 'button button-danger', "Turn down {$o['name']}? Its registration and supervisor account will be deleted.") ?><?php endif ?></td>
        </tr>
    <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
