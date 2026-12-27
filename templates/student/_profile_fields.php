<?php use App\Domain\Options; $p = $profile ?? []; ?>
<div class="form-row">
    <?= $form->select('programme', 'Programme', Options::map(Options::PROGRAMMES), $p['programme'] ?? '') ?>
    <?= $form->select('year_of_study', 'Year of study', [1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6'], $p['year_of_study'] ?? '') ?>
</div>
<?= $form->input('phone', 'Phone number', 'tel', $p['phone'] ?? '', '', ['autocomplete' => 'tel']) ?>
<div class="form-row">
    <?= $form->select('preferred_location', 'Where you would like to work', Options::map(Options::LOCATIONS), $p['preferred_location'] ?? '') ?>
    <?= $form->select('preferred_field', 'Kind of work you want', Options::map(Options::FIELDS), $p['preferred_field'] ?? '') ?>
</div>
<?= $form->input('skills', 'Your skills', 'text', $p['skills'] ?? '', 'Separate them with commas, such as: Python, SQL, JavaScript. These are used to match you.') ?>
