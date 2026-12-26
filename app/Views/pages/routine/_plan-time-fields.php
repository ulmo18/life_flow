<?php foreach (['start' => '계획 시작 시간', 'end' => '계획 종료 시간'] as $edge => $timeLabel): ?>
    <?php $timeId = $routineTimePrefix . ucfirst($edge); $selectedIndex = $edge === 'start' ? $routineStartIndex : $routineEndIndex; ?>
    <div class="form-group">
        <label class="form-label" for="<?= e($timeId) ?>"><?= e($timeLabel) ?> (선택)</label>
        <select class="input" id="<?= e($timeId) ?>" name="routine_<?= e($edge) ?>_index" data-time-picker data-time-label="<?= e($timeLabel . ' 선택') ?>">
            <option value="">시간 미정</option>
            <?php for ($slot = $edge === 'start' ? 0 : 1; $slot <= ($edge === 'start' ? 143 : 144); $slot++): ?>
                <option value="<?= $slot ?>" <?= (string) $selectedIndex === (string) $slot ? 'selected' : '' ?>><?= sprintf('%02d:%02d', intdiv($slot, 6), $slot % 6 * 10) ?></option>
            <?php endfor; ?>
        </select>
    </div>
<?php endforeach; ?>
<button type="button" class="btn btn-ghost" data-routine-clear-fields="<?= e($routineTimePrefix . 'Start ' . $routineTimePrefix . 'End') ?>">시간 미정</button>
