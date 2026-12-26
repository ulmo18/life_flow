<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/Core/helpers.php';
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) require dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
putenv('DB_CONNECTION=sqlite');
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec(file_get_contents(dirname(__DIR__) . '/sql/schema.sqlite.sql'));
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
$users = new App\Models\User();
$users->create('owner@example.invalid', password_hash('fixture', PASSWORD_DEFAULT), 'Owner', true);
$users->create('other@example.invalid', password_hash('fixture', PASSWORD_DEFAULT), 'Other', true);
$owner = (int) $users->findByEmail('owner@example.invalid')['id'];
$other = (int) $users->findByEmail('other@example.invalid')['id'];

function checkFeature(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$anniversaries = new App\Models\PersonalAnniversary();
$anniversaries->save($owner, null, '윤일', '2024-02-29', true);
$anniversaries->save($owner, null, '한 번', '2024-02-29', false);
checkFeature(count($anniversaries->forDate($owner, '2024-02-29')) === 2, 'Both types appear on their start date');
checkFeature(count($anniversaries->forDate($owner, '2028-02-29')) === 1, 'Only yearly entries recur');
checkFeature($anniversaries->forDate($owner, '2025-02-28') === [] && $anniversaries->forDate($owner, '2025-03-01') === [], 'No anniversary on neighboring days');
checkFeature($anniversaries->forDate($other, '2028-02-29') === [], 'Anniversary ownership');
$id = (int) $anniversaries->forDate($owner, '2028-02-29')[0]['id'];
$anniversaries->delete($other, $id);
checkFeature(count($anniversaries->forDate($owner, '2028-02-29')) === 1, 'Foreign delete blocked');
$anniversaries->save($owner, $id, '수정', '2024-02-29', true);
checkFeature($anniversaries->forDate($owner, '2028-02-29')[0]['title'] === '수정', 'Edit updates the original');
$anniversaries->delete($owner, $id);
checkFeature($anniversaries->forDate($owner, '2028-02-29') === [], 'Owner can delete');

$repo = new App\Models\PinboardRepository();
$service = new App\Services\PinboardService();
$originalZone = date_default_timezone_get();
date_default_timezone_set('Asia/Seoul');
$beforeCapture = gmdate('Y-m-d H:i:s');
$repo->capture($owner, 'UTC 검증', 'Asia/Seoul');
$captured = $repo->pending($owner, 1)[0];
checkFeature($captured['captured_at'] >= $beforeCapture && $captured['captured_at'] <= gmdate('Y-m-d H:i:s'), 'Capture persists UTC');
checkFeature($service->suggest($captured)['capturedLabel'] === (new DateTimeImmutable($captured['captured_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Seoul'))->format('Y-m-d H:i:s'), 'Capture converts to Seoul time once');
checkFeature($service->register($owner, (int) $captured['id'], ['type' => 'memo', 'text' => 'UTC 검증'])['saved'], 'Consume UTC test capture');
date_default_timezone_set($originalZone);
$draft = $service->suggest(['content' => '매년 2028년 2월 29일 우리 기념일', 'captured_at' => '2026-12-23 01:00:00', 'captured_timezone' => 'Asia/Seoul']);
checkFeature($draft['type'] === 'anniversary' && $draft['date'] === '2028-02-29' && $draft['repeats_yearly'] === '1', 'Anniversary suggestion with leap date and repetition');
$repo->capture($owner, $draft['text'], 'Asia/Seoul');
$entryId = (int) $repo->pending($owner, 1)[0]['id'];
try {
    $service->register($owner, $entryId, array_replace($draft, ['date' => '2027-02-29']));
    throw new RuntimeException('Invalid leap date accepted');
} catch (InvalidArgumentException) {
    checkFeature(count($repo->pending($owner, 1)) === 1, 'Invalid anniversary stays pending');
}
checkFeature($service->register($owner, $entryId, $draft)['saved'], 'Pinboard creates anniversary');
checkFeature(!$service->register($owner, $entryId, $draft)['saved'], 'Anniversary cannot be registered twice');
checkFeature(count($anniversaries->forDate($owner, '2032-02-29')) === 1, 'Pinboard anniversary is visible through Calendar lookup');
$draft = $service->suggest(['content' => '엄마 생일', 'captured_at' => '2026-12-23 01:00:00', 'captured_timezone' => 'Asia/Seoul']);
checkFeature($draft['type'] === 'anniversary' && $draft['date'] === '' && $draft['repeats_yearly'] === '0', 'Unknown date requires user input');
foreach ([14 => 85, 15 => 86, 16 => 86] as $minute => $index) {
    $draft = $service->suggest(['content' => "내일 오후 2시 {$minute}분 장보기", 'captured_at' => '2026-12-23 15:10:00', 'captured_timezone' => 'Asia/Seoul']);
    checkFeature($draft['type'] === 'plan' && $draft['date'] === '2026-12-25' && $draft['start'] === $index, 'Local date and 10-minute rounding');
}
$draft = $service->suggest(['content' => '내일 23:55 회의', 'captured_at' => '2026-12-23 01:00:00', 'captured_timezone' => 'Asia/Seoul']);
checkFeature($draft['date'] === '2026-12-25' && $draft['start'] === 0 && $draft['end'] === 6, 'Midnight rollover');
$draft = $service->suggest(['content' => '오후 2시 30분 수영 40분 동안', 'captured_at' => '2026-12-23 01:00:00', 'captured_timezone' => 'Asia/Seoul']);
checkFeature($draft['start'] === 87 && $draft['end'] === 91, 'Explicit duration beats default');
$todoService = new App\Services\TodoService();
foreach ([0, 1, 2] as $daysAgo) {
    $date = (new DateTimeImmutable())->modify("-{$daysAgo} day")->format('Y-m-d');
    checkFeature($todoService->create($owner, ['title' => '분리수거', 'date' => $date])['ok'], 'Recurring suggestion fixture');
}
$since = (new DateTimeImmutable())->modify('-29 days')->format('Y-m-d');
checkFeature($repo->shouldSuggestRecurring($owner, '분리수거', $since) && !$repo->shouldSuggestRecurring($other, '분리수거', $since), 'Recurring suggestion uses owned records');
checkFeature($todoService->createRecurring($owner, ['title' => '분리수거'])['ok'], 'Accept recurring suggestion');
checkFeature(!$repo->shouldSuggestRecurring($owner, '분리수거', $since), 'Existing template suppresses suggestion');
$goalService = new App\Services\GoalService();
$fixtureGoal = $goalService->createGoal($owner, $goalService->validateInput([
    'title' => '연결 목표', 'goal_type' => 'bucket',
], $owner)['data']);
checkFeature($fixtureGoal !== null, 'Connected Goal fixture');
$calendar = new App\Models\CalendarRepository();
$tagId = (int) $calendar->listCalendarTags($owner)[0]['id'];
foreach (array_keys(App\Services\PinboardService::TYPES) as $type) {
    $repo->capture($owner, '원문', 'Asia/Seoul');
    $row = $repo->pending($owner, 1)[0];
    $draft = ['type' => $type, 'text' => '테스트 ' . $type, 'date' => date('Y-m-d'), 'start' => 60, 'end' => 66];
    $draft += [
        'importance' => 'A', 'goal_id' => (string) $fixtureGoal,
        'calendar_tag_id' => (string) $tagId, 'memo' => '일정 메모',
        'memo_content' => '편집한 메모 본문',
    ];
    checkFeature(!$service->register($other, (int) $row['id'], $draft)['saved'], 'Foreign registration blocked');
    checkFeature($service->register($owner, (int) $row['id'], $draft)['saved'], 'Register ' . $type);
    checkFeature(!$service->register($owner, (int) $row['id'], $draft)['saved'], 'Duplicate registration blocked');
}
$dayId = (int) $calendar->getOrCreateDay($owner, date('Y-m-d'))['id'];
foreach (['테스트 todo', '테스트 plan'] as $title) {
    $items = array_values(array_filter($calendar->getDailyPlanItems($owner, $dayId, true), static fn(array $item): bool => $item['title'] === $title));
    checkFeature(count($items) === 1 && $items[0]['importance'] === 'A' && (int) $items[0]['goal_id'] === $fixtureGoal, 'Save importance and Goal for ' . $title);
}
$actual = $calendar->getActualEvents($owner, $dayId)[0];
checkFeature((int) $actual['calendar_tag_id'] === $tagId && $actual['memo'] === '일정 메모', 'Save actual tag and memo');
$memos = (new App\Models\MemoRepository())->listForDate($owner, date('Y-m-d'));
checkFeature(in_array('편집한 메모 본문', array_column($memos, 'content'), true), 'Save edited memo body');
$db->prepare('INSERT INTO pinboard_entries (user_id, content, captured_at, captured_timezone, processed_at) VALUES (?, ?, ?, ?, ?)')
    ->execute([$owner, '이전 반영 기록', '2026-01-01 00:00:00', 'Asia/Seoul', '2026-01-01 01:00:00']);
$legacy = array_values(array_filter($repo->history($owner, 'applied', 1), static fn(array $entry): bool => $entry['content'] === '이전 반영 기록'));
checkFeature(count($legacy) === 1 && $legacy[0]['target_type'] === null, 'Legacy processed entries remain in applied history');
$legacyId = (int) $legacy[0]['id'];
checkFeature(!$repo->restore($owner, $legacyId, 'deleted'), 'Applied entries cannot be restored as deleted');
$repo->capture($owner, '겹치는 일정', 'Asia/Seoul');
$row = $repo->pending($owner, 1)[0];
try {
    $service->register($owner, (int) $row['id'], ['type' => 'actual', 'text' => '겹침', 'date' => date('Y-m-d'), 'start' => 60, 'end' => 66]);
    throw new RuntimeException('Overlap accepted');
} catch (InvalidArgumentException) {
    checkFeature($repo->pending($owner, 1)[0]['content'] === '겹치는 일정', 'Rejected entry remains pending');
}
echo "PASS anniversaries and all seven pinboard destinations\n";
