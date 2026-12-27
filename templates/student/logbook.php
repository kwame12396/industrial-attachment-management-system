<p><a href="<?= e(url('/dashboard')) ?>">Back to your attachment</a></p>
<h1>Week <?= e($week['number']) ?> logbook</h1>
<p class="muted"><?= e(show_date($week['start'])) ?> to <?= e(show_date($week['end'])) ?> <span class="state state-<?= e($week['state']) ?>"><?= e($week['label']) ?></span></p>
<?php if (!empty($entry['supervisor_comment'])): ?>
    <div class="reply"><p><strong><?= e($entry['reviewer'] ?? 'Your supervisor') ?></strong>, <?= e(show_date($entry['reviewed_at'])) ?></p><p class="prose"><?= e($entry['supervisor_comment']) ?></p></div>
<?php endif ?>
<?php if ($locked): ?>
    <?php foreach (['activities' => 'What you worked on', 'challenges' => 'Challenges', 'plans' => 'Plans for next week'] as $key => $label): ?>
        <h3><?= e($label) ?></h3><p class="prose"><?= e($entry[$key] !== '' ? $entry[$key] : 'Nothing recorded.') ?></p>
    <?php endforeach ?>
<?php else: ?>
    <?= $form->summary() ?>
    <div data-guard>
    <?= $form->open('/logbook/' . $week['number']) ?>
        <?= $form->textarea('activities', 'What you worked on', $entry['activities'] ?? '', 'List the tasks you did, and what you learned from them.', 8) ?>
        <?= $form->textarea('challenges', 'Challenges (optional)', $entry['challenges'] ?? '', '', 4) ?>
        <?= $form->textarea('plans', 'Plans for next week (optional)', $entry['plans'] ?? '', '', 4) ?>
        <div class="actions"><button name="action" value="submit">Submit to supervisor</button><?php if (($entry['status'] ?? '') !== 'submitted'): ?><button name="action" value="draft" class="button-quiet"><?= ($entry['status'] ?? '') === 'returned' ? 'Save without submitting' : 'Save draft' ?></button><?php endif ?></div>
    </form>
    </div>
<?php endif ?>
