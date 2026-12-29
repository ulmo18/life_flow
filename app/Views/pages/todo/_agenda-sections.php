<?php if ($agenda['upcoming'] !== []): ?>
<section class="todo-agenda-section" aria-labelledby="todoUpcomingTitle">
    <h2 id="todoUpcomingTitle">다가오는 것 <small><?= array_sum(array_map('count', $agenda['upcoming'])) ?></small></h2>
    <?php foreach ($agenda['upcoming'] as $groupDate => $rows): ?>
        <?php $upcomingDate = new DateTimeImmutable($groupDate); ?>
        <h3><a href="/todo?date=<?= e($groupDate) ?>"><time datetime="<?= e($groupDate) ?>"><?= e($upcomingDate->format('n.j')) ?> <?= ['일','월','화','수','목','금','토'][(int) $upcomingDate->format('w')] ?></time></a></h3>
        <ul class="ui-list-surface todo-agenda-list">
            <?php foreach ($rows as $row): ?>
            <?php $somedayRow = false; require __DIR__ . '/_agenda-row.php'; ?>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php if ($agenda['someday'] !== []): ?>
<section class="todo-agenda-section" aria-labelledby="todoSomedayTitle">
    <h2 id="todoSomedayTitle">언젠가 <small><?= count($agenda['someday']) ?></small></h2>
    <ul class="ui-list-surface todo-agenda-list">
        <?php foreach ($agenda['someday'] as $row): ?>
        <?php $somedayRow = true; require __DIR__ . '/_agenda-row.php'; ?>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
