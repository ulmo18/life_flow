<dialog class="ui-standard-sheet ui-form-sheet pinboard-quick-sheet" id="pinboardQuickSheet" aria-labelledby="pinboardQuickTitle">
    <div class="ui-form-sheet-header">
        <strong id="pinboardQuickTitle"><?= e(t('nav.pinboard')) ?></strong>
        <button class="ui-close-button" type="button" data-pinboard-quick-close aria-label="<?= e(t('common.close')) ?>">×</button>
    </div>
    <form method="post" action="/pinboard/capture" data-pinboard-quick-form>
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Csrf::token()) ?>">
        <label class="sr-only" for="pinboardQuickContent">핀보드에 남길 기록</label>
        <textarea class="input pinboard-quick-content" id="pinboardQuickContent" name="content" rows="4" maxlength="1000" placeholder="떠오르는 대로 적어보세요." required autofocus><?= e($currentPath === '/pinboard' ? (string) ($captureFlash['text'] ?? '') : '') ?></textarea>
        <p class="field-error" role="alert" data-pinboard-quick-error hidden></p>
        <div class="ui-form-sheet-actions pinboard-quick-actions">
            <a class="btn btn-ghost" href="/pinboard">핀보드 열기 <svg class="pinboard-quick-chevron" viewBox="0 0 16 16" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg></a>
            <button class="btn btn-primary" type="submit">저장</button>
        </div>
    </form>
</dialog>
