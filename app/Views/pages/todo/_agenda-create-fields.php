<?php
$prefix = $editing ? 'todoEdit' : 'todoCreate';
$tomorrowDate = (new DateTimeImmutable($todayDate))->modify('+1 day')->format('Y-m-d');
?>
<?php $titleId = $editing ? 'todoEditTitleInput' : 'todoCreateTitle'; ?>
<div class="form-group"><label class="sr-only" for="<?= $titleId ?>">할 일 이름</label><input class="input todo-sheet-name" id="<?= $titleId ?>" name="title" maxlength="80" placeholder="무엇을 할까요?" autocomplete="off" required></div>
<fieldset class="todo-agenda-choice">
    <legend><span class="todo-sheet-legend">날짜<?php if (!$editing): ?><small>보고 있는 날짜가 기본</small><?php endif; ?></span></legend>
    <div class="todo-sheet-choices">
        <?php foreach (['today' => '오늘', 'tomorrow' => '내일', 'someday' => '언젠가', 'custom' => '날짜 선택'] as $mode => $label): ?>
            <button type="button" class="ui-choice-button" aria-pressed="false" data-todo-date-choice="<?= $mode ?>"><?= $label ?></button>
        <?php endforeach; ?>
    </div>
    <input type="hidden" name="date_mode" value="today">
    <input class="input todo-sheet-date" type="date" name="date" aria-label="할 일 날짜" value="<?= e($todo['date']) ?>" data-today="<?= e($todayDate) ?>" data-tomorrow="<?= e($tomorrowDate) ?>" max="9999-12-30" required>
</fieldset>
<fieldset class="calendar-activity-importance todo-sheet-priority">
    <legend><span class="todo-sheet-legend">중요도<small data-todo-priority-caption>보통</small></span></legend>
    <?php foreach (['A','B','C','D'] as $value): ?><label><input type="radio" name="importance" value="<?= $value ?>" <?= $value === 'D' ? 'checked' : '' ?>><span><?= $value ?></span></label><?php endforeach; ?>
</fieldset>
<div data-todo-routine-choice>
    <span class="form-label">루틴 여부</span>
    <label class="todo-sheet-toggle"><span><strong>루틴으로 만들기</strong><?php if (!$editing): ?><small>반복되는 할 일은 루틴으로 관리해요.</small><?php endif; ?></span><input type="checkbox" role="switch" name="is_routine" value="1"></label>
</div>
<div class="form-group" data-todo-routine-end hidden><label class="form-label" for="<?= $prefix ?>RoutineEnd">루틴 종료일 (선택)</label><input class="input" type="date" id="<?= $prefix ?>RoutineEnd" name="routine_end_date" data-today="<?= e($todayDate) ?>" data-routine-date-picker disabled></div>
<details class="ui-disclosure todo-sheet-more" data-todo-more>
    <summary>더 보기</summary>
    <div class="todo-sheet-more-body">
        <div class="todo-agenda-inline"><label class="todo-sheet-field-label" for="<?= $prefix ?>Goal"><span class="todo-sheet-field-icon"><?= lfIcon('goal') ?></span>목표</label><select class="input" name="goal_id" id="<?= $prefix ?>Goal"><option value="">연결할 목표 선택</option>
            <?php foreach ($todo['goalOptions'] as $goal): ?><option value="<?= (int) $goal['id'] ?>"><?= e($goal['label'] ?? $goal['title'] ?? '목표') ?></option><?php endforeach; ?>
        </select></div>
        <div class="todo-agenda-inline"><label class="todo-sheet-field-label" for="<?= $prefix ?>Reminder"><span class="todo-sheet-field-icon"><?= lfIcon('clock') ?></span>알림</label><select class="input" name="plan_reminder" id="<?= $prefix ?>Reminder"><option value="">끄기 · 일정 배치 시간 기준</option>
            <?php foreach ($reminderMinuteOptions as $minutes): ?><option value="<?= (int) $minutes ?>"><?= $minutes === 0 ? '시작 시' : ((int) $minutes . '분 전') ?></option><?php endforeach; ?>
        </select></div>
        <?php $locationPrefix = $prefix . 'Location'; $locationWithIcon = true; require __DIR__ . '/../../components/location-fields.php'; unset($locationWithIcon); ?>
    </div>
</details>
