<?php
$titleFields = [
    'todo' => ['할 일 이름', '오늘 할 일을 입력하세요'],
    'plan' => ['계획 일정명', '계획 일정명을 입력하세요'],
    'actual' => ['일정명', '무엇을 했나요?'],
    'routine' => ['루틴명', '매일 이어갈 루틴을 입력하세요'],
    'goal' => ['무엇을 하고 싶나요?', '목표명을 입력하세요'],
    'anniversary' => ['기념일 이름', '기념일 이름을 입력하세요'],
];
?>
<div class="pinboard-classify-fields" data-suggested-type="<?= e($draft['suggestedType']) ?>">
    <fieldset class="importance-choice-group pinboard-category-options">
        <legend>분류</legend>
        <?php foreach ($types as $value => $label): ?>
            <label>
                <input type="radio" name="<?= $field ?>[type]" value="<?= e($value) ?>" data-pinboard-type data-label="<?= e($label) ?>" <?= $draft['type'] === $value ? 'checked' : '' ?>>
                <span class="ui-choice-button"><?= e($label) ?></span>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <div class="form-group" data-pinboard-fields="title">
        <label class="form-label" for="pinboardTitle<?= $id ?>">
            <?php foreach ($titleFields as $value => [$label, $placeholder]): ?>
                <span data-pinboard-fields="<?= e($value) ?>"><?= e($label) ?></span>
            <?php endforeach; ?>
        </label>
        <input class="input" id="pinboardTitle<?= $id ?>" name="<?= $field ?>[text]" value="<?= e($draft['text']) ?>"
            autocomplete="off" maxlength="<?= $draft['type'] === 'routine' ? 60 : 80 ?>"
            placeholder="<?= e($titleFields[$draft['type']][1] ?? '') ?>"
            data-pinboard-title data-placeholders="<?= e(json_encode(array_map(static fn(array $item): string => $item[1], $titleFields), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    </div>

    <div class="form-group" data-pinboard-fields="memo">
        <label class="form-label" for="pinboardMemoContent<?= $id ?>">메모 내용</label>
        <textarea class="input" id="pinboardMemoContent<?= $id ?>" name="<?= $field ?>[memo_content]" maxlength="10000" rows="5"><?= e($draft['memo_content'] ?? $draft['text']) ?></textarea>
    </div>

    <div class="form-group" data-pinboard-fields="date">
        <label class="form-label" for="pinboardDate<?= $id ?>"><span data-pinboard-fields="routine">시작일</span><span data-pinboard-fields="regular-date">날짜</span></label>
        <input class="input" id="pinboardDate<?= $id ?>" type="date" name="<?= $field ?>[date]" value="<?= e($draft['date']) ?>" data-lf-date-picker>
    </div>

    <fieldset class="pinboard-time" data-pinboard-fields="timed">
        <legend>시간</legend>
        <?php foreach (['start' => '시작', 'end' => '종료'] as $key => $label): ?>
            <label class="form-group">
                <span class="form-label"><?= $label ?></span>
                <select class="input" name="<?= $field ?>[<?= $key ?>]" data-time-picker data-time-label="<?= $label ?> 시간 선택">
                    <option value="">시간 선택</option>
                    <?php for ($i = $key === 'start' ? 0 : 1, $last = $key === 'start' ? 143 : 144; $i <= $last; $i++): ?>
                        <option value="<?= $i ?>" <?= (string) $draft[$key] === (string) $i ? 'selected' : '' ?>><?= sprintf('%02d:%02d', intdiv($i, 6), $i % 6 * 10) ?></option>
                    <?php endfor; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <?php if ($draft['warning'] !== ''): ?><p class="form-hint"><?= e($draft['warning']) ?></p><?php endif; ?>
    </fieldset>

    <div class="pinboard-activity-fields" data-pinboard-fields="activity">
        <fieldset class="importance-choice-group">
            <legend>중요도</legend>
            <?php foreach (['A', 'B', 'C', 'D'] as $importance): ?>
                <label><input type="radio" name="<?= $field ?>[importance]" value="<?= $importance ?>" <?= ($draft['importance'] ?? 'D') === $importance ? 'checked' : '' ?>><span class="ui-choice-button"><?= $importance ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <p class="form-hint">A 중요·긴급 · B 중요·비긴급 · C 긴급·비중요 · D 일반</p>
        <label class="form-group"><span class="form-label">목표 연결</span><select class="input" name="<?= $field ?>[goal_id]">
            <option value="">연결하지 않음</option>
            <?php foreach ($goalOptions as $goal): ?>
                <option value="<?= e((string) $goal['id']) ?>" <?= (string) ($draft['goal_id'] ?? '') === (string) $goal['id'] ? 'selected' : '' ?>><?= e((string) $goal['label']) ?></option>
            <?php endforeach; ?>
        </select></label>
    </div>

    <div class="pinboard-activity-fields" data-pinboard-fields="actual">
        <fieldset class="importance-choice-group pinboard-tag-options">
            <legend>태그</legend>
            <label><input type="radio" name="<?= $field ?>[calendar_tag_id]" value="" <?= ($draft['calendar_tag_id'] ?? '') === '' ? 'checked' : '' ?>><span class="ui-choice-button">없음</span></label>
            <?php foreach ($calendarTags as $tag): if ((int) $tag['is_enabled'] !== 1) continue; ?>
                <label><input type="radio" name="<?= $field ?>[calendar_tag_id]" value="<?= (int) $tag['id'] ?>" <?= (string) ($draft['calendar_tag_id'] ?? '') === (string) $tag['id'] ? 'checked' : '' ?>><span class="ui-choice-button"><span class="pinboard-tag-swatch" style="--tag-color: <?= e((string) $tag['color_hex']) ?>" aria-hidden="true"></span><?= e((string) $tag['name']) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <label class="form-group"><span class="form-label">메모</span><textarea class="input" name="<?= $field ?>[memo]" maxlength="500" rows="3"><?= e($draft['memo'] ?? '') ?></textarea></label>
    </div>

    <p class="form-hint" data-pinboard-fields="routine">시작일부터 <?= $routineDuration ?>일 동안 진행되며 기간·목표·알림은 루틴 관리에서 변경할 수 있어요.</p>
    <p class="form-hint" data-pinboard-fields="goal">기간과 유형은 목표를 만든 뒤 상세 화면에서 정할 수 있어요.</p>
    <fieldset class="importance-choice-group" data-pinboard-fields="anniversary">
        <legend>반복</legend>
        <label><input type="radio" name="<?= $field ?>[repeats_yearly]" value="0" <?= $draft['repeats_yearly'] === '1' ? '' : 'checked' ?>><span class="ui-choice-button">한 번만</span></label>
        <label><input type="radio" name="<?= $field ?>[repeats_yearly]" value="1" <?= $draft['repeats_yearly'] === '1' ? 'checked' : '' ?>><span class="ui-choice-button">매년</span></label>
    </fieldset>
    <?php if (isset($draft['error'])): ?><p class="field-error" role="alert"><?= e($draft['error']) ?></p><?php endif; ?>
</div>
