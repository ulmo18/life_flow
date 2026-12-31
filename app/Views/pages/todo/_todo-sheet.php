<?php $sheetId = $editing ? 'todoEditTitle' : 'todoCreateSheetTitle'; ?>
<section class="todo-sheet todo-shared-sheet ui-form-sheet ui-standard-sheet" role="dialog" aria-modal="true" aria-labelledby="<?= $sheetId ?>">
    <div class="todo-sheet-handle" aria-hidden="true"></div>
    <div class="todo-sheet-header ui-form-sheet-header">
        <strong id="<?= $sheetId ?>"><?= $editing ? '할 일 수정' : '할 일 추가' ?></strong>
        <?php if ($editing): ?><button type="button" class="btn btn-ghost todo-favorite" aria-label="자주 하는 일에 저장" data-todo-favorite><span aria-hidden="true">☆</span> 자주 하는 일</button><?php endif; ?>
        <button type="button" class="ui-close-button" <?= $editing ? 'data-todo-edit-close' : 'data-todo-create-close' ?> aria-label="닫기">×</button>
    </div>
    <form class="todo-shared-form" method="post" action="<?= $editing ? '/todo/update' : '/todo' ?>" <?= $editing ? 'data-todo-edit-form' : 'data-todo-agenda-form' ?>>
        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
        <input type="hidden" name="view_date" value="<?= e($todo['date']) ?>">
        <?php if ($editing): ?>
            <input type="hidden" name="sheet_edit" value="1">
            <input type="hidden" name="daily_plan_item_id" data-todo-edit-id>
        <?php else: ?><input type="hidden" name="agenda_form" value="1"><?php endif; ?>
        <div class="todo-shared-body">
            <?php if ($editing): ?>
                <div class="ui-status-row" role="group" aria-label="할 일 상태" data-todo-edit-status>
                    <?php foreach ($planStatuses as $value => $label): ?><button type="button" class="ui-choice-button" data-todo-sheet-state="<?= e($value) ?>" aria-pressed="false"><strong aria-hidden="true"><?= e($statusSymbols[$value]) ?></strong><small><?= e($label) ?></small></button><?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php require __DIR__ . '/_agenda-create-fields.php'; ?>
            <?php if ($editing): ?>
                <div class="todo-agenda-sheet-actions" data-todo-agenda-sheet-actions hidden>
                    <button type="button" class="btn btn-secondary" data-todo-agenda-move="today">오늘로 이동</button>
                    <a class="btn btn-ghost" data-todo-agenda-date-link>해당 날짜로 보기</a>
                </div>
                <div class="todo-sheet-record-section" data-todo-record-section hidden>
                    <div class="todo-sheet-record-heading"><strong>연결 기록</strong><small data-todo-record-count></small></div>
                    <button type="button" class="btn btn-ghost todo-sheet-records" data-todo-open-records aria-label="연결 기록 보기"><span class="todo-sheet-field-label"><?= lfIcon('clock') ?><span data-todo-record-summary>기록 보기</span></span><?= lfIcon('chevron') ?></button>
                </div>
                <p class="form-hint" data-todo-edit-readonly hidden>지난 날짜의 할 일은 내용을 수정할 수 없어요.</p>
            <?php else: ?>
                <p class="todo-sheet-time-hint"><?= lfIcon('clock') ?> <span><strong>시간은 일정에서 배치해요</strong><small>할 일을 저장한 뒤 원하는 시간에 놓을 수 있어요.</small></span></p>
            <?php endif; ?>
            <p class="form-hint" role="alert" data-todo-agenda-error hidden></p>
        </div>
        <div class="ui-form-sheet-actions todo-shared-footer<?= $editing ? '' : ' todo-create-footer' ?>">
            <button class="btn btn-primary" type="submit"><?= $editing ? '수정 완료' : '저장' ?></button>
            <?php if (!$editing): ?><button class="btn btn-secondary" type="submit" name="after_save" value="place">저장하고 일정에 배치</button><?php endif; ?>
            <?php if ($editing): ?><button type="button" class="btn btn-primary" data-todo-edit-routine hidden>루틴 수정</button><?php endif; ?>
            <?php if ($editing): ?><button type="button" class="btn btn-ghost ui-delay-button todo-delay-button" data-todo-delete aria-label="이 할 일 삭제, 1.5초 길게 누르기"><span>이 할 일 삭제</span></button><?php endif; ?>
        </div>
    </form>
</section>
