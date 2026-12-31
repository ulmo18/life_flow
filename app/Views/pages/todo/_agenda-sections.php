<section class="todo-agenda-section" aria-labelledby="todoUpcomingTitle" data-todo-drop="upcoming">
    <h2 id="todoUpcomingTitle">다가오는 것 <small><?= array_sum(array_map('count', $agenda['upcoming'])) ?></small></h2>
    <?php if ($agenda['upcoming'] === []): ?><p class="todo-agenda-drop-empty">다가오는 할 일이 없어요.</p><?php endif; ?>
    <?php foreach ($agenda['upcoming'] as $groupDate => $rows): ?>
        <?php $upcomingDate = new DateTimeImmutable($groupDate); ?>
        <h3 data-todo-drop="upcoming" data-drop-date="<?= e($groupDate) ?>"><a href="/todo?date=<?= e($groupDate) ?>"><time datetime="<?= e($groupDate) ?>"><?= e($upcomingDate->format('n.j')) ?> <?= ['일','월','화','수','목','금','토'][(int) $upcomingDate->format('w')] ?></time></a></h3>
        <ul class="ui-list-surface todo-agenda-list" data-todo-drop="upcoming" data-drop-date="<?= e($groupDate) ?>">
            <?php foreach ($rows as $row): ?>
            <?php $somedayRow = false; require __DIR__ . '/_agenda-row.php'; ?>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
</section>
<section class="todo-agenda-section" aria-labelledby="todoSomedayTitle" data-todo-drop="someday">
    <h2 id="todoSomedayTitle">언젠가 <small><?= count($agenda['someday']) ?></small></h2>
    <ul class="ui-list-surface todo-agenda-list">
        <?php if ($agenda['someday'] === []): ?><li class="todo-agenda-drop-empty">언젠가 할 일이 없어요.</li><?php endif; ?>
        <?php foreach ($agenda['someday'] as $row): ?>
        <?php $somedayRow = true; require __DIR__ . '/_agenda-row.php'; ?>
        <?php endforeach; ?>
    </ul>
</section>
