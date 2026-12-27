<?php /** @var list<array{number:int,start:string,end:string,state:string,label:string}> $plan */ $today = date('Y-m-d'); ?>
<?php if ($small ?? false): ?>
    <div class="weeks-small" role="img" aria-label="<?= e(implode(', ', array_map(static fn (array $w): string => "week {$w['number']} " . strtolower($w['label']), $plan))) ?>">
        <?php foreach ($plan as $w): ?><span class="tab week-<?= e($w['state']) ?> week" title="<?= e("Week {$w['number']}: {$w['label']}") ?>"></span><?php endforeach ?>
    </div>
<?php else: ?>
    <ol class="weeks">
        <?php foreach ($plan as $w):
            $now = $today >= $w['start'] && $today <= date('Y-m-d', (int) strtotime($w['start'] . ' +6 days'));
            $tag = ($link ?? false) && !in_array($w['state'], ['upcoming', 'closed'], true) ? 'a' : 'span'; ?>
            <li><<?= $tag ?> class="week week-<?= e($w['state']) ?><?= $now ? ' week-now' : '' ?>"<?= $tag === 'a' ? ' href="' . e(url('/logbook/' . $w['number'])) . '"' : '' ?>><b><span class="hidden-text">Week </span><?= e($w['number']) ?></b><?= e($w['label']) ?><span><?= e(show_date($w['start'], 'j M')) ?></span></<?= $tag ?>></li>
        <?php endforeach ?>
    </ol>
<?php endif ?>
