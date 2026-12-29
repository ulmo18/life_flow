<?php
$title = '대시보드';
require_once __DIR__ . '/../components/lucide-icon.php';
require __DIR__ . '/../layouts/header.php';
$date = $dashboard['date'];
$writeReview = '/retrospect?date=' . $date . '&edit=1&write=1';
?>
<main class="page dashboard-page">
    <h1 class="sr-only">대시보드</h1>
    <section class="dashboard-status" aria-label="오늘 진행 상태">
        <div class="dashboard-status-line">
            <time datetime="<?= e($date) ?>"><?= e($dashboard['dateLabel']) ?></time>
            <span><?= $dashboard['done'] ?>/<?= $dashboard['total'] ?> 완료</span>
            <button class="btn btn-ghost" type="button" data-dashboard-dialog="dashboardReview" aria-haspopup="dialog"><?= lfIcon('review') ?>회고</button>
        </div>
        <progress max="<?= max(1, $dashboard['total']) ?>" value="<?= $dashboard['done'] ?>" aria-label="오늘 완료한 항목"></progress>
    </section>

    <?php if ($event = $dashboard['nearestEvent']): ?>
        <a class="dashboard-next" href="/calendar?date=<?= e($date) ?>&amp;mode=<?= e($event['kind']) ?>&amp;at=<?= (int) $event['start'] ?>">
            <span class="<?= $event['state'] === 'ongoing' ? 'dashboard-now' : '' ?>"><?= $event['state'] === 'ongoing' ? '지금' : '다음' ?></span>
            <time datetime="<?= e($event['startLabel']) ?>"><?= e($event['startLabel']) ?></time><strong><?= e($event['title']) ?></strong><?= lfIcon('chevron') ?>
        </a>
    <?php endif; ?>
    <?php if ($dashboard['goalReminder'] !== null): ?>
        <a class="dashboard-goal-reminder" href="/goal"><?= lfIcon('goal') ?><span>목표 ‘<?= e($dashboard['goalReminder']) ?>’ · 오늘 계획 없음</span></a>
    <?php endif; ?>

    <section class="ui-list-surface dashboard-list" aria-labelledby="dashboardToday">
        <header><h2 id="dashboardToday">오늘</h2><a href="/todo?date=<?= e($date) ?>">전체 보기 <?= lfIcon('chevron') ?></a></header>
        <?php if ($dashboard['items'] === []): ?><p class="ui-list-empty">오늘 등록한 항목이 없어요.</p><?php endif; ?>
        <?php $untimed = false; foreach ($dashboard['items'] as $item): ?>
            <?php if (!$untimed && $item['dashboardStart'] === null): $untimed = true; ?><h3>시간 미정</h3><?php endif; ?>
            <div class="dashboard-row<?= $item['isCompleted'] ? ' is-complete' : '' ?>">
                <a class="dashboard-row-detail" href="/todo?date=<?= e($date) ?>&amp;item_id=<?= $item['id'] ?>">
                    <span class="dashboard-time"><?= e($item['startLabel']) ?></span>
                    <span class="dashboard-item">
                        <span class="dashboard-item-line"><strong<?= !empty($item['isLongDuration']) ? ' class="duration-highlight"' : '' ?>><?= e($item['title']) ?></strong><?php if ($item['isRoutine']): ?><small class="dashboard-routine"><?= lfIcon('routine') ?>루틴</small><?php endif; ?></span>
                        <?php if ($item['goalTitle'] !== null): ?>
                            <small class="dashboard-item-goal" style="--dashboard-goal-color:<?= e($item['goalColor']) ?>" title="<?= e($item['goalTitle']) ?>"><?= lfIcon('goal') ?><span><?= e(mb_strimwidth($item['goalTitle'], 0, 39, '…', 'UTF-8')) ?></span></small>
                        <?php endif; ?>
                    </span>
                </a>
                <?php if ($item['todoStatus'] === 'cancelled'): ?><small class="dashboard-cancelled" aria-label="취소">X</small><?php else: ?>
                    <form action="/dashboard/status" method="post">
                        <?php if ($item['planProgress'] !== ''): ?><small class="dashboard-cancelled"><?= e($item['planProgress']) ?></small><?php endif; ?>
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                        <button class="dashboard-check" type="submit" role="checkbox" aria-checked="<?= $item['isCompleted'] ? 'true' : 'false' ?>" aria-label="<?= e($item['title']) ?> 완료" name="status" value="<?= $item['isCompleted'] ? 'pending' : 'completed' ?>">
                            <span><?= e(['pending' => '—', 'in_progress' => '·', 'completed' => 'V', 'postponed' => '→', 'external' => '○'][$item['todoStatus']] ?? '—') ?></span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <a class="dashboard-add" href="/todo?date=<?= e($date) ?>&amp;create=todo"><?= lfIcon('plus') ?>항목 추가</a>
    </section>
    <?php if (!empty($statusFlash['message'])): ?><p class="<?= $statusFlash['ok'] ? 'muted' : 'field-error' ?>" role="status"><?= e($statusFlash['message']) ?></p><?php endif; ?>

    <form class="dashboard-capture" id="pinboard-capture" method="post" action="/pinboard/capture">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="return_to" value="dashboard">
        <input type="hidden" name="open_pinboard" value="1">
        <label class="sr-only" for="pinboardCapture">빠른 기록</label>
        <textarea class="input" id="pinboardCapture" name="content" rows="1" maxlength="1000" placeholder="떠오른 거 적기…" required><?= e($captureFlash['text']) ?></textarea>
        <button type="submit" aria-label="핀보드에 저장"><?= lfIcon('pen') ?></button>
    </form>
    <?php if ($captureFlash['error'] !== ''): ?><p class="field-error" role="alert"><?= e($captureFlash['error']) ?></p><?php endif; ?>
    <?php if ($dashboard['showFinish']): ?><a class="dashboard-finish" href="<?= e($writeReview) ?>">오늘 마무리하기</a><?php endif; ?>
</main>

<dialog class="ui-standard-sheet dashboard-review-dialog" id="dashboardReview" aria-labelledby="dashboardReviewTitle">
    <div class="ui-form-sheet-header">
        <strong id="dashboardReviewTitle"><?= lfIcon('review') ?> 회고</strong>
        <form method="dialog"><button class="ui-close-button" aria-label="닫기">×</button></form>
    </div>
    <?php if ($review = $dashboard['review']): ?>
        <div class="dashboard-review-body">
            <time datetime="<?= e($review['report_date']) ?>"><?= e($review['report_date']) ?> · 발행됨</time>
            <?php foreach (['today_review' => '이어갈 것', 'today_thoughts' => '아쉬운 점', 'tomorrow_plan' => '다음 시도'] as $key => $label): ?>
                <?php if (trim((string) $review[$key]) !== ''): ?><p><strong><?= e($label) ?></strong><?= e($review[$key]) ?></p><?php endif; ?>
            <?php endforeach; ?>
            <a href="/retrospect/report?date=<?= e($review['report_date']) ?>">발행 회고 전체 보기 <?= lfIcon('chevron') ?></a>
        </div>
    <?php else: ?><p class="ui-list-empty">아직 발행한 회고가 없어요.</p><?php endif; ?>
    <a class="dashboard-review-write" href="<?= e($writeReview) ?>">오늘 회고 쓰기 <?= lfIcon('chevron') ?></a>
</dialog>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
