        <?php
        $pendingEdit = (int) ($old['routine_id'] ?? 0) === $routineId && array_key_exists('routine_period_end', $old);
        $pendingFinish = (int) ($old['routine_id'] ?? 0) === $routineId && !empty($routineEditConflicts) && isset($old['status']);
        ?>
        <section class="routine-sheet ui-form-sheet ui-standard-sheet" data-routine-sheet="edit-<?= e((string) $routineId) ?>" <?= $pendingEdit || $pendingFinish ? 'data-routine-reopen' : '' ?> hidden aria-modal="true" role="dialog" aria-labelledby="routineEditTitle<?= e((string) $routineId) ?>">
            <div class="routine-sheet-header ui-form-sheet-header is-sticky">
                <strong id="routineEditTitle<?= e((string) $routineId) ?>">루틴 수정</strong>
                <button type="button" class="ui-close-button" data-routine-close aria-label="닫기">×</button>
            </div>
            <?php if (empty($routine['canManage'])): ?>
                <div class="routine-archive-summary">
                    <span class="routine-status-badge"><?= e((string) $routine['statusLabel']) ?></span>
                    <strong><?= e((string) $routine['name']) ?></strong>
                    <p class="muted"><?= e((string) $routine['startDate']) ?> ~ <?= e((string) ($routine['endedAt'] ?: $routine['endDate'])) ?></p>
                    <p class="muted">완료하거나 중단한 루틴은 기록을 보존하기 위해 수정할 수 없습니다.</p>
                </div>
            <?php else: ?>
            <form class="routine-form" method="post" action="<?= $pendingFinish ? '/routine/finish' : '/routine/update' ?>">
                <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                <input type="hidden" name="return_status" value="all">
                <?php if (isset($routineReturnDate)): ?><input type="hidden" name="routine_return_date" value="<?= e($routineReturnDate) ?>"><?php endif; ?>
                <input type="hidden" name="return_month" value="<?= e((string) $selectedMonth) ?>">
                <input type="hidden" name="routine_id" value="<?= e((string) $routineId) ?>">
                <?php if ($pendingFinish): ?><input type="hidden" name="status" value="<?= e((string) $old['status']) ?>"><?php endif; ?>

                <fieldset class="routine-edit-section"><legend>기본 정보</legend>
                <div class="form-group"><label class="form-label" for="routineName<?= e((string) $routineId) ?>">습관명</label>
                <input class="input" id="routineName<?= e((string) $routineId) ?>" name="name" type="text" maxlength="60" value="<?= e((string) ($pendingEdit ? $old['name'] : $routine['name'])) ?>" required></div>

                <?php if ($routine['todoImportance'] !== null): ?>
                <p class="muted">시작일 <?= e($routine['startDate']) ?> · 매일 1회</p>
                <div class="form-group"><label class="form-label" for="routineEnd<?= $routineId ?>">종료일 (선택)</label><input class="input" type="date" id="routineEnd<?= $routineId ?>" name="routine_period_end" data-routine-date-picker data-today="<?= e($today) ?>" min="<?= e(max($today, $routine['startDate'])) ?>" value="<?= e((string) ($pendingEdit ? $old['routine_period_end'] : ($routine['isIndefinite'] ? '' : $routine['endDate']))) ?>"><button type="button" class="btn btn-ghost" data-routine-clear-fields="routineEnd<?= $routineId ?>">무기한</button></div>
                <?php if (!$pendingFinish): ?>
                    <?php
                    $routineTimePrefix = 'routinePlan' . $routineId;
                    $routineStartIndex = $pendingEdit ? ($old['routine_start_index'] ?? '') : $routine['todoStartIndex'];
                    $routineEndIndex = $pendingEdit ? ($old['routine_end_index'] ?? '') : $routine['todoEndIndex'];
                    require __DIR__ . '/_plan-time-fields.php';
                    ?>
                <?php endif; ?>
                <div class="form-group"><label class="form-label" for="routineImportance<?= $routineId ?>">중요도</label><select class="input" id="routineImportance<?= $routineId ?>" name="importance">
                    <?php foreach (['A', 'B', 'C', 'D'] as $importance): ?><option value="<?= $importance ?>" <?= ($pendingEdit ? ($old['importance'] ?? 'D') : $routine['todoImportance']) === $importance ? 'selected' : '' ?>><?= $importance ?></option><?php endforeach; ?>
                </select></div>
                <?php if (($pendingEdit || $pendingFinish) && !empty($routineEditConflicts)): ?>
                    <fieldset class="routine-edit-section"><legend>기간 밖 회차 처리</legend>
                        <?php foreach ($routineEditConflicts as $occurrence): $itemId = (int) $occurrence['item_id']; ?>
                            <div class="form-group">
                                <label class="form-label" for="routineOccurrence<?= $itemId ?>"><?= e($occurrence['occurrence_date'] . ' · ' . $occurrence['title']) ?></label>
                                <?php foreach ($occurrence['blocks'] as $block): ?>
                                    <small><?= sprintf('%02d:%02d–%02d:%02d', intdiv($block['start_index'], 6), $block['start_index'] % 6 * 10, intdiv($block['end_index'], 6), $block['end_index'] % 6 * 10) ?></small>
                                <?php endforeach; ?>
                                <select class="input" id="routineOccurrence<?= $itemId ?>" name="occurrence_choices[<?= $itemId ?>]" required><option value="">선택해 주세요</option><option value="keep">일반 할 일로 남기기</option><option value="delete">회차와 계획 블록 삭제</option></select>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>
                <?php else: ?>
                <div class="routine-period-summary">
                    <span>수행 기간</span>
                    <strong><?= e((string) $routine['startDate']) ?> ~ <?= e((string) $routine['endDate']) ?> · <?= e((string) $routine['durationDays']) ?>일</strong>
                    <small>시작 후 기간은 줄일 수 없으며, 필요할 때 연장할 수 있습니다.</small>
                </div>
                <?php endif; ?>
                <input type="hidden" name="start_date" value="<?= e((string) $routine['startDate']) ?>">
                <input type="hidden" name="duration_days" value="<?= e((string) $routine['durationDays']) ?>">

                <div class="form-group"><label class="form-label" for="routineGoal<?= e((string) $routineId) ?>">목표</label>
                <select class="input" id="routineGoal<?= e((string) $routineId) ?>" name="goal_id">
                    <option value="">연결하지 않음</option>
                    <?php foreach (($goalOptions ?? []) as $goal): ?>
                        <option value="<?= e((string) $goal['id']) ?>" <?= (int) ($pendingEdit ? ($old['goal_id'] ?? 0) : ($routine['goalId'] ?? 0)) === (int) $goal['id'] ? 'selected' : '' ?>>
                            <?= e((string) $goal['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select></div>
                </fieldset>

                <fieldset class="routine-edit-section routine-edit-reminder"><legend>알림</legend><div class="routine-reminder-option">
                    <label class="routine-reminder-toggle" for="routineReminderEnabled<?= e((string) $routineId) ?>">
                        <input id="routineReminderEnabled<?= e((string) $routineId) ?>" type="checkbox" name="reminder_enabled" value="1" <?= !empty($routine['reminderEnabled']) ? 'checked' : '' ?> data-routine-reminder-toggle>
                        <span>중간 루틴 리마인드 사용</span>
                    </label>
                    <label class="sr-only" for="routineReminderTime<?= e((string) $routineId) ?>">중간 루틴 리마인드 시간</label>
                    <div data-routine-reminder-time-field <?= empty($routine['reminderEnabled']) ? 'hidden' : '' ?>><input class="input" id="routineReminderTime<?= e((string) $routineId) ?>" name="reminder_time" type="time" data-time-picker data-time-label="리마인드 시간 선택" value="<?= e((string) ($routine['reminderTime'] ?: $defaultReminderTime)) ?>" data-routine-reminder-time <?= empty($routine['reminderEnabled']) ? 'disabled' : '' ?>></div>
                </div></fieldset>

                <div class="routine-edit-actions is-sticky ui-form-sheet-actions">
                    <button type="submit" class="btn btn-primary"><?= $pendingFinish ? '회차 처리 및 종료' : '저장' ?></button>
                </div>
            </form>
            <div class="routine-lifecycle-actions">
                <strong>기간 및 종료 관리</strong>
                <?php if ($routine['todoImportance'] === null && (int) $routine['durationDays'] < 365): ?>
                    <form method="post" action="/routine/extend">
                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                        <input type="hidden" name="return_status" value="all">
                        <?php if (isset($routineReturnDate)): ?><input type="hidden" name="routine_return_date" value="<?= e($routineReturnDate) ?>"><?php endif; ?>
                <input type="hidden" name="return_month" value="<?= e((string) $selectedMonth) ?>">
                        <input type="hidden" name="routine_id" value="<?= e((string) $routineId) ?>">
                        <label class="form-label" for="routineExtension<?= e((string) $routineId) ?>">기간 연장</label>
                        <div class="routine-extension-row">
                            <input class="input" id="routineExtension<?= e((string) $routineId) ?>" name="extension_days" type="number" min="1" max="<?= e((string) (365 - (int) $routine['durationDays'])) ?>" value="<?= e((string) min(7, 365 - (int) $routine['durationDays'])) ?>" inputmode="numeric" required>
                            <button type="submit" class="btn btn-secondary">연장</button>
                        </div>
                    </form>
                <?php endif; ?>
                <div class="routine-finish-row">
                    <form method="post" action="/routine/finish" data-confirm="이 루틴을 완료로 마무리할까요? 기록은 회고에 보존됩니다.">
                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                        <input type="hidden" name="return_status" value="all">
                        <?php if (isset($routineReturnDate)): ?><input type="hidden" name="routine_return_date" value="<?= e($routineReturnDate) ?>"><?php endif; ?>
                <input type="hidden" name="return_month" value="<?= e((string) $selectedMonth) ?>">
                        <input type="hidden" name="routine_id" value="<?= e((string) $routineId) ?>">
                        <input type="hidden" name="status" value="completed">
                        <button type="submit" class="btn btn-secondary">완료로 마무리</button>
                    </form>
                    <form method="post" action="/routine/finish" data-confirm="이 루틴을 중단할까요? 지금까지의 기록은 회고에 보존됩니다.">
                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                        <input type="hidden" name="return_status" value="all">
                        <?php if (isset($routineReturnDate)): ?><input type="hidden" name="routine_return_date" value="<?= e($routineReturnDate) ?>"><?php endif; ?>
                <input type="hidden" name="return_month" value="<?= e((string) $selectedMonth) ?>">
                        <input type="hidden" name="routine_id" value="<?= e((string) $routineId) ?>">
                        <input type="hidden" name="status" value="stopped">
                        <button type="submit" class="btn btn-ghost">중단</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($routine['todoImportance'] === null): ?>
            <form id="routineDelete<?= e((string) $routineId) ?>" method="post" action="/routine/delete" data-confirm="루틴을 삭제할까요? 기존 실행 기록은 회고 참고용으로 숨김 처리됩니다.">
                <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                <input type="hidden" name="return_status" value="all">
                <?php if (isset($routineReturnDate)): ?><input type="hidden" name="routine_return_date" value="<?= e($routineReturnDate) ?>"><?php endif; ?>
                <input type="hidden" name="return_month" value="<?= e((string) $selectedMonth) ?>">
                <input type="hidden" name="routine_id" value="<?= e((string) $routineId) ?>">
                <button type="submit" class="btn btn-ghost routine-delete-action">루틴 삭제</button>
            </form>
            <?php endif; ?>
        </section>
