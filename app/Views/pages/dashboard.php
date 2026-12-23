<?php $title = '대시보드'; ?>
<?php require __DIR__ . '/../layouts/header.php'; ?>

<main class="page dashboard-page">
    <h1 class="sr-only">대시보드</h1>
    <?php $quickReturn = 'dashboard'; require __DIR__ . '/../components/pinboard-capture.php'; ?>

    <section class="dashboard-status-card" aria-labelledby="dashboardStatusTitle">
        <div class="dashboard-status-heading"><h2 id="dashboardStatusTitle"><?= e(t('dashboard.overview')) ?></h2><time datetime="<?= e($dashboard['date']) ?>"><?= e($dashboard['date']) ?></time></div>
        <div class="dashboard-status-grid">
            <?php $steps = [
                'plan' => ['계획', '/calendar?mode=plan&date=', $dashboard['planCount'] ? $dashboard['planCount'] . '개 배치됨' : '첫 계획 배치'],
                'actual' => ['실제', '/calendar?mode=actual&date=', $dashboard['actualCount'] ? $dashboard['actualCount'] . '개 기록됨' : '첫 실제 일정 기록'],
                'review' => ['회고', '/retrospect?date=', t('dashboard.review_' . $dashboard['retrospect']['state'])],
            ]; $next = $dashboard['retrospect']['state'] === 'submitted' ? '' : ($dashboard['actualCount'] ? 'review' : ($dashboard['planCount'] ? 'actual' : 'plan')); ?>
            <?php foreach ($steps as $key => [$label, $path, $description]): ?>
                <a class="dashboard-status <?= $next === $key ? 'dashboard-next-step' : '' ?>" href="<?= e($path . $dashboard['date']) ?>">
                    <span><?= e($label) ?></span><strong class="dashboard-review-state"><?= e($description) ?></strong>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <div class="ui-panel-actions">
        <a class="btn btn-ghost" href="/routine?date=<?= e($dashboard['date']) ?>"><?= $dashboard['routine']['total'] ? '루틴 ' . $dashboard['routine']['done'] . '/' . $dashboard['routine']['total'] : '첫 루틴 추가' ?></a>
        <a class="btn btn-ghost" href="/todo?date=<?= e($dashboard['date']) ?>"><?= $dashboard['todo']['total'] ? '할 일 ' . $dashboard['todo']['done'] . '/' . $dashboard['todo']['total'] : '첫 할 일 추가' ?></a>
    </div>
    <?php $event = $dashboard['nearestEvent']; ?>
    <a class="dashboard-nearest-event" href="/calendar?date=<?= e($dashboard['date']) ?>&amp;focus=current" aria-label="<?= e(t('dashboard.nearest')) ?><?= $event ? ': ' . e($event['title']) : '' ?>">
        <?php if ($event): ?><span class="dashboard-event-state"><?= e(t('dashboard.event_' . $event['state'])) ?></span><time><?= e($event['startLabel']) ?></time><span class="dashboard-event-title"><?= e($event['title']) ?></span><span class="dashboard-event-kind"><?= e(t('dashboard.' . $event['kind'])) ?></span><?php else: ?><span class="dashboard-event-title"><?= e(t('dashboard.no_events')) ?></span><?php endif; ?>
        <span aria-hidden="true">›</span>
    </a>

    <section class="section dashboard-apps" aria-labelledby="dashboardAppsTitle">
        <h2 id="dashboardAppsTitle">앱</h2>
        <ul class="dashboard-app-grid" aria-label="앱 목록">
            <?php foreach (($dashboardApps ?? []) as $app): ?>
                <li>
                    <a class="dashboard-app" href="<?= e((string) $app['url']) ?>" aria-label="<?= e((string) $app['name']) ?> 게임 열기">
                        <span class="dashboard-app-icon" aria-hidden="true"><svg viewBox="0 0 48 48"><path d="m24 6 16 13-7 21H15L8 19 24 6Z"/><path d="m8 19 16 6 16-6M24 6v19l-9 15m9-15 9 15"/></svg></span>
                        <span class="dashboard-app-name"><?= e((string) $app['name']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
