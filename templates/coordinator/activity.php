<h1>Activity log</h1>
<div class="table-wrap"><table>
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>Address</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr><td><?= e(show_date($r['created_at'], 'j M Y, H:i')) ?></td><td><?= e($r['email'] ?? 'Not signed in') ?></td><td><?= e(ucfirst(str_replace('_', ' ', (string) $r['action']))) ?></td><td><?= e($r['details']) ?></td><td><?= e($r['ip_address']) ?></td></tr><?php endforeach ?></tbody>
</table></div>
<?= $this->partial('_pager', ['path' => '/activity', 'page' => $page, 'pages' => $pages]) ?>
