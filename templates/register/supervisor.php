<h1>Join as a supervisor</h1>
<p>Your organisation needs to be registered first. The coordinator approves each supervisor, because you will be able to read students' records.</p>
<?= $form->summary() ?>
<?= $form->open('/register/supervisor') ?>
    <?= $form->select('organization_id', 'Organisation', $organizations) ?>
    <?= $form->input('full_name', 'Full name', 'text', '', '', ['autocomplete' => 'name']) ?>
    <?= $form->input('position', 'Position') ?>
    <?= $form->input('phone', 'Phone number', 'tel') ?>
    <?= $form->input('email', 'Email', 'email', '', '', ['autocomplete' => 'username']) ?>
    <?= $this->partial('register/_password', ['form' => $form]) ?>
    <button>Ask to join</button>
</form>
