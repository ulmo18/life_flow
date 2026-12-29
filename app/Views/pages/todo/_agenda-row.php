<?php $canMoveRow = !$row['is_routine'] && ($somedayRow || $row['calendar_date'] > $todayDate); ?>
<li class="todo-agenda-row">
    <button type="button" class="todo-agenda-row-open" data-todo-edit-open
        data-item-id="<?= (int) $row['id'] ?>" data-title="<?= e($row['title']) ?>"
        data-importance="<?= e($row['importance']) ?>" data-goal-id="<?= e((string) $row['goal_id']) ?>"
        data-source-date="<?= e($row['calendar_date']) ?>" data-someday="<?= $somedayRow ? '1' : '0' ?>"
        data-can-move="<?= $canMoveRow ? '1' : '0' ?>" data-read-only="<?= $row['is_routine'] || (!$somedayRow && $row['calendar_date'] < $todayDate) ? '1' : '0' ?>">
        <span class="todo-agenda-time"><?= e($row['time']) ?></span>
        <span><strong><?= e($row['title']) ?></strong><?php if ($row['place_name'] !== null): ?><small><?= e($row['place_name']) ?></small><?php endif; ?></span>
        <?php if ($somedayRow): ?><small>날짜 없음</small><?php else: ?>
            <span class="todo-agenda-symbol" aria-label="<?= e($planStatuses[$row['todo_status']] ?? '미정') ?>"><?= e($statusSymbols[$row['todo_status']] ?? '—') ?></span>
        <?php endif; ?>
    </button>
    <?php if ($canMoveRow): ?><button type="button" class="todo-agenda-grip" data-todo-agenda-grip aria-label="<?= e($row['title']) ?> 오늘로 이동" title="오늘로 이동"><span aria-hidden="true">⠿</span></button><?php endif; ?>
</li>
