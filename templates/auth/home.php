<div class="outside">
    <section class="outside-story">
        <a class="brand" href="<?= e(url('/')) ?>">Industrial Attachment System</a>
        <div>
            <h1>Every placement, week by week.</h1>
            <p>Students write their logbook, supervisors verify it, and the coordinator sees who needs help before the attachment ends.</p>
        </div>
        <ol class="weeks" aria-label="Example of an eight-week placement">
            <?php foreach (['reviewed', 'reviewed', 'reviewed', 'submitted', 'open', 'upcoming', 'upcoming', 'upcoming'] as $i => $state): ?>
                <li><span class="week week-<?= e($state) ?><?= $state === 'open' ? ' week-now' : '' ?>"><b><?= $i + 1 ?></b><?= e(['reviewed' => 'Verified', 'submitted' => 'In review', 'open' => 'This week', 'upcoming' => ''][$state]) ?></span></li>
            <?php endforeach ?>
        </ol>
    </section>
    <main class="outside-form" id="main">
        <!--notice-->
        <h2>Sign in</h2>
        <?= $form->summary() ?>
        <?= $form->open('/login') ?>
            <?= $form->input('email', 'Email', 'email', '', '', ['autocomplete' => 'username', 'required' => 'required']) ?>
            <?= $form->input('password', 'Password', 'password', '', '', ['autocomplete' => 'current-password', 'required' => 'required']) ?>
            <button>Sign in</button>
        </form>
        <ul class="links">
            <li><a href="<?= e(url('/forgot-password')) ?>">Reset a forgotten password</a></li>
            <li><a href="<?= e(url('/register/student')) ?>">Register as a student</a></li>
            <li><a href="<?= e(url('/register/organization')) ?>">Offer places at your organisation</a></li>
            <li><a href="<?= e(url('/register/supervisor')) ?>">Join a registered organisation as a supervisor</a></li>
        </ul>
    </main>
</div>
