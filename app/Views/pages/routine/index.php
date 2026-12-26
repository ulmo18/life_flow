<?php require __DIR__ . '/../../layouts/header.php'; ?>

<?php
$today = date('Y-m-d');
?>

<main class="page routine-page">
    <h1 class="sr-only">루틴</h1>

    <?php if (!empty($flashSuccess)): ?>
        <span data-toast-message="<?= e((string) $flashSuccess) ?>" data-toast-variant="<?= e((string) ($flashVariant ?? '')) ?>" hidden></span>
    <?php endif; ?>

    <?php if (!empty($errors['general'])): ?>
        <div class="msg msg-error"><?= e((string) $errors['general']) ?></div>
    <?php endif; ?>

<dialog id="historyMonthDialog" class="lf-date-dialog ui-month-dialog" aria-labelledby="historyMonthTitle">
                <header class="lf-date-header"><strong id="historyMonthTitle">연·월 선택</strong><button type="button" class="lf-date-close" data-history-month-close aria-label="닫기">×</button></header>
                <div class="lf-date-body">
                    <div class="lf-date-navigation"><button type="button" data-history-year-prev aria-label="이전 연도">‹</button><strong data-history-year></strong><button type="button" data-history-year-next aria-label="다음 연도">›</button></div>
                    <div class="lf-date-grid ui-month-grid" data-history-month-grid></div>
                </div>
            </dialog>

    <section class="routine-list-section" aria-label="루틴 목록">
        <?php if (empty($routines)): ?>
            <div class="ui-list-surface ui-empty-state">
                <strong>이달에 표시할 루틴이 없습니다.</strong>
            </div>
        <?php else: ?>
            <ul class="routine-list">
                <?php foreach ($routines as $routine): ?>
                    <?php
                    $routineId = (int) $routine['id'];
                    ?>
                    <li class="routine-card" data-routine-card="<?= e((string) $routineId) ?>">
                        <div class="routine-card-main">
                            <div class="routine-card-title">
                                <strong><?= e((string) $routine['name']) ?></strong>
                                <span class="routine-status-badge"><?= e((string) $routine['statusLabel']) ?></span>
                            </div>
                            <?php if (!empty($routine['goalTitle'])): ?>
                                <span class="routine-goal-label" title="<?= e((string) $routine['goalTitle']) ?>"><span>목표 · <?= e((string) $routine['goalTitle']) ?></span></span>
                            <?php endif; ?>
                        </div>

                        <p class="routine-achievement-summary" data-routine-summary="<?= e((string) $routineId) ?>"><?= e((string) $routine['summaryLabel']) ?></p>
                        <div class="routine-calendar-weekdays" aria-hidden="true"><span>월</span><span>화</span><span>수</span><span>목</span><span>금</span><span>토</span><span>일</span></div>
                        <div class="routine-month-calendar" aria-label="<?= e((string) $monthLabel) ?> 실천 기록">
                            <?php foreach ($routine['calendarCells'] as $cell): ?>
                                <?php
                                $cellState = (string) ($cell['state'] ?? '');
                                $cellClasses = trim(
                                    ($cellState === 'O' ? 'is-done ' : ($cellState === 'X' ? 'is-failed ' : ''))
                                    . (!empty($cell['isToday']) ? 'is-today ' : '')
                                    . (!empty($cell['isFuture']) ? 'is-future ' : '')
                                    . (empty($cell['inMonth']) ? 'is-outside ' : '')
                                    . (empty($cell['inPeriod']) ? 'is-disabled' : '')
                                );
                                $cellLabel = (string) $cell['date'] . ' ' . ($cellState === 'O' ? '완료' : ($cellState === 'X' ? '미완료' : (!empty($cell['isFuture']) ? '예정' : '미기록')));
                                ?>
                                <?php if (!empty($cell['canEdit'])): ?>
                                    <form method="post" action="/routine/toggle" data-routine-toggle-form <?= empty($cell['isToday']) ? 'data-routine-past' : '' ?>>
                                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                        <input type="hidden" name="return_to" value="manage">
                                        <input type="hidden" name="return_status" value="<?= e((string) $selectedStatus) ?>">
                                        <input type="hidden" name="return_month" value="<?= e((string) $selectedMonth) ?>">
                                        <input type="hidden" name="routine_id" value="<?= e((string) $routineId) ?>">
                                        <input type="hidden" name="date" value="<?= e((string) $cell['date']) ?>">
                                        <button
                                            type="submit"
                                            class="routine-month-cell <?= e($cellClasses) ?>"
                                            data-routine-state-button
                                            data-routine-state-cell
                                            data-routine-state-display="calendar"
                                            data-routine-control-label="루틴 상태 변경"
                                            data-routine-id="<?= e((string) $routineId) ?>"
                                            data-routine-date="<?= e((string) $cell['date']) ?>"
                                            title="<?= e($cellLabel) ?>"
                                            aria-label="루틴 상태 변경, <?= e($cellLabel) ?>"
                                        ><small><?= e((string) $cell['day']) ?></small><span data-routine-state-marker aria-hidden="true"><?= $cellState === 'O' ? '✓' : ($cellState === 'X' ? '×' : '') ?></span></button>
                                    </form>
                                <?php else: ?>
                                    <span
                                        class="routine-month-cell <?= e($cellClasses) ?>"
                                        data-routine-state-cell
                                        data-routine-id="<?= e((string) $routineId) ?>"
                                        data-routine-date="<?= e((string) $cell['date']) ?>"
                                        title="<?= e($cellLabel) ?>"
                                        aria-label="<?= e($cellLabel) ?>"
                                    ><small><?= !empty($cell['inMonth']) ? e((string) $cell['day']) : '' ?></small><span aria-hidden="true"><?= $cellState === 'O' ? '✓' : ($cellState === 'X' ? '×' : '') ?></span></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <div class="routine-card-actions">
                            <button type="button" class="btn btn-ghost" data-routine-open="edit-<?= e((string) $routineId) ?>">루틴 관리</button>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <a class="btn btn-primary routine-floating-add" href="/todo?create=routine">루틴 추가</a>
</main>

<div class="routine-local-layer" data-routine-layer hidden>
    <button type="button" class="routine-local-overlay" data-routine-close aria-label="루틴 창 닫기"></button>

    <?php foreach ($routines as $routine): ?>
        <?php $routineId = (int) $routine['id']; ?>

        <?php require __DIR__ . '/_edit-sheet.php'; ?>
    <?php endforeach; ?>
</div>

<?php if (!empty($notificationSyncPayload)): ?>
    <script type="application/json" data-notification-sync>
        <?= json_encode($notificationSyncPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}' ?>
    </script>
<?php endif; ?>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
