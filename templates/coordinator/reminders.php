<h1>Send a reminder</h1>
<p>It appears in each person's notifications.</p>
<?= $form->summary() ?>
<?= $form->open('/reminders') ?>
    <?= $form->select('to', 'Send to', ['everyone' => 'Everyone', 'student' => 'Students', 'industrial_supervisor' => 'Industrial supervisors', 'university_supervisor' => 'University supervisors']) ?>
    <?= $form->input('title', 'Title') ?>
    <?= $form->textarea('message', 'Message') ?>
    <?= $form->input('due_date', 'Due date (optional)', 'date') ?>
    <button>Send reminder</button>
</form>
