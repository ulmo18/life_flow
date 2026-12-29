<?php
declare(strict_types=1);

// This test writes isolated accounts to the configured local test database.
if (getenv('LIFEFLOW_HTTP_SECURITY_TEST') !== '1' || getenv('LIFEFLOW_HTTP_TEST_DATABASE') === false) {
    fwrite(STDERR, "Set LIFEFLOW_HTTP_SECURITY_TEST=1 and LIFEFLOW_HTTP_TEST_DATABASE to the exact test database name.\n");
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/config/bootstrap.php';
$config = require $root . '/config/database.php';
if (($config['driver'] ?? '') !== 'mysql' || ($config['database'] ?? '') !== getenv('LIFEFLOW_HTTP_TEST_DATABASE')) {
    throw new RuntimeException('Configured database does not match the explicitly named MySQL test database');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
require $root . '/app/Core/helpers.php';
function httpCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function request(string $path, string $jar, ?array $body = null, bool $json = false): array {
    $curl = curl_init('http://127.0.0.1' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 15]);
    if ($body !== null) curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($body)]);
    if ($json) curl_setopt($curl, CURLOPT_HTTPHEADER, ['Accept: application/json']);
    $result = curl_exec($curl);
    if (!is_string($result)) throw new RuntimeException('Local HTTP request failed');
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    return [$status, substr($result, $size)];
}
function csrf(string $html): string {
    if (!preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/', $html, $match)) throw new RuntimeException('CSRF token not found');
    return $match[1];
}
$users = new App\Models\User();
$ids = [];
$jars = [];
date_default_timezone_set('Asia/Seoul');
try {
    $nonce = bin2hex(random_bytes(8));
    $password = bin2hex(random_bytes(16));
    foreach (['owner', 'other'] as $name) {
        $email = 'http-' . $nonce . '-' . $name . '@example.invalid';
        $users->create($email, password_hash($password, PASSWORD_DEFAULT), $name, true);
        $ids[$name] = (int) $users->findByEmail($email)['id'];
        $jar = tempnam(sys_get_temp_dir(), 'lf-cookie-');
        if ($jar === false) throw new RuntimeException('Cookie jar creation failed');
        $jars[$name] = $jar;
        [$status, $html] = request('/login', $jar);
        httpCheck($status === 200, 'Login page unavailable');
        [$status] = request('/login', $jar, ['_csrf_token' => csrf($html), 'email' => $email, 'password' => $password]);
        httpCheck($status === 302, 'Login failed');
        [$status, $html] = request('/memo', $jar);
        httpCheck($status === 200, 'Authenticated memo page unavailable');
        $tokens[$name] = csrf($html);
    }
    $calendar = new App\Models\CalendarRepository();
    [$status, $html] = request('/dashboard', $jars['owner']);
    httpCheck($status === 200 && str_contains($html, 'dashboard-status-line') && str_contains($html, 'dashboardReview')
        && !str_contains($html, 'dashboard-app-grid'), 'Dashboard shows the unified workspace');
    httpCheck(preg_match('/<textarea class="input" id="pinboardCapture"[^>]*rows="1"/', $html) === 1, 'Dashboard capture is a single field');
    $dashboardCalendar = new App\Models\CalendarRepository();
    $dashboardDate = date('Y-m-d');
    $dashboardItem = $dashboardCalendar->createDailyPlanItem($ids['owner'], $dashboardDate, 'Dashboard check fixture', 'D', null, null, null, null);
    $dashboardBlock = $dashboardCalendar->createDailyPlanBlock($ids['owner'], $dashboardItem, 18, 21);
    httpCheck($dashboardBlock !== null, 'Dashboard plan block fixture');
    $dashboardStatus = ['_csrf_token' => $tokens['owner'], 'item_id' => $dashboardItem, 'status' => 'completed'];
    [$status] = request('/dashboard/status', $jars['owner'], array_diff_key($dashboardStatus, ['_csrf_token' => true]));
    httpCheck($status === 403, 'Dashboard check requires CSRF');
    [$status] = request('/dashboard/status', $jars['owner'], $dashboardStatus);
    httpCheck($status === 303 && $dashboardCalendar->getTodoFollowup($ids['owner'], $dashboardItem)['todo_status'] === 'completed', 'Dashboard checks a scheduled item');
    [$status] = request('/dashboard/status', $jars['owner'], $dashboardStatus);
    $dashboardDay = $dashboardCalendar->findDay($ids['owner'], $dashboardDate);
    $dashboardActuals = $dashboardCalendar->getActualEvents($ids['owner'], (int) $dashboardDay['id']);
    httpCheck($status === 303 && count($dashboardActuals) === 1 && (int) $dashboardActuals[0]['daily_plan_block_id'] === $dashboardBlock, 'Repeated dashboard checks create just one linked Actual');
    [$status] = request('/pinboard/capture', $jars['owner'], ['_csrf_token' => $tokens['owner'], 'content' => 'Live feedback fixture', 'return_to' => 'dashboard', 'open_pinboard' => '1']);
    httpCheck($status === 303, 'Capture fixture');
    [$status, $html] = request('/pinboard?review=1', $jars['owner']);
    httpCheck($status === 200 && preg_match('/rows\[(\d+)\]\[selected\]/', $html, $match) === 1, 'Pinboard review form');
    [$status] = request('/pinboard/register', $jars['owner'], [
        '_csrf_token' => $tokens['owner'],
        'rows' => [$match[1] => ['type' => 'memo', 'text' => 'Edited fixture']],
    ]);
    httpCheck($status === 303, 'Unchecked review submission redirects');
    [$status, $html] = request('/pinboard?review=1', $jars['owner']);
    httpCheck($status === 200 && str_contains($html, 'Edited fixture')
        && !preg_match('/\[selected\]"[^>]*\bchecked\b/', $html), 'Unchecked review preserves choice and draft');
    [$status, $html] = request('/calendar?mode=actual', $jars['owner']);
    httpCheck($status === 200 && str_contains($html, 'data-calendar-primary="actual"'), 'Actual record action rendered');
    httpCheck(str_contains($html, 'data-calendar-ratio-dots') && str_contains($html, 'data-calendar-fab-label>추가 메뉴')
        && !str_contains($html, 'data-calendar-primary="plan"') && !str_contains($html, 'calendar-mobile-menu-action')
        && !str_contains($html, '>오늘 회고</a>') && !str_contains($html, '>이 날짜 회고</a>'), 'Calendar provides ratio indicators and the supporting add menu');
    httpCheck(str_contains($html, 'data-pinboard-quick-open') && str_contains($html, 'id="pinboardQuickSheet"'), 'Quick capture is available on Calendar');
    httpCheck(substr_count($html, 'data-header-search-toggle') === 1
        && preg_match('/class="aside-header-actions".*?href="\/settings".*?data-header-search-toggle/s', $html) === 1, 'Search sits next to aside settings');
    [$status, $body] = request('/pinboard/capture', $jars['owner'], ['content' => 'Rejected fixture'], true);
    httpCheck($status === 403 && json_decode($body, true)['ok'] === false, 'Quick capture requires CSRF');
    foreach ([" \n ", str_repeat('x', 1001)] as $invalidContent) {
        [$status, $body] = request('/pinboard/capture', $jars['owner'], ['_csrf_token' => $tokens['owner'], 'content' => $invalidContent], true);
        httpCheck($status === 422 && json_decode($body, true)['ok'] === false, 'Quick capture rejects blank and oversized records');
    }
    $quickContent = "Quick capture fixture\nSecond line";
    [$status, $body] = request('/pinboard/capture', $jars['owner'], ['_csrf_token' => $tokens['owner'], 'content' => str_replace("\n", "\r\n", $quickContent)], true);
    httpCheck($status === 201 && json_decode($body, true)['ok'] === true, 'Quick capture accepts multiple lines');
    [$status, $html] = request('/pinboard', $jars['owner']);
    httpCheck($status === 200
        && substr_count($html, '<p class="pinboard-original">' . $quickContent . '</p>') === 1
        && strpos($html, 'Quick capture fixture') < strpos($html, 'Live feedback fixture'), 'Newest capture appears first in full Pinboard');
    httpCheck(str_contains($html, 'class="daily-date-context pinboard-page-header"')
        && !str_contains($html, 'data-daily-date-picker')
        && !str_contains($html, 'id="pinboard-capture"')
        && str_contains($html, 'class="pinboard-records"'), 'Pinboard header and unframed records list');
    httpCheck(preg_match('/<h2 class="pinboard-day-heading"[^>]*><time datetime="\d{4}-\d{2}-\d{2}">/', $html) === 1
        && preg_match('/pinboard-entry-time" datetime="\d{2}:\d{2}">\d{2}:\d{2}</', $html) === 1
        && preg_match('/name="rows\[(\d+)\]\[selected\]" value="1"/', $html, $manual) === 1
        && str_contains($html, 'data-pinboard-classify-open'), 'Manual classification sheet and short timestamp');
    [$status, $html] = request('/pinboard?review=1', $jars['owner']);
    httpCheck($status === 200 && str_contains($html, 'data-pinboard-chosen')
        && str_contains($html, 'data-suggested-type'), 'Automatic classification preview and edit sheet');
    httpCheck(preg_match('/class="checkbox-row pinboard-entry-meta">\s*<input type="checkbox"[^>]*>\s*<time/', $html) === 1
        && !str_contains($html, '> 등록 선택</label>'), 'Review checkbox precedes timestamp without visible text');
    [$status, $html] = request('/pinboard?entry=' . $manual[1], $jars['owner']);
    httpCheck($status === 200 && str_contains($html, 'open data-pinboard-classify-reopen')
        && str_contains($html, 'assets/js/pages/pinboard.js?v='), 'Manual classification has a server fallback and versioned script');
    httpCheck(preg_match_all('/type="radio" name="rows\[' . $manual[1] . '\]\[type\]"[^>]*data-pinboard-type/', $html) === 7
        && str_contains($html, 'assets/js/components/time-picker.js?v=')
        && str_contains($html, 'name="rows[' . $manual[1] . '][memo_content]"'), 'Manual classification renders seven shared choices and destination controls');
    [$status] = request('/pinboard/register', $jars['owner'], [
        '_csrf_token' => $tokens['owner'],
        'classification_mode' => 'manual',
        'rows' => [$manual[1] => ['selected' => '1', 'type' => 'memo', 'memo_content' => $quickContent]],
    ]);
    httpCheck($status === 303, 'Manual classification saved');
    [$status, $html] = request('/pinboard', $jars['owner']);
    httpCheck($status === 200 && !str_contains($html, 'Quick capture fixture')
        && str_contains($html, 'Live feedback fixture'), 'Manual classification processes only the chosen entry');
    [$status, $html] = request('/pinboard?tab=history', $jars['owner']);
    httpCheck($status === 200 && str_contains($html, '<p class="pinboard-original">' . $quickContent . '</p>')
        && str_contains($html, '>반영 · 메모</small>') && !str_contains($html, 'data-pinboard-classify-open'), 'History shows original and saved classification');
    httpCheck(preg_match('/<div class="ui-menu-context">\s*<div class="daily-date-context pinboard-page-header">.*?<nav class="ui-segmented-tabs"[^>]*>(.*?)<\/nav>/s', $html, $navigation) === 1
        && substr_count($navigation[1], '<a ') === 2 && str_contains($navigation[1], 'aria-current="page">이력'), 'Header and two tabs share a sticky context');
    [$status, $html] = request('/pinboard', $jars['owner']);
    httpCheck(preg_match('/name="rows\[(\d+)\]\[selected\]" value="1"/', $html, $pending) === 1, 'Remaining pending fixture');
    [$status] = request('/pinboard/status', $jars['owner'], ['entry_id' => $pending[1], 'action' => 'deleted']);
    httpCheck($status === 403, 'Pinboard status requires CSRF');
    foreach (['cancelled', 'deleted'] as $outcome) {
        [$status] = request('/pinboard/status', $jars['owner'], [
            '_csrf_token' => $tokens['owner'], 'entry_id' => $pending[1], 'action' => $outcome,
        ]);
        httpCheck($status === 303, 'Status transition redirects');
        [$status, $html] = request('/pinboard?tab=history', $jars['owner']);
        httpCheck($status === 200 && str_contains($html, 'Live feedback fixture') && str_contains($html, 'Quick capture fixture')
            && str_contains($html, 'value="restore_' . $outcome . '"'), 'Dismissed and applied entries share the history list');
        [$status, $html] = request('/pinboard?tab=history', $jars['other']);
        httpCheck($status === 200 && !str_contains($html, 'Live feedback fixture'), 'History is account scoped');
        [$status, $html] = request('/pinboard', $jars['owner']);
        httpCheck($status === 200 && str_contains($html, 'class="ui-list-surface ui-empty-state"')
            && !str_contains($html, 'Live feedback fixture'), 'Current list shows the shared empty state');
        [$status] = request('/pinboard/status', $jars['owner'], [
            '_csrf_token' => $tokens['owner'], 'entry_id' => $pending[1], 'action' => 'restore_' . $outcome,
        ]);
        httpCheck($status === 303, 'Restore redirects');
        [$status, $html] = request('/pinboard', $jars['owner']);
        httpCheck($status === 200 && str_contains($html, 'Live feedback fixture'), 'Restored entry returns to current list');
    }
    date_default_timezone_set('Asia/Seoul');
    $today = date('Y-m-d');
    $yesterday = (new DateTimeImmutable('yesterday'))->format('Y-m-d');
    $publicationStarted = gmdate('Y-m-d H:i:s');
    $retrospect = new App\Services\RetrospectService();
    httpCheck($retrospect->publish($ids['owner'], $yesterday, [
        'today_review' => 'Fixture', 'today_thoughts' => '', 'tomorrow_plan' => 'Selected Try fixture',
    ]), 'Publish Try fixture');
    $report = (new App\Models\RetrospectRepository())->findReport($ids['owner'], $yesterday);
    httpCheck($report['submitted_at'] >= $publicationStarted && $report['submitted_at'] <= gmdate('Y-m-d H:i:s'), 'First publication is persisted in UTC');
    [$status, $html] = request('/calendar?mode=plan&date=' . $today, $jars['owner']);
    httpCheck($status === 200 && str_contains($html, 'data-calendar-try-line="Selected Try fixture"'), 'Previous Try can prefill To-do');
    $todo = (new App\Services\TodoService())->create($ids['owner'], ['title' => 'Placement fixture', 'date' => $today]);
    httpCheck($todo['ok'], 'Create unplaced To-do');
    [$status, $html] = request('/todo?date=' . $today, $jars['owner']);
    httpCheck($status === 200 && str_contains($html, 'place_item=' . $todo['item']['id']), 'Unplaced To-do links to its Schedule placement');
    $memoRepo = new App\Models\MemoRepository();
    $date = '2026-11-16';
    $event = $calendar->createActualEvent($ids['owner'], $date, 'private-http-' . $nonce, 'timed', 60, 66, null, null, 'private memo');
    $memo = $memoRepo->create($ids['owner'], 'private-http-' . $nonce);
    httpCheck($event !== null && $memo !== null, 'Fixture creation failed');
    [$status, $html] = request('/calendar?date=' . $date, $jars['other']);
    httpCheck($status === 200 && !str_contains($html, 'private-http-' . $nonce), 'Other user can see event');
    [$status, $html] = request('/memo', $jars['other']);
    httpCheck($status === 200 && !str_contains($html, 'private-http-' . $nonce), 'Other user can see memo');
    [$status, $body] = request('/calendar/event/tag', $jars['other'], ['_csrf_token' => $tokens['other'], 'event_id' => $event, 'calendar_tag_id' => '']);
    httpCheck($status === 422 && (json_decode($body, true)['ok'] ?? true) === false, 'Other user can edit event tag');
    request('/calendar/event/delete', $jars['other'], ['_csrf_token' => $tokens['other'], 'event_id' => $event, 'date' => $date]);
    request('/memo/update', $jars['other'], ['_csrf_token' => $tokens['other'], 'memo_id' => $memo, 'content' => 'changed', 'type' => 'short']);
    request('/memo/delete', $jars['other'], ['_csrf_token' => $tokens['other'], 'memo_id' => $memo, 'type' => 'short']);
    $day = $calendar->findDay($ids['owner'], $date);
    httpCheck(count($calendar->getActualEvents($ids['owner'], (int) $day['id'])) === 1, 'Other user deleted event');
    httpCheck(($memoRepo->listActive($ids['owner'], 'short')[0]['content'] ?? '') === 'private-http-' . $nonce, 'Other user changed memo');
    [$status, $body] = request('/calendar/event/tag', $jars['owner'], ['_csrf_token' => 'invalid', 'event_id' => $event, 'calendar_tag_id' => '']);
    httpCheck($status === 403 && (json_decode($body, true)['ok'] ?? true) === false, 'Invalid CSRF response status ' . $status);
    foreach (['/todo/status', '/routine/toggle', '/retrospect/draft', '/goal', '/plan/block-template/update', '/plan/block-template/enabled', '/plan/block-template/delete', '/tags', '/settings/theme'] as $path) {
        [$status, $body] = request($path, $jars['owner'], ['_csrf_token' => 'invalid'], true);
        httpCheck($status === 403 && (json_decode($body, true)['ok'] ?? true) === false, 'Invalid CSRF response for ' . $path . ': ' . $status);
    }
    request('/calendar/event/delete', $jars['owner'], ['_csrf_token' => $tokens['owner'], 'event_id' => $event, 'date' => $date]);
    httpCheck($calendar->getActualEvents($ids['owner'], (int) $day['id']) === [], 'Owner cannot delete own event');
    echo "PASS MySQL HTTP account isolation and CSRF\n";
} finally {
    foreach ($ids as $id) $users->deactivateById($id);
    foreach ($jars as $jar) @unlink($jar);
}
