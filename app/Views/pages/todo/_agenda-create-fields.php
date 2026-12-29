<?php if ($agenda['recent'] !== []): ?>
    <fieldset class="todo-agenda-choice"><legend>최근 사용</legend>
        <div class="todo-agenda-chips">
        <?php foreach ($agenda['recent'] as $entry):
            $recentLocation = $entry['place_name'] === null ? null : ['name' => $entry['place_name'], 'address' => $entry['address'], 'lat' => (float) $entry['latitude'], 'lng' => (float) $entry['longitude']]; ?>
            <button type="button" class="ui-choice-button" data-todo-recent data-title="<?= e($entry['title']) ?>" data-goal="<?= e((string) $entry['goal_id']) ?>" data-location="<?= e(json_encode($recentLocation, JSON_THROW_ON_ERROR)) ?>"><?= e($entry['title']) ?></button>
        <?php endforeach; ?>
        </div>
    </fieldset>
<?php endif; ?>
<div class="form-group"><label class="form-label" for="todoCreateTitle">할 일 이름</label><input class="input" id="todoCreateTitle" name="title" maxlength="80" placeholder="할 일을 입력하세요" autocomplete="off" required></div>
<fieldset class="todo-agenda-choice"><legend>날짜</legend>
    <div class="todo-agenda-chips">
        <button type="button" class="ui-choice-button" aria-pressed="true" data-todo-date-choice="current"><?= $isToday ? '오늘' : e((new DateTimeImmutable($todo['date']))->format('n월 j일')) ?></button>
        <button type="button" class="ui-choice-button" aria-pressed="false" data-todo-date-choice="tomorrow">내일</button>
        <button type="button" class="ui-choice-button" aria-pressed="false" data-todo-date-choice="custom">날짜 선택</button>
        <button type="button" class="ui-choice-button" aria-pressed="false" data-todo-date-choice="someday">나중에</button>
    </div>
    <input type="hidden" name="date_mode" value="current">
    <input class="input todo-agenda-date" type="date" name="date" id="todoCreateDate" aria-label="할 일 날짜" value="<?= e($todo['date']) ?>" data-today="<?= e($todayDate) ?>" data-tomorrow="<?= e((new DateTimeImmutable($todayDate))->modify('+1 day')->format('Y-m-d')) ?>" max="9999-12-30" required>
</fieldset>
<fieldset data-todo-plan-editor><legend>계획 시간</legend>
    <div data-todo-plan-rows></div>
    <button type="button" class="btn btn-ghost todo-plan-add" data-todo-add-range>＋ 계획 추가</button>
    <template data-todo-plan-template>
        <div class="todo-plan-range">
        <?php foreach (['start' => '시작', 'end' => '종료'] as $edge => $label): ?>
            <select class="input" name="plan_<?= e($edge) ?>[]" aria-label="<?= e($label) ?> 시간" data-time-picker required>
                <option value=""><?= e($label) ?> 시간</option>
                <?php for ($slot = $edge === 'start' ? 0 : 1; $slot <= ($edge === 'start' ? 143 : 144); $slot++): ?>
                    <option value="<?= $slot ?>"><?= sprintf('%02d:%02d', intdiv($slot, 6), $slot % 6 * 10) ?></option>
                <?php endfor; ?>
            </select>
        <?php endforeach; ?>
            <button type="button" class="btn btn-ghost" data-todo-remove-range aria-label="이 계획 시간 제거">×</button>
        </div>
    </template>
</fieldset>
<div class="todo-agenda-inline" data-todo-create-reminder hidden><label for="todoCreateReminder">알림</label><select class="input" name="plan_reminder" id="todoCreateReminder" disabled><option value="">끄기</option>
    <?php foreach ($reminderMinuteOptions as $minutes): ?><option value="<?= (int) $minutes ?>"><?= $minutes === 0 ? '시작 시' : ((int) $minutes . '분 전') ?></option><?php endforeach; ?>
</select></div>
<fieldset class="calendar-activity-importance"><legend>중요도</legend>
    <?php foreach (['A', 'B', 'C', 'D'] as $importance): ?><label><input type="radio" name="importance" value="<?= e($importance) ?>" <?= $importance === 'D' ? 'checked' : '' ?>><span><?= e($importance) ?></span></label><?php endforeach; ?>
</fieldset>
<p class="form-hint">A 중요·긴급 · B 중요·비긴급 · C 긴급·비중요 · D 일반</p>
<div class="todo-agenda-inline"><label for="todoCreateGoal">목표</label><select class="input" name="goal_id" id="todoCreateGoal"><option value="">연결하지 않음</option>
    <?php foreach ($todo['goalOptions'] as $goal): ?><option value="<?= (int) $goal['id'] ?>"><?= e($goal['label'] ?? $goal['title'] ?? '목표') ?></option><?php endforeach; ?>
</select></div>
