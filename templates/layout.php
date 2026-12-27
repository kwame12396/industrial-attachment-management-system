<?php
/** @var string $content @var string $title @var App\Domain\User|null $user @var array{type:string,message:string}|null $flash @var int $unread @var App\Core\Form $form */
use App\Domain\Role;

$menus = [
    Role::COORDINATOR => ['/dashboard' => 'Overview', '/students' => 'Students', '/placements' => 'Placements', '/organizations' => 'Organisations', '/supervisors' => 'Supervisors', '/reminders' => 'Reminders', '/insights' => 'Ratings', '/activity' => 'Activity log'],
    Role::STUDENT => ['/dashboard' => 'Your attachment', '/final-report' => 'Final report', '/rate-organization' => 'Rate your placement', '/profile' => 'Profile'],
    Role::INDUSTRIAL => ['/dashboard' => 'Your students'],
    Role::UNIVERSITY => ['/dashboard' => 'Your students'],
];
$here = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$bare = $bare ?? false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | Attachment System</title>
    <link rel="icon" href="<?= e(url('/assets/icon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>">
    <script src="<?= e(url('/assets/app.js')) ?>" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<?php $notice = $flash === null ? '' : '<div class="notice notice-' . e($flash['type']) . '" role="status"><p>' . e($flash['message']) . '</p></div>'; ?>
<?php if ($user === null): ?>
    <?php if (str_contains($content, 'class="outside"')): ?>
        <?= str_replace('<!--notice-->', $notice, $content) ?>
    <?php else: ?>
        <main class="narrow" id="main">
            <a class="brand" href="<?= e(url('/')) ?>">Industrial Attachment System</a>
            <?= $notice . $content ?>
        </main>
    <?php endif ?>
<?php else: ?>
    <div class="frame">
        <header class="side">
            <a class="brand" href="<?= e(url('/dashboard')) ?>">Industrial Attachment System</a>
            <button class="menu-button" type="button" data-menu aria-expanded="false">Menu</button>
            <nav aria-label="Main">
                <?php foreach (($menus[$user->role] ?? []) + ['/notifications' => 'Notifications', '/account' => 'Account'] as $path => $label): ?>
                    <a href="<?= e(url($path)) ?>"<?= $here === url($path) ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if ($path === '/notifications' && $unread > 0): ?> <span class="count"><?= e($unread) ?><span class="hidden-text"> unread</span></span><?php endif ?></a>
                <?php endforeach ?>
            </nav>
            <div class="who"><?= e($user->name) ?><span><?= e(Role::LABELS[$user->role]) ?></span><?= $form->button('/logout', 'Sign out') ?></div>
        </header>
        <main id="main"><?= $notice . $content ?></main>
    </div>
<?php endif ?>
</body>
</html>
