<?php if ($pages > 1): $query = $query ?? []; ?>
<nav class="pager" aria-label="Pages">
    <?php if ($page > 1): ?><a href="<?= e(url($path) . '?' . http_build_query($query + ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
    <span>Page <?= e($page) ?> of <?= e($pages) ?></span>
    <?php if ($page < $pages): ?><a href="<?= e(url($path) . '?' . http_build_query($query + ['page' => $page + 1])) ?>">Next</a><?php endif ?>
</nav>
<?php endif ?>
