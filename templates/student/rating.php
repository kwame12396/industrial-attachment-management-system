<h1>Rate <?= e($placement['organization']) ?></h1>
<p>Only the coordinator sees this. It helps decide where to send students next year. Score each from 1 (poor) to 10 (excellent).</p>
<?= $form->summary() ?>
<?= $form->open('/rate-organization') ?>
    <div class="form-row">
        <?php foreach (App\Controllers\StudentController::RATINGS as $key => $label): ?>
            <?= $form->input($key, $label, 'number', $rating[$key] ?? '', '', ['min' => 1, 'max' => 10]) ?>
        <?php endforeach ?>
    </div>
    <?= $form->select('would_recommend', 'Would you recommend this organisation?', ['1' => 'Yes', '0' => 'No'], $rating['would_recommend'] ?? '') ?>
    <?= $form->textarea('comments', 'Comments (optional)', $rating['comments'] ?? '') ?>
    <button>Save rating</button>
</form>
