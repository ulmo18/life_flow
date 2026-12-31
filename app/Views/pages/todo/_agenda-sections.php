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
<section class="todo-drag-zones" data-todo-drag-zones hidden aria-label="할 일 이동 위치">
    <div class="todo-dropzone" data-todo-drop="today"><strong>오늘</strong><span>여기에 놓기<small>놓으면 오늘로</small></span></div>
    <div class="todo-dropzone" data-todo-drop="upcoming"><strong data-todo-next-day></strong><span>여기에 놓기<small data-todo-plan-stays></small></span></div>
    <div class="todo-dropzone" data-todo-drop="someday"><strong>언젠가</strong><span>여기에 놓기<small>날짜 없이 보관해요</small></span></div>
</section>