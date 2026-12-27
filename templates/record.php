<?php use App\Controllers\RecordController; use App\Services\Logbooks; $coordinator = !$isIndustrial && !$isUniversity; ?>
<h1><?= e($student['full_name']) ?></h1>
<dl class="facts">
    <div><dt>Student number</dt><dd><?= e($student['student_number']) ?></dd></div>
    <div><dt>Programme</dt><dd><?= e($student['programme']) ?>, year <?= e($student['year_of_study']) ?></dd></div>
    <div><dt>Contact</dt><dd><?= e($student['email']) ?></dd><dd><?= e($student['phone']) ?></dd></div>
    <?php if ($placement !== null): ?><div><dt>Placement</dt><dd><?= e($placement['organization']) ?></dd><dd><?= e($placement['location']) ?></dd></div><?php endif ?>
    <div><dt>Skills</dt><dd><?= e($student['skills'] !== '' ? $student['skills'] : 'None listed') ?></dd></div>
</dl>
<?php if ($coordinator): ?>
    <div class="actions"><?php if ($student['account_status'] === 'locked'): ?>
        <?= $this->partial('_status_button', ['form' => $form, 'id' => $student['account_id'], 'status' => 'active', 'label' => 'Unlock account', 'class' => 'button-quiet']) ?>
    <?php elseif ($student['account_status'] === 'pending'): ?>
        <p class="muted">This student has not confirmed their email address yet.</p>
        <?= $this->partial('_status_button', ['form' => $form, 'id' => $student['account_id'], 'status' => 'active', 'label' => 'Approve without confirming', 'class' => 'button-quiet']) ?>
    <?php else: ?>
        <?= $this->partial('_status_button', ['form' => $form, 'id' => $student['account_id'], 'status' => 'locked', 'label' => 'Lock account', 'class' => 'button-danger']) ?>
    <?php endif ?>
    <?php if ($placement === null): ?><?= $form->button("/users/{$student['account_id']}/remove", 'Remove account', 'button button-danger', 'Remove this account? Everything the student entered will be deleted.') ?><?php endif ?></div>
<?php endif ?>
<?php if ($placement === null): ?>
    <p class="empty">This student does not have a confirmed placement.</p>
<?php else: ?>
    <?= $this->partial('_weeks', ['plan' => $plan]) ?>

    <h2>Logbooks</h2>
    <?php if ($logbooks === []): ?><p class="empty">No logbooks submitted yet.</p><?php endif ?>
    <?php foreach (array_reverse($logbooks) as $l): ?>
        <article class="entry">
            <header><h3>Week <?= e($l['week_number']) ?></h3><span class="state state-<?= e($l['status']) ?>"><?= e(['submitted' => 'Awaiting review', 'returned' => 'Returned', 'reviewed' => 'Verified'][$l['status']]) ?></span><span class="muted">Submitted <?= e(show_date($l['submitted_at'])) ?></span></header>
            <p class="prose"><?= e($l['activities']) ?></p>
            <?php if ($l['challenges'] !== ''): ?><p class="prose"><strong>Challenges:</strong> <?= e($l['challenges']) ?></p><?php endif ?>
            <?php if ($l['plans'] !== ''): ?><p class="prose"><strong>Next week:</strong> <?= e($l['plans']) ?></p><?php endif ?>
            <?php if (!empty($l['supervisor_comment'])): ?><div class="reply"><p><strong><?= e($l['reviewer'] ?? 'Supervisor') ?></strong>, <?= e(show_date($l['reviewed_at'])) ?></p><p class="prose"><?= e($l['supervisor_comment']) ?></p></div><?php endif ?>
            <?php if (!$isUniversity && $l['status'] === 'submitted'): ?>
                <?= $form->open("/logbooks/{$l['id']}/review") ?>
                    <input type="hidden" name="version" value="<?= e(Logbooks::version($l)) ?>">
                    <div class="field"><label for="comment-<?= e($l['id']) ?>">Comment</label><p class="hint">Needed if you return it, optional if you verify it.</p><textarea id="comment-<?= e($l['id']) ?>" name="comment" rows="3" maxlength="2000"></textarea></div>
                    <div class="actions"><button name="action" value="verify">Verify week <?= e($l['week_number']) ?></button><button name="action" value="return" class="button-quiet">Return for changes</button></div>
                </form>
            <?php endif ?>
        </article>
    <?php endforeach ?>

    <h2>Performance report from the organisation</h2>
    <?php if ($performance !== null): ?>
        <p><strong><?= e($performance['total']) ?> out of 40</strong>, from <?= e($performance['supervisor']) ?> on <?= e(show_date($performance['submitted_at'])) ?></p>
        <dl class="facts"><?php foreach (RecordController::PERFORMANCE as $key => $label): ?><div><dt><?= e($label) ?></dt><dd><?= e($performance[$key]) ?> of 10</dd></div><?php endforeach ?></dl>
        <p class="prose"><strong>Strengths:</strong> <?= e($performance['strengths']) ?></p><p class="prose"><strong>To work on:</strong> <?= e($performance['improvements']) ?></p>
    <?php elseif ($isIndustrial): ?>
        <details<?= isset($errors['attendance']) || isset($errors['strengths']) || isset($errors['improvements']) || isset($errors['technical']) || isset($errors['communication']) || isset($errors['teamwork']) ? ' open' : '' ?>><summary>Write the performance report</summary>
        <p>You can submit this once, near the end of the placement. Score each from 1 to 10.</p>
        <?= $form->summary() ?>
        <?= $form->open("/students/{$student['id']}/performance") ?>
            <div class="form-row"><?php foreach (RecordController::PERFORMANCE as $key => $label): ?><?= $form->input($key, $label, 'number', '', '', ['min' => 1, 'max' => 10]) ?><?php endforeach ?></div>
            <?= $form->textarea('strengths', 'What the student does well') ?>
            <?= $form->textarea('improvements', 'What the student should work on') ?>
            <button data-confirm="Submit this report? It cannot be changed afterwards.">Submit performance report</button>
        </form></details>
    <?php else: ?><p class="muted">Not submitted yet.</p><?php endif ?>

    <h2>University visits</h2>
    <?php foreach ($visits as $visit): ?>
        <article class="entry"><header><h3>Visit <?= e($visit['visit_number']) ?></h3><strong><?= e($visit['total']) ?> out of 50</strong><span class="muted"><?= e($visit['supervisor']) ?>, <?= e(show_date($visit['visit_date'])) ?></span></header>
            <p class="muted">Presentation <?= e($visit['presentation']) ?> of 20, project knowledge <?= e($visit['project_knowledge']) ?> of 20, attitude <?= e($visit['attitude']) ?> of 10</p>
            <p class="prose"><?= e($visit['comments']) ?></p></article>
    <?php endforeach ?>
    <?php if ($isUniversity && count($visits) < 2): ?>
        <details<?= $errors !== [] ? ' open' : '' ?>><summary>Record a visit</summary>
        <?= $form->summary() ?>
        <?= $form->open("/students/{$student['id']}/visit") ?>
            <div class="form-row">
                <?= $form->select('visit_number', 'Visit', array_diff_key([1 => 'First visit', 2 => 'Second visit'], array_column($visits, 'id', 'visit_number'))) ?>
                <?= $form->input('visit_date', 'Date', 'date', date('Y-m-d'), '', ['max' => date('Y-m-d')]) ?>
            </div>
            <div class="form-row"><?php foreach (['presentation' => 'Presentation', 'project_knowledge' => 'Project knowledge', 'attitude' => 'Attitude'] as $key => $label): $max = RecordController::VISIT[$key]; ?><?= $form->input($key, "{$label} (of {$max})", 'number', '', '', ['min' => 0, 'max' => $max]) ?><?php endforeach ?></div>
            <?= $form->textarea('comments', 'Comments') ?>
            <button data-confirm="Record this visit? It cannot be changed afterwards.">Record visit</button>
        </form></details>
    <?php elseif ($visits === []): ?><p class="muted">No visits recorded yet.</p><?php endif ?>

    <h2>Final report</h2>
    <?php if ($report === null): ?><p class="muted">Not submitted yet.</p><?php else: ?>
        <p><a href="<?= e(url("/reports/{$report['id']}/file")) ?>"><?= e($report['original_name']) ?></a>, sent <?= e(show_date($report['submitted_at'])) ?> <span class="state state-<?= e($report['status']) ?>"><?= e(['submitted' => 'Awaiting review', 'returned' => 'Returned', 'reviewed' => 'Accepted'][$report['status']]) ?></span></p>
        <?php if (!empty($report['feedback'])): ?><div class="reply"><p class="prose"><?= e($report['feedback']) ?></p></div><?php endif ?>
        <?php if (!$isIndustrial && $report['status'] === 'submitted'): ?>
            <?= $form->open("/reports/{$report['id']}/review") ?>
                <input type="hidden" name="version" value="<?= e(hash('sha256', $report['stored_name'])) ?>">
                <?= $form->textarea('feedback', 'Feedback', '', 'Needed if you return it, optional if you accept it.') ?>
                <div class="actions"><button name="action" value="accept">Accept report</button><button name="action" value="return" class="button-quiet">Return for changes</button></div>
            </form>
        <?php endif ?>
    <?php endif ?>
<?php endif ?>
