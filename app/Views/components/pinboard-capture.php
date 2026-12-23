<section class="section" id="pinboard-capture" aria-labelledby="pinboardCaptureTitle">
    <h2 id="pinboardCaptureTitle">빠른 기록</h2>
    <form method="post" action="/pinboard/capture">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="return_to" value="<?= e($quickReturn) ?>">
        <label class="form-label" for="pinboardCapture">한 줄 기록</label>
        <input class="input" id="pinboardCapture" name="content" maxlength="1000" required autocomplete="off" value="<?= e($captureFlash['text']) ?>" <?= $captureFlash['notice'] !== '' || $captureFlash['error'] !== '' ? 'autofocus' : '' ?>>
        <div class="ui-panel-actions">
            <?php if ($quickReturn === 'dashboard'): ?><a class="btn btn-ghost" href="/pinboard">핀보드 열기</a><?php endif; ?>
            <button class="btn btn-<?= $quickReturn === 'dashboard' ? 'secondary' : 'primary' ?>" type="submit">핀보드에 저장</button>
        </div>
        <?php if ($captureFlash['error'] !== ''): ?><p class="field-error" role="alert"><?= e($captureFlash['error']) ?></p><?php endif; ?>
        <?php if ($captureFlash['notice'] !== ''): ?><p role="status"><?= e($captureFlash['notice']) ?> <a href="/pinboard?review=1">분류하기</a></p><?php endif; ?>
    </form>
</section>
