    <?php if (!($showAppChrome ?? false)): ?>
        <footer class="site-footer">
            <div class="site-footer-inner muted">
                © <?= date('Y') ?> LifeFlow
                <?php if (!empty($deployVersion)): ?>
                    <small class="site-footer-version">version <?= e($deployVersion) ?></small>
                <?php endif; ?>
            </div>
        </footer>
    <?php endif; ?>
    <?php if ($showAppChrome ?? false): ?>
        <div class="bottom-navigation-shell">
            <nav class="bottom-navigator" data-daily-date-session="<?= e(substr(hash('sha256', session_id()), 0, 24)) ?>" aria-label="<?= e(t('nav.primary')) ?>">
                <a class="bottom-nav-item" href="/retrospect" <?= !empty($isRetrospectActive) ? 'aria-current="page"' : '' ?>>
                    <span class="bottom-nav-icon" aria-hidden="true">▥</span>
                    <span><?= e(t('nav.retrospect')) ?></span>
                </a>
                <a class="bottom-nav-item" href="/manage/routines" <?= in_array($currentPath ?? '', ['/routine', '/manage/routines'], true) ? 'aria-current="page"' : '' ?>>
                    <span class="bottom-nav-icon" aria-hidden="true">✓</span>
                    <span><?= e(t('nav.routine')) ?></span>
                </a>
                <a class="bottom-nav-item" href="/todo" <?= ($currentPath ?? '') === '/todo' ? 'aria-current="page"' : '' ?>>
                    <span class="bottom-nav-icon" aria-hidden="true">□</span>
                    <span><?= e(t('nav.today_todo')) ?></span>
                </a>
                <a class="bottom-nav-item" href="/calendar?focus=current" <?= ($currentPath ?? '') === '/calendar' ? 'aria-current="page"' : '' ?>>
                    <span class="bottom-nav-icon" aria-hidden="true">▦</span>
                    <span><?= e(t('nav.schedule')) ?></span>
                </a>
                <a class="bottom-nav-item" href="/pinboard" data-pinboard-quick-open aria-haspopup="dialog" aria-controls="pinboardQuickSheet" <?= ($currentPath ?? '') === '/pinboard' ? 'aria-current="page"' : '' ?>>
                    <svg class="bottom-nav-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="4" width="14" height="16" rx="2"/><path d="M8 9h8m-8 4h8m-8 4h5"/></svg>
                    <span><?= e(t('nav.pinboard')) ?></span>
                </a>
            </nav>
        </div>
    <?php endif; ?>
</div>
<?php if ($showAppChrome ?? false): ?>
    <?php require __DIR__ . '/../components/pinboard-quick-sheet.php'; ?>
    <script defer src="/assets/js/components/pinboard-quick-sheet.js?v=<?= e((string) filemtime(__DIR__ . '/../../../public/assets/js/components/pinboard-quick-sheet.js')) ?>"></script>
<?php endif; ?>
<?php require __DIR__ . '/../components/toast.php'; ?>
<div class="ui-layer" id="lifeFlowUiLayer" hidden>
    <div class="ui-overlay" data-ui-close></div>
    <section class="ui-panel ui-modal" id="lifeFlowModal" aria-modal="true" role="dialog" hidden>
        <div class="ui-panel-header">
            <strong class="ui-panel-title" id="lifeFlowModalTitle"></strong>
            <button type="button" class="ui-close-button" data-ui-close aria-label="<?= e(t('common.close')) ?>">×</button>
        </div>
        <div class="ui-panel-body" id="lifeFlowModalBody"></div>
        <div class="ui-panel-actions">
            <button type="button" class="btn btn-ghost" data-ui-cancel><?= e(t('common.cancel')) ?></button>
            <button type="button" class="btn btn-primary" data-ui-confirm><?= e(t('common.confirm')) ?></button>
        </div>
    </section>
    <section class="ui-panel ui-sheet" id="lifeFlowSheet" aria-modal="true" role="dialog" hidden>
        <div class="ui-panel-header">
            <strong class="ui-panel-title" id="lifeFlowSheetTitle"></strong>
            <button type="button" class="ui-close-button" data-ui-close aria-label="<?= e(t('common.close')) ?>">×</button>
        </div>
        <form class="ui-sheet-form" id="lifeFlowSheetForm">
            <div class="ui-field">
                <label class="form-label" for="lifeFlowSheetInput" id="lifeFlowSheetLabel"></label>
                <input class="input" id="lifeFlowSheetInput" type="text" maxlength="80" autocomplete="off">
            </div>
            <fieldset class="importance-choice-group" id="lifeFlowSheetImportanceGroup" hidden>
                <legend>중요도</legend>
                <?php foreach (['A' => '중요·긴급', 'B' => '중요·비긴급', 'C' => '긴급·비중요', 'D' => '일반'] as $importance => $label): ?>
                    <label><input type="radio" name="life_flow_sheet_importance" value="<?= $importance ?>" <?= $importance === 'D' ? 'checked' : '' ?>><span><strong><?= $importance ?></strong><small><?= e($label) ?></small></span></label>
                <?php endforeach; ?>
            </fieldset>
            <div class="ui-field" id="lifeFlowSheetGoalGroup" hidden>
                <label class="form-label" for="lifeFlowSheetGoal">목표</label>
                <select class="input" id="lifeFlowSheetGoal">
                    <option value="">연결하지 않음</option>
                </select>
            </div>
            <p class="field-error" id="lifeFlowSheetError" hidden></p>
            <div class="ui-panel-actions">
                <button type="button" class="btn btn-ghost" data-ui-cancel><?= e(t('common.cancel')) ?></button>
                <button type="submit" class="btn btn-primary" data-ui-sheet-submit><?= e(t('common.confirm')) ?></button>
            </div>
        </form>
    </section>
</div>
<?php $toastJsPath = dirname(__DIR__, 3) . '/public/assets/js/components/toast.js'; $toastJsVersion = is_file($toastJsPath) ? filemtime($toastJsPath) : false; ?>
<script src="/assets/js/components/toast.js<?= $toastJsVersion === false ? '' : '?v=' . e((string) $toastJsVersion) ?>"></script>
<?php
$uiJsPath = dirname(__DIR__, 3) . '/public/assets/js/components/ui.js';
$uiJsVersion = is_file($uiJsPath) ? filemtime($uiJsPath) : false;
?>
<script src="/assets/js/components/ui.js<?= $uiJsVersion === false ? '' : '?v=' . e((string) $uiJsVersion) ?>"></script>
<script src="/assets/js/components/android-bridge.js"></script>
<?php $datePickerJsPath = dirname(__DIR__, 3) . '/public/assets/js/components/date-picker.js'; $datePickerJsVersion = is_file($datePickerJsPath) ? filemtime($datePickerJsPath) : false; ?>
<script src="/assets/js/components/date-picker.js<?= $datePickerJsVersion === false ? '' : '?v=' . e((string) $datePickerJsVersion) ?>"></script>
<?php if ($showAppChrome ?? false): ?>
    <?php $appLayoutJsPath = dirname(__DIR__, 3) . '/public/assets/js/components/app-layout.js'; $appLayoutJsVersion = is_file($appLayoutJsPath) ? filemtime($appLayoutJsPath) : false; ?>
    <script src="/assets/js/components/app-layout.js<?= $appLayoutJsVersion === false ? '' : '?v=' . e((string) $appLayoutJsVersion) ?>"></script>
<?php endif; ?>
<?php foreach (($pageScripts ?? []) as $scriptPath): ?>
    <script src="<?= e((string) $scriptPath) ?>"></script>
<?php endforeach; ?>
</body>
</html>
