<h1>Register as a student</h1>
<?= $form->summary() ?>
<?= $form->open('/register/student') ?>
    <?= $form->input('full_name', 'Full name', 'text', '', '', ['autocomplete' => 'name']) ?>
    <?= $form->input('student_number', 'Student number', 'text', '', 'Nine digits, or a code such as CS20210001.') ?>
    <?= $this->partial('student/_profile_fields', ['form' => $form]) ?>
    <?= $form->input('email', 'Email', 'email', '', '', ['autocomplete' => 'username']) ?>
    <?= $this->partial('register/_password', ['form' => $form]) ?>
    <button>Create account</button>
</form>
