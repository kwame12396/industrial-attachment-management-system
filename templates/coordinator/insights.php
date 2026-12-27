<h1>Organisation ratings</h1>
<?php if ($ratings === []): ?><p class="empty">No ratings yet. Students can rate their placement once it is confirmed.</p><?php else: ?>
<p>Average scores out of 10, best first. Treat scores from only one or two students with care.</p>
<div class="table-wrap"><table>
    <thead><tr><th>Organisation</th><th class="number">Overall</th><th class="number">Guidance</th><th class="number">Environment</th><th class="number">Learning</th><th class="number">Support</th><th class="number">Would recommend</th><th class="number">Ratings</th></tr></thead>
    <tbody><?php foreach ($ratings as $r): ?><tr><td><?= e($r['name']) ?><br><span class="muted"><?= e($r['location']) ?></span></td><?php foreach (['overall', 'mentorship', 'environment', 'learning', 'support'] as $key): ?><td class="number"><?= e(number_format((float) $r[$key], 1)) ?></td><?php endforeach ?><td class="number"><?= e(round((float) $r['recommend'])) ?>%</td><td class="number"><?= e($r['total']) ?></td></tr><?php endforeach ?></tbody>
</table></div>
<?php if ($comments !== []): ?><h2>Recent comments</h2><?php foreach ($comments as $c): ?><article class="entry"><header><h3><?= e($c['name']) ?></h3><span class="muted"><?= e(show_date($c['submitted_at'])) ?></span></header><p class="prose"><?= e($c['comments']) ?></p></article><?php endforeach ?><?php endif ?>
<?php endif ?>
