<form class="todo-tree-plan-status" action="/calendar/plan-block/status" method="post" data-todo-plan-status>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="daily_plan_block_id" value="<?= (int) $block['id'] ?>">
    <select name="manual_status" class="input" aria-label="<?= e($block['title'] . ' ' . $block['timeRange']) ?> 상태" <?= !$statusSupported || !empty($item['sourceUnavailable']) || (!empty($item['isRoutine']) && !$canEdit) ? 'disabled' : '' ?>>
        <?php foreach (['pending', 'completed', 'cancelled'] as $planStatus): ?>
            <option value="<?= e($planStatus) ?>" aria-label="<?= e($planStatuses[$planStatus]) ?>" <?= $block['status'] === $planStatus ? 'selected' : '' ?>><?= e($statusSymbols[$planStatus]) ?><?= empty($compactPlanStatus) ? ' ' . e($planStatuses[$planStatus]) : '' ?></option>
        <?php endforeach; ?>
    </select>
</form>
