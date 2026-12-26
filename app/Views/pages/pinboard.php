<?php require __DIR__ . '/../layouts/header.php'; ?>
<main class="page pinboard-page">
    <div class="ui-menu-context">
        <div class="daily-date-context pinboard-page-header">
            <?php require __DIR__ . '/../components/daily-context-actions.php'; ?>
        </div>
        <nav class="ui-segmented-tabs" aria-label="핀보드 기록 상태">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="<?= $key === 'current' ? '/pinboard' : '/pinboard?tab=' . e($key) ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php if ($captureFlash['notice'] !== ''): ?><p role="status"><?= e($captureFlash['notice']) ?></p><?php endif; ?>
    <?php if ($captureFlash['error'] !== ''): ?><p class="field-error" role="alert"><?= e($captureFlash['error']) ?></p><?php endif; ?>
    <?php if ($notice !== ''): ?><p role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php foreach ($recurringSuggestions as $suggestion): ?>
        <form class="pinboard-suggestion" action="/pinboard/recurring" method="post">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="title" value="<?= e($suggestion) ?>">
            <p>‘<?= e($suggestion) ?>’을 여러 날 등록했어요.</p>
            <button class="btn btn-secondary" type="submit">반복 할 일로 추가</button>
        </form>
    <?php endforeach; ?>
    <section class="pinboard-records" aria-label="<?= e($review ? '분류 검토' : $tabs[$tab]) ?>">
        <?php if ($isCurrent && ($review || $entries)): ?>
            <div class="pinboard-heading">
            <?php if ($review): ?>
                <h1>분류 검토</h1>
            <?php else: ?>
                <a class="btn btn-secondary pinboard-review-link" href="/pinboard?review=1&amp;page=<?= $page ?>">분류 검토 <span class="pinboard-chevron" aria-hidden="true"></span></a>
            <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if (!$entries): ?>
            <div class="ui-list-surface ui-empty-state">
                <strong><?= $isCurrent ? '미분류 기록이 없어요.' : '기록 이력이 없어요.' ?></strong>
                <?php if ($isCurrent && $page === 1): ?>
                    <p>막노트에 기록하면 여기에서 분류할 수 있어요.</p>
                    <a class="btn btn-primary" href="/dashboard#pinboard-capture" data-pinboard-quick-open aria-haspopup="dialog" aria-controls="pinboardQuickSheet">막노트 열기</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($review && $entries): ?>
            <form method="post" action="/pinboard/register" data-pinboard-review>
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="page" value="<?= $page ?>">
        <?php endif; ?>
        <?php foreach ($entryGroups as $groupDate => $groupEntries): ?>
        <section class="pinboard-day" aria-labelledby="pinboardDay<?= e($groupDate) ?>">
            <h2 class="pinboard-day-heading" id="pinboardDay<?= e($groupDate) ?>"><time datetime="<?= e($groupDate) ?>"><?= e($groupEntries[0]['dayLabel']) ?></time></h2>
        <?php foreach ($groupEntries as $entry): $id = (int) $entry['id']; $draft = $drafts[$id] ?? null; $field = "rows[$id]"; ?>
            <article class="pinboard-entry" <?= $isCurrent ? 'data-pinboard-entry' : '' ?>>
                <div class="pinboard-entry-header">
                    <label class="checkbox-row pinboard-entry-meta">
                        <?php if ($review): ?>
                            <input type="checkbox" name="<?= $field ?>[selected]" value="1" <?= $draft['checked'] ? 'checked' : '' ?> aria-label="이 기록 등록 선택">
                        <?php endif; ?>
                        <time class="muted pinboard-entry-time" datetime="<?= e($entry['timeLabel']) ?>"><?= e($entry['timeLabel']) ?></time>
                    </label>
                    <div class="pinboard-card-actions">
                        <?php if ($review): ?>
                            <small class="muted">예상 · <?= e($types[$draft['suggestedType']]) ?></small>
                            <small data-pinboard-chosen <?= $draft['type'] === $draft['suggestedType'] ? 'hidden' : '' ?>>선택 · <?= e($types[$draft['type']] ?? '') ?></small>
                        <?php endif; ?>
                        <?php if ($isCurrent): ?>
                            <a class="pinboard-entry-open" href="/pinboard?page=<?= $page ?>&amp;review=<?= (int) $review ?>&amp;entry=<?= $id ?>" data-pinboard-classify-open aria-label="수동 분류" aria-haspopup="dialog" aria-controls="pinboardClassify<?= $id ?>"><span class="pinboard-chevron" aria-hidden="true"></span></a>
                        <?php else: ?>
                            <?php $outcome = $entry['outcome']; ?>
                            <small class="muted"><?= e($historyLabels[$outcome]) ?><?php if ($outcome === 'applied' && isset($types[$entry['target_type'] ?? ''])): ?> · <?= e($types[$entry['target_type']]) ?><?php endif; ?></small>
                            <?php if ($outcome !== 'applied'): ?>
                            <form method="post" action="/pinboard/status">
                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="entry_id" value="<?= $id ?>">
                                <button class="btn btn-ghost" type="submit" name="action" value="restore_<?= e($outcome) ?>">되돌리기</button>
                            </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <p class="pinboard-original"><?= e($entry['content']) ?></p>
                <?php if ($isCurrent): ?>
                <?php if (isset($draft['error'])): ?><p class="field-error" role="alert"><?= e($draft['error']) ?></p><?php endif; ?>
                <dialog class="ui-form-sheet ui-standard-sheet pinboard-classify-sheet" id="pinboardClassify<?= $id ?>" aria-labelledby="pinboardClassifyTitle<?= $id ?>" <?= $openEntry === $id ? 'open data-pinboard-classify-reopen' : '' ?>>
                    <div class="ui-form-sheet-header">
                        <strong id="pinboardClassifyTitle<?= $id ?>">수동 분류</strong>
                        <a class="ui-close-button" href="/pinboard?page=<?= $page ?>&amp;review=<?= (int) $review ?>" data-pinboard-classify-close aria-label="닫기">×</a>
                    </div>
                    <?php if (!$review): ?>
                    <form method="post" action="/pinboard/register">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="page" value="<?= $page ?>">
                        <input type="hidden" name="classification_mode" value="manual">
                        <input type="hidden" name="<?= $field ?>[selected]" value="1">
                    <?php endif; ?>
                    <?php require __DIR__ . '/pinboard-classify-fields.php'; ?>
                    <div class="ui-form-sheet-actions">
                        <?php if ($review): ?><button class="btn btn-primary" type="button" data-pinboard-classify-apply>적용</button>
                        <?php else: ?><button class="btn btn-primary" type="submit">등록</button><?php endif; ?>
                    </div>
                    <?php if (!$review): ?></form><?php endif; ?>
                    <?php if (!$review): ?>
                        <form class="pinboard-dismiss-actions" method="post" action="/pinboard/status">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="entry_id" value="<?= $id ?>">
                            <button class="btn btn-ghost" type="submit" name="action" value="cancelled">분류 취소</button>
                            <button class="btn btn-ghost" type="submit" name="action" value="deleted">기록 삭제</button>
                        </form>
                    <?php endif; ?>
                </dialog>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </section>
        <?php endforeach; ?>
        <?php if ($review && $entries): ?>
                <div class="ui-panel-actions"><a class="btn btn-ghost" href="/pinboard">검토 닫기</a><button class="btn btn-primary" type="submit">선택한 기록 등록</button></div>
            </form>
        <?php endif; ?>
        <?php if ($page > 1 || $hasNext): ?>
            <nav class="ui-panel-actions" aria-label="핀보드 페이지">
                <?php if ($page > 1): ?><a class="btn btn-ghost" href="?page=<?= $page - 1 ?>&amp;tab=<?= e($tab) ?>&amp;review=<?= (int) $review ?>">이전</a><?php endif; ?>
                <?php if ($hasNext): ?><a class="btn btn-ghost" href="?page=<?= $page + 1 ?>&amp;tab=<?= e($tab) ?>&amp;review=<?= (int) $review ?>">다음</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
