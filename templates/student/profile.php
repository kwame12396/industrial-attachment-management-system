<h1>Your profile</h1>
<p>These details are used to match you with an organisation.</p>
<?= $form->summary() ?>
<?= $form->open('/profile') ?>
    <?= $this->partial('student/_profile_fields', ['form' => $form, 'profile' => $profile]) ?>
    <button>Save profile</button>
</form>
