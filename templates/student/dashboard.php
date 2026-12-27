<?php if ($placement === null): ?>
    <h1>You do not have a placement yet</h1>
    <p>The coordinator matches students using their preferred location, field and skills. You will get a notification when yours is confirmed.</p>
    <p><a class="button" href="<?= e(url('/profile')) ?>">Check your profile</a></p>
<?php else: ?>
    <h1><?= e($placement['organization']) ?></h1>
    <p class="muted"><?= e($placement['location']) ?>, <?= e(show_date($placement['start_date'])) ?> to <?= e(show_date(end($plan)['end'])) ?></p>
    <?php $late = array_filter($plan, static fn (array $w): bool => in_array($w['state'], ['overdue', 'returned'], true)); ?>
    <?php if ($late !== [] && $placement['status'] === 'confirmed'): ?>
        <div class="notice notice-error"><p><?= count($late) === 1 ? 'One logbook needs' : count($late) . ' logbooks need' ?> your attention: week <?= e(implode(', ', array_column($late, 'number'))) ?>.</p></div>
    <?php endif ?>
    <?= $this->partial('_weeks', ['plan' => $plan, 'link' => true]) ?>
    <h2>Your contacts</h2>
    <dl class="facts">
        <div><dt>Organisation</dt><dd><?= e($placement['contact_email']) ?></dd><dd><?= e($placement['contact_phone']) ?></dd></div>
        <div><dt>University supervisor</dt><dd><?= e($placement['university_supervisor'] ?? 'Not assigned yet') ?></dd><dd><?= e($placement['university_supervisor_email'] ?? '') ?></dd></div>
    </dl>
    <h2>Before you finish</h2>
    <table>
        <tr><td><a href="<?= e(url('/final-report')) ?>">Final report</a></td><td><span class="state state-<?= e($report['status'] ?? 'pending') ?>"><?= e(['submitted' => 'Awaiting review', 'returned' => 'Returned, needs changes', 'reviewed' => 'Accepted'][$report['status'] ?? ''] ?? 'Not uploaded') ?></span></td></tr>
        <tr><td><a href="<?= e(url('/rate-organization')) ?>">Rate your placement</a></td><td><span class="state state-<?= $rated ? 'reviewed' : 'pending' ?>"><?= $rated ? 'Done' : 'Not done' ?></span></td></tr>
    </table>
<?php endif ?>
