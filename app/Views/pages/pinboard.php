<?php require __DIR__ . '/../layouts/header.php'; ?>
<main class="page pinboard-page">
    <div class="pinboard-heading"><h1>핀보드</h1><a class="btn btn-ghost" href="/dashboard">대시보드</a></div>
    <?php require __DIR__ . '/../components/pinboard-capture.php'; ?>
    <?php if ($notice !== ''): ?><p role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php foreach ($recurringSuggestions as $suggestion): ?>
        <form class="section" action="/pinboard/recurring" method="post">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="title" value="<?= e($suggestion) ?>">
            <p>‘<?= e($suggestion) ?>’을 여러 날 등록했어요.</p>
            <button class="btn btn-secondary" type="submit">반복 할 일로 추가</button>
        </form>
    <?php endforeach; ?>
    <section class="section" aria-labelledby="pinboardPending">
        <div class="pinboard-heading"><h2 id="pinboardPending"><?= $review ? '분류 검토' : '미분류 기록' ?></h2>
            <?php if ($entries && !$review): ?><a class="btn btn-primary" href="/pinboard?review=1&amp;page=<?= $page ?>">분류</a><?php endif; ?>
        </div>
        <?php if (!$entries): ?><p>이 페이지에 미분류 기록이 없어요.</p><?php endif; ?>
        <?php if ($review && $entries): ?>
            <form method="post" action="/pinboard/register" data-pinboard-review>
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="page" value="<?= $page ?>">
        <?php endif; ?>
        <?php foreach ($entries as $entry): $id = (int) $entry['id']; $draft = $drafts[$id]; $field = "rows[$id]"; ?>
            <article class="pinboard-entry" data-pinboard-entry>
                <p class="pinboard-original"><?= e($entry['content']) ?></p>
                <small>입력 <?= e($draft['capturedLabel']) ?></small>
                <?php if ($review): ?>
                    <label><input type="checkbox" name="<?= $field ?>[selected]" value="1" <?= empty($draft['error']) || $draft['checked'] ? 'checked' : '' ?>> 등록 선택</label>
                    <label>분류<select class="input" name="<?= $field ?>[type]" data-pinboard-type>
                        <?php foreach ($types as $value => $label): ?><option value="<?= e($value) ?>" <?= $draft['type'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select></label>
                    <label>등록 내용<textarea class="input" name="<?= $field ?>[text]" rows="2" maxlength="1000"><?= e($draft['text']) ?></textarea></label>
                    <label data-pinboard-date>날짜<input class="input" type="date" name="<?= $field ?>[date]" value="<?= e($draft['date']) ?>" data-lf-date-picker></label>
                    <fieldset class="importance-choice-group" data-pinboard-anniversary <?= $draft['type'] === 'anniversary' ? '' : 'hidden' ?>>
                        <legend>기념일 반복</legend>
                        <label><input type="radio" name="<?= $field ?>[repeats_yearly]" value="0" <?= $draft['repeats_yearly'] === '1' ? '' : 'checked' ?>><span class="ui-choice-button">한 번만</span></label>
                        <label><input type="radio" name="<?= $field ?>[repeats_yearly]" value="1" <?= $draft['repeats_yearly'] === '1' ? 'checked' : '' ?>><span class="ui-choice-button">매년</span></label>
                    </fieldset>
                    <div class="pinboard-time" data-pinboard-time>
                        <?php foreach (['start' => '시작', 'end' => '종료'] as $key => $label): ?>
                            <label><?= $label ?><select class="input" name="<?= $field ?>[<?= $key ?>]">
                                <option value="">시간 선택</option>
                                <?php for ($i = $key === 'start' ? 0 : 1, $last = $key === 'start' ? 143 : 144; $i <= $last; $i++): ?>
                                    <option value="<?= $i ?>" <?= (string) $draft[$key] === (string) $i ? 'selected' : '' ?>><?= sprintf('%02d:%02d', intdiv($i, 6), $i % 6 * 10) ?></option>
                                <?php endfor; ?>
                            </select></label>
                        <?php endforeach; ?>
                        <?php if ($draft['warning'] !== ''): ?><p><?= e($draft['warning']) ?></p><?php endif; ?>
                    </div>
                    <?php if (isset($draft['error'])): ?><p class="field-error" role="alert"><?= e($draft['error']) ?></p><?php endif; ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if ($review && $entries): ?>
                <div class="ui-panel-actions"><a class="btn btn-ghost" href="/pinboard">검토 닫기</a><button class="btn btn-primary" type="submit">선택한 기록 등록</button></div>
            </form>
        <?php endif; ?>
        <?php if ($page > 1 || $hasNext): ?>
            <nav class="ui-panel-actions" aria-label="핀보드 페이지">
                <?php if ($page > 1): ?><a class="btn btn-ghost" href="?page=<?= $page - 1 ?>&amp;review=<?= (int) $review ?>">이전</a><?php endif; ?>
                <?php if ($hasNext): ?><a class="btn btn-ghost" href="?page=<?= $page + 1 ?>&amp;review=<?= (int) $review ?>">다음</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
