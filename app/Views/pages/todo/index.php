<?php require __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../components/lucide-icon.php'; ?>

<?php
$activityItems = $todo['activityItems'] ?? [];
$blockTemplates = $todo['blockTemplates'] ?? [];
$enabledTemplates = array_values(array_filter($blockTemplates, static fn(array $template): bool => !empty($template['isEnabled'])));
$disabledTemplates = array_values(array_filter($blockTemplates, static fn(array $template): bool => empty($template['isEnabled'])));
$planStatuses = ['pending' => '미정', 'in_progress' => '진행 중', 'postponed' => '연기', 'external' => '위임', 'completed' => '완료', 'cancelled' => '취소'];
$statusSymbols = ['pending' => '—', 'completed' => 'V', 'cancelled' => 'X', 'postponed' => '→', 'in_progress' => '·', 'external' => '○'];
$statusSupported = !empty($todo['todoStatusSupported']);
$isRecurringTab = ($activeTab ?? 'items') === 'recurring';
$goalFlag = '<svg class="todo-goal-flag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4m0 1c5-3 9 3 14 0v10c-5 3-9-3-14 0"/></svg>';
$renderTodoItems = static function (array $items) use ($isToday, $isFuture, $canEdit, $planStatuses, $statusSymbols, $statusSupported, $goalFlag, $csrfToken, $reminderMinuteOptions, $notificationSettings, $todo): void {
    foreach ($items as $item):
        $showTimeColumn = $item['firstStart'] !== null || $item['carryoverDate'] !== null;
        ?>
        <tr class="todo-item <?= !empty($item['isLongDuration']) ? 'is-long-duration' : '' ?>" data-todo-item="<?= e((string) $item['id']) ?>" data-sort-importance="<?= e((string) $item['importance']) ?>" data-sort-time="<?= e((string) $item['firstStart']) ?>" data-item-state="<?= e($item['todoStatus']) ?>">
            <?php if ($showTimeColumn): ?><td class="todo-agenda-time"><?php if ($item['carryoverDate'] !== null && $item['firstStart'] === null): ?><span aria-label="이전 날짜에서 이월">↪ <?= e((new DateTimeImmutable($item['carryoverDate']))->format('n.j')) ?></span><?php else: ?><?= e($item['firstTime']) ?><?php endif; ?></td><?php endif; ?>
            <td<?= $showTimeColumn ? '' : ' colspan="2"' ?>><div class="todo-agenda-item-content"><div class="todo-item-copy">
                <div class="todo-item-title">
                    <span class="todo-importance" aria-label="중요도 <?= e((string) $item['importance']) ?>"><?= e((string) $item['importance']) ?></span>
                    <?php if (!empty($item['routineId'])): ?>
                    <button type="button" class="todo-title-button" data-todo-edit-open data-is-routine="1" data-routine-id="<?= (int) $item['routineId'] ?>" data-item-id="<?= (int) $item['id'] ?>" data-title="<?= e($item['title']) ?>" data-goal-id="<?= e((string) $item['goalId']) ?>" data-importance="<?= e($item['importance']) ?>"><span class="todo-title-content"><span class="todo-title-text <?= !empty($item['isLongDuration']) ? 'duration-highlight' : '' ?>"><?= e($item['title']) ?></span><small class="todo-agenda-routine"><?= lfIcon('routine') ?>루틴</small></span></button>
                    <?php elseif (empty($item['sourceUnavailable'])): ?>
                    <button type="button" class="todo-title-button" data-todo-edit-open data-source-date="<?= $isFuture ? e($todo['date']) : '' ?>" data-can-move="<?= $isFuture ? '1' : '0' ?>" data-read-only="<?= !$isToday && !$isFuture ? '1' : '0' ?>" data-can-delete="<?= $canEdit ? '1' : '0' ?>" data-item-id="<?= e((string) $item['id']) ?>" data-title="<?= e((string) $item['title']) ?>" data-importance="<?= e((string) $item['importance']) ?>" data-goal-id="<?= $item['goalId'] === null ? '' : e((string) $item['goalId']) ?>" aria-label="<?= e($item['title']) ?><?= $item['goalId'] !== null ? ', 목표 연결됨' : '' ?> 할 일 수정"><span class="todo-title-content"><span class="todo-title-text <?= !empty($item['isLongDuration']) ? 'duration-highlight' : '' ?>"><?= e((string) $item['title']) ?></span></span></button>
                    <?php else: ?><strong class="todo-title-content"><span class="todo-title-text <?= !empty($item['isLongDuration']) ? 'duration-highlight' : '' ?>"><?= e((string) $item['title']) ?></span></strong><?php endif; ?>
                    <?php if (!empty($item['isLongDuration'])): ?><span class="sr-only">1시간 이상 계획</span><?php endif; ?>
                </div>
                <?php if ($item['goalTitle'] !== null || $item['placeName'] !== null): ?><small class="todo-agenda-meta"><?php if ($item['goalTitle'] !== null): ?><?= $goalFlag ?> <?= e($item['goalTitle']) ?><?php endif; ?><?= $item['goalTitle'] !== null && $item['placeName'] !== null ? ' · ' : '' ?><?php if ($item['placeName'] !== null): ?><?= lfIcon('location') ?> <?= e($item['placeName']) ?><?php endif; ?></small><?php endif; ?>
                <?php if (count($item['planBlocks']) > 1): ?>
                    <details class="todo-agenda-plans ui-disclosure"><summary>계획 <?= count($item['planBlocks']) ?>개</summary>
                        <ul><?php foreach ($item['planBlocks'] as $block): ?><li><span class="<?= $block['minutes'] >= 60 ? 'duration-highlight' : '' ?>"><?= e($block['timeRange'] . ' · ' . $block['title']) ?></span><?php $compactPlanStatus = true; require __DIR__ . '/_plan-status.php'; ?><small class="todo-agenda-plan-minutes"><?= (int) $block['minutes'] ?>분</small></li><?php endforeach; ?></ul>
                    </details>
                <?php endif; ?>
                <?php if (!empty($item['sourceUnavailable'])): ?><small>원본을 사용할 수 없는 계획 기록</small><?php endif; ?>
                <?php if (!empty($item['routineProgress'])): $progress = $item['routineProgress']; ?>
                    <small><?= $progress['done'] >= 60 ? '습관' : '루틴' ?> · <?= (int) $progress['round'] ?>회차<?= $progress['total'] === null ? '' : ' / ' . (int) $progress['total'] . '회' ?> · 누적 완료 <?= (int) $progress['done'] ?>일</small>
                <?php endif; ?>
            </div>
            <?php if (($isToday || $isFuture) && empty($item['isRoutine']) && empty($item['sourceUnavailable'])): ?>
                <button type="button" class="todo-agenda-grip todo-table-grip" data-todo-agenda-grip data-agenda-source="<?= e($todo['date']) ?>" aria-label="<?= e($item['title']) ?> 날짜 이동"><span aria-hidden="true">⠿</span></button>
            <?php endif; ?>
            <?php if (($canEdit || (!empty($item['isRoutine']) && $todo['date'] >= date('Y-m-d'))) && empty($item['sourceUnavailable']) && $item['firstStart'] === null && !$item['isCompleted'] && $item['todoStatus'] !== 'cancelled'): ?><a class="todo-agenda-place" aria-label="<?= e($item['title']) ?> 시간 정하기" title="시간 정하기" href="/calendar?date=<?= e($todo['date']) ?>&amp;mode=plan&amp;place_item=<?= (int) $item['id'] ?>"><span><?= lfIcon('clock') ?></span></a><?php endif; ?>
            </div></td>
            <td class="todo-status-cell"><?php if ($item['planProgress'] !== ''): ?><small class="todo-plan-progress"><?= e($item['planProgress']) ?></small><?php endif; ?><button type="button" class="todo-block-status" data-todo-block-status data-item-id="<?= e((string) $item['id']) ?>" data-status-editable="<?= $statusSupported && empty($item['sourceUnavailable']) && (empty($item['isRoutine']) || $todo['date'] === date('Y-m-d')) ? '1' : '0' ?>" data-is-routine="<?= !empty($item['isRoutine']) ? '1' : '0' ?>" data-saved-status="<?= e($item['todoStatus']) ?>" data-block-title="<?= e($item['title']) ?>" data-block-time="" aria-label="<?= e($item['title']) ?> 상태: <?= e($planStatuses[$item['todoStatus']] ?? '미정') ?>, 상태와 연결 기록 보기"><span data-todo-status-symbol aria-hidden="true"><?= e($statusSymbols[$item['todoStatus']] ?? '—') ?></span></button>
                <?php
                $linkedActuals = $item['unassignedActuals'];
                foreach ($item['planBlocks'] as $recordBlock) {
                    array_push($linkedActuals, ...$recordBlock['actuals']);
                }
                $firstActual = $linkedActuals[0] ?? null;
                $recordSummary = $firstActual === null ? '기록 보기' : $firstActual['timeRange']
                    . ($firstActual['minutes'] === null ? '' : ' · 실제 ' . $firstActual['minutes'] . '분');
                ?>
                <template data-todo-record-template data-actual-count="<?= count($linkedActuals) ?>" data-record-summary="<?= e($recordSummary) ?>">
                <?php if ($item['planBlocks'] === []): ?><p class="todo-tree-empty">배치된 계획이 없어요.</p>
                <?php else: ?><ul class="todo-tree">
                    <?php foreach ($item['planBlocks'] as $block): ?>
                    <li class="todo-tree-plan">
                        <div class="todo-tree-line">
                            <span class="<?= $block['minutes'] >= 60 ? 'duration-highlight' : '' ?>"><?= e($block['timeRange']) ?> · <?= e($block['title']) ?></span>
                            <span><?= $block['minutes'] ?>분</span>
                            <?php $compactPlanStatus = false; require __DIR__ . '/_plan-status.php'; ?>
                        </div>
                        <?php $reminderPrefix = 'todoReminder' . $block['id']; $planReminder = ['blockId' => $block['id'], 'enabled' => $block['reminderEnabled'] ?? false, 'minutesBefore' => $block['reminderMinutesBefore'] ?? 5, 'supported' => !empty($todo['planRemindersSupported']), 'timing' => $block['reminderTiming'] ?? []]; require __DIR__ . '/../../components/plan-reminder-fields.php'; ?>
                        <?php if ($block['actuals'] === []): ?><div class="todo-tree-actual todo-tree-empty">실제 기록 없음</div>
                        <?php else: ?><ul class="todo-tree-actuals">
                            <?php foreach ($block['actuals'] as $actual): ?>
                            <?php $difference = $actual['differenceMinutes']; $differenceText = $difference > 0 ? '+' . $difference : (string) $difference; $differenceLabel = (isset($actual['startDifferenceMinutes']) ? '시작 ' . sprintf('%+d', $actual['startDifferenceMinutes']) . '분, ' : '') . '소요 차이 ' . $differenceText . '분'; ?>
                            <li class="todo-tree-actual"><strong>실제</strong> <span class="todo-actual-time"><?php if ($actual['date'] !== null): ?><span title="<?= e($actual['date']) ?>"><?= e(substr($actual['date'], 5)) ?> </span><?php endif; ?><?= e($actual['timeRange']) ?><?= $actual['minutes'] !== null ? ' (' . $actual['minutes'] . '분)' : '' ?></span> <?php if ($difference !== null): ?><span class="todo-time-difference <?= $difference < 0 ? 'is-negative' : ($difference > 0 ? 'is-positive' : '') ?>" aria-label="<?= e($differenceLabel) ?>"><svg aria-hidden="true" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg> <?php if (isset($actual['startDifferenceMinutes'])): ?>시작 <?= e(sprintf('%+d', $actual['startDifferenceMinutes'])) ?>분 / <?php endif; ?>소요 <?= e($differenceText) ?>분</span><?php endif; ?><?php if ($actual['title'] !== $block['title']): ?> <span class="todo-actual-title" title="<?= e($actual['title']) ?>"><?= e($actual['title']) ?></span><?php endif; ?></li>
                            <?php endforeach; ?>
                        </ul><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul><?php endif; ?>
                <?php foreach ($item['unassignedActuals'] as $actual): ?><div class="todo-tree-actual">실제 <?= $actual['date'] !== null ? e($actual['date']) . ' ' : '' ?><?= e($actual['timeRange']) ?> (<?= $actual['minutes'] ?>분) · 계획 연결 미지정<?php if ($actual['title'] !== $item['title']): ?> · <?= e($actual['title']) ?><?php endif; ?></div><?php endforeach; ?>
                <?php if ($item['goalTitle'] !== null): ?>
                    <small><?= e(t('todo.goal', ['goal' => $item['goalTitle']])) ?></small>
                <?php endif; ?>
                </template>
            </td>
        </tr>
    <?php endforeach;
};
?>

<main class="page todo-page" data-todo-page data-message-fallback="<?= e(t('todo.invalid')) ?>">
    <?php if ($agendaMoveToast !== null): ?><span hidden data-todo-move-toast="<?= e($agendaMoveToast['message']) ?>" data-undo-token="<?= e($agendaMoveToast['token']) ?>"></span><?php endif; ?>
    <span class="todo-drop-feedback" data-todo-drop-feedback role="status" hidden></span>
    <input type="date" hidden data-todo-drop-date min="<?= e((new DateTimeImmutable($todayDate))->modify('+1 day')->format('Y-m-d')) ?>" max="9999-12-30">
    <div class="ui-menu-context todo-agenda-context">
    <?php $dailyDateContext = ['title' => t('todo.title'), 'path' => '/todo', 'date' => $todo['date'], 'prevDate' => $prevDate, 'nextDate' => $nextDate, 'todayDate' => $todayDate, 'isToday' => $isToday, 'inputId' => 'todoDate']; require __DIR__ . '/../../components/daily-date-navigation.php'; ?>

    <?php if (!empty($flashSuccess)): ?><span data-toast-message="<?= e((string) $flashSuccess) ?>" hidden></span><?php endif; ?>
    <?php if (!empty($errors['general'])): ?><span data-toast-message="<?= e((string) $errors['general']) ?>" hidden></span><?php endif; ?>

    <div class="ui-segmented-tabs todo-list-tabs" role="tablist" aria-label="목록 선택">
        <button type="button" role="tab" id="todoItemsTab" aria-selected="<?= $isRecurringTab ? 'false' : 'true' ?>" aria-controls="todoItemsPanel" <?= $isRecurringTab ? 'tabindex="-1"' : '' ?> data-todo-list-tab="items">할 일 <span><?= count($activityItems) ?></span></button>
        <button type="button" role="tab" id="todoRecurringTab" aria-selected="<?= $isRecurringTab ? 'true' : 'false' ?>" aria-controls="todoRecurringPanel" <?= !$isRecurringTab ? 'tabindex="-1"' : '' ?> data-todo-list-tab="recurring">자주 하는 일 <span><?= count($enabledTemplates) ?></span></button>
    </div>
    </div>
    <section class="todo-group" id="todoItemsPanel" role="tabpanel" aria-labelledby="todoItemsTab" data-todo-list-panel="items" <?= $isRecurringTab ? 'hidden' : '' ?>>
        <?php if ($isToday && !empty($todo['carryovers'])): ?>
        <aside class="todo-yesterday-notice" aria-labelledby="todoYesterdayTitle">
            <button type="button" class="todo-yesterday-open" data-todo-carryovers-open aria-haspopup="dialog" aria-controls="todoCarryoverSheet"><strong id="todoYesterdayTitle">어제 진행 중·연기한 할 일 <?= count($todo['carryovers']) ?>개를 확인해 보세요.</strong><span aria-hidden="true">›</span></button>
        </aside>
        <?php endif; ?>
        <header class="todo-group-heading" <?= $isToday ? 'data-todo-drop="today"' : '' ?>><h2><?= $isToday ? '오늘' : e((new DateTimeImmutable($todo['date']))->format('n월 j일')) ?> <small><?= $todo['agendaCount'] ?></small></h2><span><?= $todo['progressCount'] ?> 진행 · <?= $todo['agendaCompletedCount'] ?> 완료</span></header>
        <?php if (!$isToday): ?><a class="btn btn-ghost todo-today-shortcut" data-todo-drop="today" href="/todo?date=<?= e($todayDate) ?>">오늘</a><?php endif; ?>
        <div class="todo-sort" role="group" aria-label="할 일 정렬">
            <button type="button" data-todo-sort="time" aria-pressed="true">시간순</button>
            <button type="button" data-todo-sort="importance" aria-pressed="false">중요도순</button>
            <button type="button" data-todo-sort="type" aria-pressed="false">루틴/일정순</button>
        </div>
        <div class="todo-table-wrap ui-list-surface" <?= $isToday ? 'data-todo-drop="today"' : ($isFuture ? 'data-todo-drop="upcoming" data-drop-date="' . e($todo['date']) . '"' : '') ?>>
        <?php if ($todo['agendaItems'] === []): ?><div class="todo-group-empty ui-list-empty"><p>등록한 할 일이 없어요.</p></div>
        <?php else: ?><table class="todo-table ui-list-table"><caption class="sr-only">할 일 목록</caption><colgroup><col class="todo-agenda-time-col"><col><col class="todo-agenda-status-col"></colgroup><tbody data-todo-sort-list><?php $renderTodoItems($todo['agendaItems']); ?><tr data-todo-untimed-heading hidden><td colspan="3"><div class="todo-untimed-heading"><strong>시간 미정</strong><a href="/calendar?date=<?= e($todo['date']) ?>&amp;mode=plan&amp;place=1">시간 잡기</a></div></td></tr></tbody></table><?php endif; ?>
        </div>
        <?php require __DIR__ . '/_agenda-sections.php'; ?>
    </section>
    <section class="todo-group" id="todoRecurringPanel" role="tabpanel" aria-labelledby="todoRecurringTab" data-todo-list-panel="recurring" <?= !$isRecurringTab ? 'hidden' : '' ?>>
        <div class="todo-template-picker">
            <div class="todo-template-groups">
                <?php foreach (['사용' => $enabledTemplates, '미사용' => $disabledTemplates] as $groupName => $templates): ?>
                <section class="todo-template-group" aria-label="<?= e($groupName) ?> 자주 하는 일">
                    <?php if ($groupName === '미사용'): ?><details class="todo-template-disclosure"><summary>미사용 <span><?= count($templates) ?>개</span></summary><?php else: ?>
                    <h3>사용 <span><?= count($templates) ?>개</span></h3><?php endif; ?>
                    <div class="todo-table-wrap ui-list-surface">
                    <?php if ($templates === []): ?><p class="todo-group-empty ui-list-empty"><?= $groupName === '사용' ? '사용 중인 항목이 없어요.' : '미사용 항목이 없어요.' ?></p><?php else: ?>
                    <table class="todo-table ui-list-table"><caption class="sr-only"><?= e($groupName) ?> 자주 하는 일 목록</caption><thead><tr><th scope="col">자주 하는 일</th><th scope="col" class="todo-recurring-action-cell"><?= $groupName === '사용' ? '사용' : '' ?></th></tr></thead><tbody>
                    <?php foreach ($templates as $template): ?>
                        <tr class="todo-template-row <?= empty($template['isEnabled']) ? 'is-disabled' : '' ?>">
                            <td><div class="todo-item-title">
                            <span class="todo-importance" aria-label="중요도 <?= e((string) $template['importance']) ?>"><?= e((string) $template['importance']) ?></span>
                            <button type="button" class="todo-title-button" data-todo-recurring-edit data-template-id="<?= e((string) $template['id']) ?>" data-title="<?= e((string) $template['title']) ?>" data-importance="<?= e((string) $template['importance']) ?>" data-goal-id="<?= $template['goalId'] === null ? '' : e((string) $template['goalId']) ?>" data-duration="<?= e((string) $template['durationIndex']) ?>" data-enabled="<?= !empty($template['isEnabled']) ? '1' : '0' ?>" aria-label="<?= e((string) $template['title']) ?><?= $template['goalId'] !== null ? ', 목표 연결됨' : '' ?> 자주 하는 일 수정"><span class="todo-title-content"><span class="todo-title-text"><?= e((string) $template['title']) ?></span><?= $template['goalId'] !== null ? $goalFlag : '' ?></span></button>
                            </div></td><td class="todo-recurring-action-cell">
                            <?php if (!empty($template['isEnabled'])): ?>
                            <form method="post" action="/todo" data-todo-template-form>
                                <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                <input type="hidden" name="date" value="<?= e($todo['date']) ?>"><input type="hidden" name="plan_block_template_id" value="<?= e((string) $template['id']) ?>">
                                <button type="submit" class="todo-block-status todo-template-use" <?= !empty($template['isUsedOnDate']) ? 'disabled' : '' ?> aria-label="<?= e((string) $template['title']) ?> <?= !empty($template['isUsedOnDate']) ? '할 일에 추가됨' : '사용하기' ?>" title="<?= !empty($template['isUsedOnDate']) ? '추가됨' : '사용하기' ?>"><span aria-hidden="true"><?= !empty($template['isUsedOnDate']) ? '✓' : '+' ?></span></button>
                            </form>
                            <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody></table><?php endif; ?>
                    </div>
                    <?php if ($groupName === '미사용'): ?></details><?php endif; ?>
                </section>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

</main>

<button class="btn btn-primary daily-floating-action todo-floating-add" type="button" data-todo-create-open data-todo-add-tab="items" <?= $isRecurringTab ? 'hidden' : '' ?>>할 일 추가</button>
<button class="btn btn-primary daily-floating-action todo-floating-add" type="button" data-todo-recurring-open data-todo-add-tab="recurring" <?= !$isRecurringTab ? 'hidden' : '' ?>>자주 하는 일 추가</button>

<?php if ($isToday && !empty($todo['carryovers'])): ?>
<div class="todo-layer" data-todo-carryovers-layer hidden>
    <button type="button" class="todo-overlay" data-todo-carryovers-close aria-label="닫기"></button>
    <section class="todo-sheet todo-carryover-sheet ui-form-sheet ui-standard-sheet" id="todoCarryoverSheet" role="dialog" aria-modal="true" aria-labelledby="todoCarryoverTitle">
        <div class="todo-sheet-header ui-form-sheet-header"><strong id="todoCarryoverTitle">어제의 할 일</strong><button class="ui-close-button" type="button" data-todo-carryovers-close aria-label="닫기">×</button></div>
            <p class="form-hint">오늘 할 일 목록과 별개인 어제 기록입니다. 자동으로 추가되지 않으며, 확인 후 오늘 이어 할 항목만 등록할 수 있어요.</p>
            <ul class="todo-carryover-list">
                <?php foreach ($todo['carryovers'] as $carryover): ?>
                <li data-todo-carryover="<?= e((string) $carryover['id']) ?>">
                    <a href="/todo?date=<?= e(rawurlencode($carryover['calendar_date'])) ?>&amp;item_id=<?= e((string) $carryover['id']) ?>"><span class="todo-importance"><?= e($carryover['importance']) ?></span><strong><?= e($carryover['title']) ?></strong><span aria-hidden="true">↗</span></a>
                    <small>어제 <?= e($carryover['calendar_date']) ?> · <?= e($planStatuses[$carryover['todo_status']] ?? '') ?></small>
                    <?php if (trim((string) ($carryover['followup_note'] ?? '')) !== ''): ?><p><?= e($carryover['followup_note']) ?></p><?php else: ?><p class="form-hint">어제의 상태를 확인하고 오늘 이어 할지 선택해 주세요.</p><?php endif; ?>
                    <form method="post" action="/todo/carryover" data-todo-carryover-form>
                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                        <input type="hidden" name="source_item_id" value="<?= e((string) $carryover['id']) ?>">
                        <button class="btn btn-secondary" type="submit" aria-describedby="carryoverReason<?= e((string) $carryover['id']) ?>" <?= !empty($carryover['registered_item_id']) || empty($todo['carryoverSupported']) ? 'disabled' : '' ?>><?= !empty($carryover['registered_item_id']) ? '오늘 등록됨' : '오늘 할 일로 등록' ?></button>
                        <p class="form-hint" id="carryoverReason<?= e((string) $carryover['id']) ?>"><?php if (!empty($carryover['registered_item_id'])): ?>이미 오늘 할 일에 등록되어 있어요.<?php elseif (empty($todo['carryoverSupported'])): ?>오늘 등록 기능에 필요한 업데이트가 아직 적용되지 않았어요. 어제 기록은 확인할 수 있어요.<?php else: ?>등록하면 어제 기록을 유지하고 오늘 할 일에 추가해요.<?php endif; ?></p>
                    </form>
                </li>
                <?php endforeach; ?>
            </ul>
    </section>
</div>
<?php endif; ?>

<div class="todo-layer" data-todo-status-layer hidden>
    <button type="button" class="todo-overlay" data-todo-status-close aria-label="닫기"></button>
    <section class="todo-sheet ui-form-sheet ui-standard-sheet" role="dialog" aria-modal="true" aria-labelledby="todoStatusTitle">
        <div class="todo-sheet-header ui-form-sheet-header"><strong id="todoStatusTitle">상태와 연결 기록</strong><button type="button" class="ui-close-button" data-todo-status-close aria-label="닫기">×</button></div>
        <p class="todo-status-block-title" data-todo-status-title></p>
        <div class="todo-status-options ui-status-row" role="group" aria-label="할 일 상태 선택">
            <?php foreach ($planStatuses as $value => $label): ?>
                <button type="button" class="ui-choice-button" data-todo-status-option="<?= e($value) ?>" aria-pressed="false"><strong aria-hidden="true"><?= e($statusSymbols[$value]) ?></strong><small><?= e($label) ?></small></button>
            <?php endforeach; ?>
        </div>
        <p class="todo-status-note" data-todo-status-note>이 할 일의 상태를 변경합니다.</p>
        <section class="todo-status-followup" data-status-followup hidden>
            <label class="form-label" for="todoStatusFollowup" data-status-followup-label>다음에 할 행동</label>
            <textarea class="input" id="todoStatusFollowup" maxlength="500" rows="3" placeholder="선택 사항 · 메모 없이도 저장할 수 있어요." data-status-followup-note></textarea>
            <p class="form-hint" role="status" data-status-followup-message></p>
        </section>
        <div class="ui-form-sheet-actions" data-status-save-actions hidden><button type="button" class="btn btn-primary" data-status-save>상태 저장</button></div>
        <section class="todo-status-record" aria-labelledby="todoStatusRecordTitle"><h3 id="todoStatusRecordTitle">연결 기록</h3><div data-todo-status-record></div></section>
    </section>
</div>

<div class="todo-layer" data-todo-create-layer hidden>
    <button type="button" class="todo-overlay" data-todo-create-close aria-label="닫기"></button>
    <?php $editing = false; require __DIR__ . '/_todo-sheet.php'; ?>
</div>

<div class="todo-layer" data-todo-recurring-layer hidden>
    <button type="button" class="todo-overlay" data-todo-recurring-close aria-label="닫기"></button>
    <section class="todo-sheet ui-form-sheet ui-standard-sheet" role="dialog" aria-modal="true" aria-labelledby="todoRecurringCreateTitle">
        <div class="todo-sheet-header ui-form-sheet-header"><strong id="todoRecurringCreateTitle">자주 하는 일 추가</strong><button type="button" class="ui-close-button" data-todo-recurring-close aria-label="닫기">×</button></div>
        <form class="todo-create-form" method="post" action="/todo/recurring" data-todo-recurring-form>
            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
            <input type="hidden" name="block_template_id" data-recurring-template-id>
            <input type="hidden" name="duration_index" data-recurring-duration value="6">
            <button type="button" class="btn btn-secondary todo-recurring-enabled" data-recurring-enabled hidden></button>
            <div class="form-group"><label class="form-label" for="todoRecurringName">할 일명</label>
            <input class="input" id="todoRecurringName" name="title" type="text" maxlength="80" required></div>
            <fieldset class="calendar-activity-importance"><legend>중요도</legend>
                <?php foreach (['A', 'B', 'C', 'D'] as $importance): ?><label><input type="radio" name="importance" value="<?= e($importance) ?>" <?= $importance === 'D' ? 'checked' : '' ?>><span><?= e($importance) ?></span></label><?php endforeach; ?>
            </fieldset>
            <div class="form-group"><label class="form-label" for="todoRecurringGoal">목표 연결</label>
            <select class="input" id="todoRecurringGoal" name="goal_id"><option value="">연결하지 않음</option>
                <?php foreach (($todo['goalOptions'] ?? []) as $goal): ?><option value="<?= e((string) $goal['id']) ?>"><?= e((string) ($goal['label'] ?? $goal['title'] ?? '목표')) ?></option><?php endforeach; ?>
            </select></div>
            <div class="ui-form-sheet-actions todo-edit-actions"><button type="button" class="btn btn-ghost todo-delay-button ui-delay-button" data-recurring-delete aria-describedby="recurringDeleteHoldHelp" hidden><span>자주 하는 일 삭제</span></button><button class="btn btn-primary" type="submit" data-recurring-submit>자주 하는 일 추가</button><span class="sr-only" id="recurringDeleteHoldHelp">삭제하려면 버튼을 1.5초 이상 누르세요. 키보드는 스페이스 또는 엔터를 길게 누르세요.</span></div>
        </form>
    </section>
</div>

<div class="todo-layer" data-todo-edit-layer hidden>
    <button type="button" class="todo-overlay" data-todo-edit-close aria-label="닫기"></button>
    <?php $editing = true; require __DIR__ . '/_todo-sheet.php'; ?>
</div>

<div class="todo-layer" data-todo-layer hidden>
    <button type="button" class="todo-overlay" data-todo-close aria-label="<?= e(t('common.close')) ?>"></button>
    <section class="todo-sheet ui-form-sheet ui-standard-sheet" role="dialog" aria-modal="true" aria-labelledby="todoTimeTitle">
        <div class="todo-sheet-header ui-form-sheet-header"><strong id="todoTimeTitle"><?= e(t('todo.time_title')) ?></strong><button type="button" class="ui-close-button" data-todo-close aria-label="<?= e(t('common.close')) ?>">×</button></div>
        <p class="muted" data-todo-time-message><?= e(t('todo.time_help')) ?></p>
        <form method="post" action="/todo/complete" data-todo-time-form>
            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>"><input type="hidden" name="daily_plan_item_id" data-todo-item-id>
            <div class="todo-time-fields">
                <label for="todoStartIndex"><span><?= e(t('todo.start')) ?></span><select class="input" id="todoStartIndex" name="start_index">
                    <?php for ($index = 0; $index < 144; $index++): ?><option value="<?= $index ?>"><?= sprintf('%02d:%02d', intdiv($index, 6), ($index % 6) * 10) ?></option><?php endfor; ?>
                </select></label>
                <label for="todoEndIndex"><span><?= e(t('todo.end')) ?></span><select class="input" id="todoEndIndex" name="end_index">
                    <?php for ($index = 1; $index <= 144; $index++): ?><option value="<?= $index ?>"><?= $index === 144 ? '24:00' : sprintf('%02d:%02d', intdiv($index, 6), ($index % 6) * 10) ?></option><?php endfor; ?>
                </select></label>
            </div>
            <div class="ui-form-sheet-actions"><button type="submit" class="btn btn-primary"><?= e(t('todo.save_complete')) ?></button></div>
        </form>
    </section>
</div>

<?php if (!empty($routineEditors)): ?>
<div class="routine-local-layer" data-routine-layer hidden>
    <button type="button" class="routine-local-overlay" data-routine-close aria-label="닫기"></button>
    <?php
    $routineReturnDate = $todo['date'];
    $selectedMonth = substr($routineReturnDate, 0, 7);
    $today = $todayDate;
    $goalOptions = $routineGoalOptions;
    foreach ($routineEditors as $routine) {
        $routineId = (int) $routine['id'];
        require __DIR__ . '/../routine/_edit-sheet.php';
    }
    ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
