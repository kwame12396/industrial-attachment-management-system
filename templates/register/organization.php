<?php use App\Domain\Options; ?>
<h1>Offer places at your organisation</h1>
<p>The attachment coordinator checks each organisation before students can be placed there.</p>
<?= $form->summary() ?>
<?= $form->open('/register/organization') ?>
    <fieldset>
        <legend>Organisation</legend>
        <?= $form->input('name', 'Organisation name') ?>
        <div class="form-row">
            <?= $form->input('registration_number', 'Company registration number') ?>
            <?= $form->select('industry', 'Industry', Options::map(Options::INDUSTRIES)) ?>
            <?= $form->select('location', 'Location', Options::map(Options::LOCATIONS)) ?>
            <?= $form->input('capacity', 'Places available', 'number', 1, '', ['min' => 1, 'max' => 200]) ?>
        </div>
        <?= $form->input('required_skills', 'Skills you need', 'text', '', 'Separate them with commas. These are used to match students.') ?>
        <?= $form->textarea('description', 'What students would work on (optional)') ?>
        <div class="form-row">
            <?= $form->input('contact_email', 'Contact email', 'email') ?>
            <?= $form->input('contact_phone', 'Contact phone', 'tel') ?>
        </div>
    </fieldset>
    <fieldset>
        <legend>First supervisor</legend>
        <?= $form->input('full_name', 'Full name') ?>
        <?= $form->input('position', 'Position') ?>
        <?= $form->input('email', 'Email for signing in', 'email', '', '', ['autocomplete' => 'username']) ?>
        <?= $this->partial('register/_password', ['form' => $form]) ?>
    </fieldset>
    <button>Register organisation</button>
</form>
