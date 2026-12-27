<h1>Final report</h1>
<?php if ($report !== null): ?>
    <p><a href="<?= e(url("/reports/{$report['id']}/file")) ?>"><?= e($report['original_name']) ?></a>, sent <?= e(show_date($report['submitted_at'])) ?>
        <span class="state state-<?= e($report['status']) ?>"><?= e(['submitted' => 'Awaiting review', 'returned' => 'Returned, needs changes', 'reviewed' => 'Accepted'][$report['status']]) ?></span></p>
    <?php if (!empty($report['feedback'])): ?><div class="reply"><p class="prose"><?= e($report['feedback']) ?></p></div><?php endif ?>
<?php endif ?>
<?php if (($report['status'] ?? '') !== 'reviewed'): ?>
    <?= $form->open('/final-report', true) ?>
        <?= $form->input('report', $report === null ? 'Your report' : 'Replace it with a new version', 'file', '', 'PDF, up to 10 MB.', ['accept' => 'application/pdf']) ?>
        <button><?= $report === null ? 'Submit report' : 'Submit new version' ?></button>
    </form>
<?php endif ?>
