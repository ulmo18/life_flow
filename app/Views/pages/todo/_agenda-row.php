<?php
$canMoveRow = !$row['is_routine'] && ($somedayRow || $row['calendar_date'] > $todayDate);
$hasTime = !$somedayRow && $row['time'] !== '';
?>
<li class="todo-agenda-row">
    <button type="button" class="todo-agenda-row-open todo-title-button<?= $hasTime ? ' has-time' : '' ?>" data-todo-edit-open
        data-item-id="<?= (int) $row['id'] ?>" data-title="<?= e($row['title']) ?>"
        data-importance="<?= e($row['importance']) ?>" data-goal-id="<?= e((string) $row['goal_id']) ?>"
        data-is-routine="<?= $row['is_routine'] ? '1' : '0' ?>" data-todo-state="<?= e($row['todo_status']) ?>"
        data-source-date="<?= e($row['calendar_date']) ?>" data-someday="<?= $somedayRow ? '1' : '0' ?>"
        data-can-move="<?= $canMoveRow ? '1' : '0' ?>" data-read-only="<?= $row['is_routine'] || (!$somedayRow && $row['calendar_date'] < $todayDate) ? '1' : '0' ?>">
        <?php if ($hasTime): ?><span class="todo-agenda-time"><?= e($row['time']) ?></span><?php endif; ?>
        <span class="todo-item-copy"><span class="todo-title-text"><?= e($row['title']) ?></span><?php if ($row['place_name'] !== null): ?><small class="todo-agenda-meta"><?= e($row['place_name']) ?></small><?php endif; ?></span>
    </button>
    <?php if ($canMoveRow): ?><button type="button" class="todo-agenda-grip" data-todo-agenda-grip aria-label="<?= e($row['title']) ?> 날짜 이동"><span aria-hidden="true">⠿</span></button><?php endif; ?>
</li>
