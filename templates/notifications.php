<h1>Notifications</h1>
<?php if ($notifications === []): ?>
    <p class="empty">Nothing yet. Placements, reviews and reminders will show up here.</p>
<?php else: ?>
    <?php if ($unread > 0): ?><p><?= $form->button('/notifications/read', 'Mark all as read') ?></p><?php endif ?>
    <?php foreach ($notifications as $n): ?>
        <article class="entry">
            <header><h3><?= e($n['title']) ?></h3><?php if ($n['read_at'] === null): ?><span class="state state-submitted">New</span><?php endif ?><span class="muted"><?= e(show_date($n['created_at'], 'j M Y, H:i')) ?></span></header>
            <p class="prose"><?= e($n['message']) ?></p>
            <?php if ($n['due_date'] !== null): ?><p><strong>Due <?= e(show_date($n['due_date'])) ?></strong></p><?php endif ?>
            <?php if ($n['link'] !== null): ?><p><a href="<?= e(url($n['link'])) ?>">Open</a></p><?php endif ?>
        </article>
    <?php endforeach ?>
<?php endif ?>
