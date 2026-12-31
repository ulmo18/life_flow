<?php
declare(strict_types=1);

$root = dirname(__DIR__);
putenv('DB_CONNECTION=sqlite');
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
require $root . '/app/Core/helpers.php';
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec((string) file_get_contents($root . '/sql/schema.sqlite.sql'));
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$users = new App\Models\User();
foreach (['owner', 'other'] as $name) $users->create($name . '@example.invalid', password_hash('fixture', PASSWORD_DEFAULT), $name, true);
$owner = (int) $users->findByEmail('owner@example.invalid')['id'];
$other = (int) $users->findByEmail('other@example.invalid')['id'];
$now = new DateTimeImmutable('2026-11-13 12:20:00', new DateTimeZone('Asia/Seoul'));
$service = new App\Services\DashboardService();
$empty = $service->getData($owner, $now);
check($empty['total'] === 0 && $empty['items'] === [] && $empty['nearestEvent'] === null && !$empty['showFinish'], 'Empty dashboard');
check((int) $db->query('SELECT COUNT(*) FROM calendar_days')->fetchColumn() === 0, 'Dashboard never creates a calendar day');
$calendar = new App\Models\CalendarRepository();
$done = $calendar->createDailyPlanItem($owner, '2026-11-13', '완료', 'D', null, null, null, null);
$calendar->updateTodoStatus($owner, $done, 'completed');
$calendar->createDailyPlanItem($owner, '2026-11-13', '진행 계획', 'D', null, 72, 78, null);
$calendar->createDailyPlanItem($other, '2026-11-13', '다른 사용자', 'D', null, 72, 78, null);
$actual = $calendar->createActualEvent($owner, '2026-11-13', '진행 실제', 'timed', 73, 75, null, null, '');
$calendar->createActualEvent($owner, '2026-11-13', '시간 없는 기록', 'unscheduled', null, null, null, null, '');
$routines = new App\Models\RoutineRepository();
$routine = $routines->create($owner, null, '오늘 루틴', '2026-11-13', 7, false, null);
$routines->cycleLogState($owner, $routine, '2026-11-13');
$routines->create($owner, null, '내일 루틴', '2026-11-14', 7, false, null);
$data = $service->getData($owner, $now);
check($data['total'] === 2 && $data['done'] === 1, 'Counts match dated Todo source and exclude other users');
check(array_column($data['items'], 'title') === ['진행 계획', '완료'], 'Timed tasks precede untimed tasks');
check($data['nearestEvent']['title'] === '진행 실제' && $data['nearestEvent']['state'] === 'ongoing', 'Ongoing Actual wins overlapping Plan');
$calendar->softDeleteEvent($owner, $actual);
check($service->getData($owner, $now)['nearestEvent']['title'] === '진행 계획', 'Plan endpoint is available and deleted Actual excluded');
$reports = new App\Models\RetrospectRepository();
$reports->saveDraft($owner, '2026-11-13', ['today_review'=>'draft', 'today_thoughts'=>'', 'tomorrow_plan'=>'']);
check($service->getData($owner, $now)['review'] === null, 'Draft is not a published review');
$db->prepare("UPDATE retrospect_reports SET status = 'submitted' WHERE user_id = ?")->execute([$owner]);
check($service->getData($owner, $now)['review']['today_review'] === 'draft', 'Published review preview');
$nearest = new ReflectionMethod(App\Services\DashboardService::class, 'nearestEvent');
$events = [['id'=>1,'kind'=>'plan','title'=>'past','start'=>60,'end'=>66], ['id'=>2,'kind'=>'plan','title'=>'future','start'=>78,'end'=>84]];
check($nearest->invoke($service, $events, 12*3600)['title'] === 'future', 'Equal distance prefers upcoming');
$events[] = ['id'=>3,'kind'=>'actual','title'=>'all day','start'=>0,'end'=>144];
check($nearest->invoke($service, $events, 23*3600)['endLabel'] === '24:00', 'Midnight boundary');
$local = $service->getData($owner, new DateTimeImmutable('2026-11-14 00:05:00', new DateTimeZone('Pacific/Kiritimati')));
check($local['date'] === '2026-11-14' && $local['total'] === 0, 'User-local date boundary');

$today = date('Y-m-d');
$todos = new App\Services\TodoService();
$routineItem = $todos->create($owner, ['title' => '오늘 반복', 'date' => $today, 'is_routine' => '1']);
check($routineItem['ok'], 'Routine fixture');
$timed = $calendar->createDailyPlanItem($owner, $today, '시간 있음', 'D', null, null, null, null);
$firstBlock = $calendar->createDailyPlanBlock($owner, $timed, 9, 12);
$secondBlock = $calendar->createDailyPlanBlock($owner, $timed, 18, 21);
check($firstBlock !== null && $secondBlock !== null, 'Plan fixtures');
$untimed = $calendar->createDailyPlanItem($owner, $today, '시간 미정', 'D', null, null, null, null);
$dayId = (int) $calendar->findDay($owner, $today)['id'];
$conflicting = $calendar->createActualEvent($owner, $today, '겹치는 실제', 'timed', 18, 21, null, null, '');
check(!$service->changeStatus($owner, $timed, 'completed')['ok'], 'Overlapping actual prevents completion');
check(count($calendar->getActualEvents($owner, $dayId)) === 1 && $calendar->getTodoFollowup($owner, $timed)['todo_status'] === 'pending', 'Conflict rolls back earlier blocks and status');
$calendar->softDeleteEvent($owner, $conflicting);
check(!$service->changeStatus($other, $timed, 'completed')['ok'], 'Other account cannot complete item');
check($service->changeStatus($owner, $timed, 'completed')['ok'] && $service->changeStatus($owner, $timed, 'completed')['ok'], 'Timed completion is idempotent');
$actuals = $calendar->getActualEvents($owner, $dayId);
check(array_map('intval', array_column($actuals, 'daily_plan_block_id')) === [$firstBlock, $secondBlock], 'Copies both blocks with links');
$originalActualIds = array_column($actuals, 'id');
check((int) $db->query('SELECT COUNT(*) FROM calendar_events WHERE daily_plan_block_id IS NOT NULL AND daily_plan_item_id IS NOT NULL')->fetchColumn() === 0, 'Actual stores only the plan block link');
check($service->changeStatus($owner, $timed, 'pending')['ok'], 'Completion can be undone');
$detached = $calendar->getActualEvents($owner, $dayId);
check(array_column($detached, 'id') === $originalActualIds && array_column($detached, 'daily_plan_block_id') === [null, null], 'Undo preserves actuals and detaches both plans');
check(array_column($calendar->getDailyPlanBlocks($owner, $timed), 'manual_status') === ['pending', 'pending'], 'Undo resets both completed plans');
check($calendar->updateDailyPlanBlockStatus($owner, $firstBlock, 'completed'), 'Individual plan can complete without an actual link');
$siblings = $calendar->getDailyPlanBlocks($owner, $timed);
check(array_column($siblings, 'manual_status') === ['completed', 'pending'], 'Sibling plan stays pending');
check($calendar->getTodoFollowup($owner, $timed)['todo_status'] === 'in_progress', 'One finished plan derives partial status');
$partial = array_column($todos->getDateData($owner, $today)['items'], null, 'id')[$timed];
check($partial['planProgress'] === '1/2' && !$partial['isLongDuration'], 'Partial count and no highlight for two separate 30-minute plans');
check($service->changeStatus($owner, $timed, 'completed')['ok'], 'Dashboard can finish remaining plan');
$relinked = $calendar->getActualEvents($owner, $dayId);
check(array_column($relinked, 'id') === $originalActualIds && array_map('intval', array_column($relinked, 'daily_plan_block_id')) === [$firstBlock, $secondBlock], 'Re-completion reuses actuals by exact range and title');
check($service->changeStatus($owner, $untimed, 'completed')['ok'] && count($calendar->getActualEvents($owner, $dayId)) === 2, 'Untimed completion creates no actual');
check($service->changeStatus($owner, $untimed, 'cancelled')['ok'] && count($calendar->getActualEvents($owner, $dayId)) === 2, 'Cancellation creates no actual');
$todayData = $service->getData($owner);
check(count(array_filter($todayData['items'], static fn(array $item): bool => $item['isRoutine'])) === 1, 'Today includes one routine occurrence');
$goalService = new App\Services\GoalService();
$goal = $goalService->createGoal($owner, $goalService->validateInput(['title' => '오늘 목표', 'goal_type' => 'bucket'], $owner)['data']);
check($service->getData($owner)['goalReminder'] === '오늘 목표', 'Unplanned goal gets a reminder');
$goalItem = $calendar->createDailyPlanItem($owner, $today, '목표 연결 작업', 'D', $goal, null, null, null);
check($calendar->createDailyPlanBlock($owner, $goalItem, 32, 34) !== null, 'Goal plan fixture');
check($service->getData($owner)['goalReminder'] === null, 'Scheduled goal has no reminder');
check($service->getData($owner, new DateTimeImmutable($today . ' 21:00'))['showFinish'], 'Evening closing link');
$sixtyMinuteItem = $calendar->createDailyPlanItem($owner, $today, '60-minute plan', 'B', null, null, null, null);
$longBlock = $calendar->createDailyPlanBlock($owner, $sixtyMinuteItem, 40, 46);
$cancelledBlock = $calendar->createDailyPlanBlock($owner, $sixtyMinuteItem, 47, 50);
check(array_column($todos->getDateData($owner, $today)['items'], null, 'id')[$sixtyMinuteItem]['isLongDuration'], 'Exactly 60 minutes is highlighted');
check($calendar->updateDailyPlanBlockStatus($owner, $cancelledBlock, 'cancelled'), 'Sibling can be cancelled independently');
check($service->changeStatus($owner, $sixtyMinuteItem, 'completed')['ok'], 'Dashboard skips cancelled sibling');
check(array_column($calendar->getDailyPlanBlocks($owner, $sixtyMinuteItem), 'manual_status') === ['completed', 'cancelled'], 'Completion preserves cancelled status');
check($calendar->deleteDailyPlanItem($owner, $sixtyMinuteItem), 'Todo can be deleted');
check(!in_array($longBlock, array_map('intval', array_column($calendar->getDailyPlanBlocksForDay($owner, $dayId), 'daily_plan_block_id')), true), 'Deleting Todo also deletes placed blocks');
$preserved = array_values(array_filter($calendar->getActualEvents($owner, $dayId), static fn(array $event): bool => $event['title'] === '60-minute plan'));
check(count($preserved) === 1 && $preserved[0]['daily_plan_block_id'] === null && $preserved[0]['daily_plan_item_id'] === null, 'Deletion preserves the actual as independent');
$mixedItem = $calendar->createDailyPlanItem($owner, $today, 'Mixed completion', 'B', null, null, null, null);
$copiedBlock = $calendar->createDailyPlanBlock($owner, $mixedItem, 52, 55);
$uncopiedBlock = $calendar->createDailyPlanBlock($owner, $mixedItem, 57, 60);
$existingCopy = $calendar->createActualFromDailyPlanBlock($owner, $today, $copiedBlock, 53, 56);
check($existingCopy !== null && $calendar->getTodoFollowup($owner, $mixedItem)['todo_status'] === 'pending', 'Plan copy leaves the Todo pending');
check($service->changeStatus($owner, $mixedItem, 'completed')['ok'], 'Dashboard can complete with one pre-linked block');
$mixedActuals = array_values(array_filter($calendar->getActualEvents($owner, $dayId), static fn(array $event): bool => in_array((int) $event['daily_plan_block_id'], [$copiedBlock, $uncopiedBlock], true)));
check(count($mixedActuals) === 2 && (int) $mixedActuals[0]['id'] === $existingCopy, 'Dashboard skips the already-copied block');
$futureDate = date('Y-m-d', strtotime('+1 day'));
$laterDate = date('Y-m-d', strtotime('+2 days'));
$futureItem = $calendar->createDailyPlanItem($owner, $futureDate, 'Postpone future plan', 'B', null, 60, 66, null);
check(count($calendar->getDailyPlanBlocks($owner, $futureItem)) === 1, 'Future plan fixture with legacy range columns');
check($calendar->updateTodoStatus($owner, $futureItem, 'postponed'), 'Postpone succeeds');
$carryover = array_column($calendar->listTodoCarryovers($owner, $laterDate), 'registered_item_id', 'id')[$futureItem] ?? null;
$carryover = $carryover === null ? null : (int) $carryover;
check($carryover !== null && $calendar->getDailyPlanBlocks($owner, $futureItem) === [] && $calendar->getDailyPlanBlocks($owner, $carryover) === [], 'Postpone deletes only future plan and makes next-day untimed item');
check($calendar->getDailyPlanItemForCompletion($owner, $futureItem)['start_index'] === null, 'Removed Plan cannot be restored by the legacy range backfill');
check($calendar->updateTodoStatus($owner, $futureItem, 'postponed')
    && (int) (array_column($calendar->listTodoCarryovers($owner, $laterDate), 'registered_item_id', 'id')[$futureItem] ?? 0) === $carryover, 'Retry does not duplicate next-day item');
$pastDate = date('Y-m-d', strtotime('-1 day'));
$pastItem = $calendar->createDailyPlanItem($owner, $pastDate, 'Postpone past plan', 'B', null, null, null, null);
$pastBlock = $calendar->createDailyPlanBlock($owner, $pastItem, 60, 66);
check($pastBlock !== null && $calendar->updateTodoStatus($owner, $pastItem, 'postponed'), 'Historical postponed fixture');
check(count($calendar->getDailyPlanBlocks($owner, $pastItem)) === 1, 'Already started historical blocks stay on the original day');
$progressItem = $calendar->createDailyPlanItem($owner, $pastDate, 'Carry in progress', 'B', null, 70, 76, null);
check($calendar->updateTodoStatus($owner, $progressItem, 'in_progress'), 'Progress carryover fixture');
$registered = $todos->registerCarryover($owner, ['source_item_id' => (string) $progressItem]);
check($registered['ok'] && $calendar->getDailyPlanBlocks($owner, (int) $registered['itemId']) === []
    && count($calendar->getDailyPlanBlocks($owner, $progressItem)) === 1, 'Explicit progress carryover keeps the original plan and copies no time');
$agendaTodo = $todos->create($owner, ['title' => 'Agenda multiple', 'date' => $futureDate, 'plan_start' => ['36', '45'], 'plan_end' => ['42', '48'], 'plan_reminder' => '10']);
check($agendaTodo['ok'] && count($calendar->getDailyPlanBlocks($owner, $agendaTodo['item']['id'])) === 2, 'Agenda creates multiple ranges together');
foreach ($calendar->getDailyPlanBlocks($owner, $agendaTodo['item']['id']) as $plan) {
    $reminder = $calendar->getPlanBlockReminder($owner, (int) $plan['id']);
    check((int) $reminder['reminder_enabled'] === 1 && (int) $reminder['reminder_minutes_before'] === 10, 'Selected lead is persisted for each Plan');
}
$conflict = $todos->create($owner, ['title' => 'Agenda overlap', 'date' => $futureDate, 'plan_start' => ['18', '36'], 'plan_end' => ['21', '42']]);
check(!$conflict['ok'] && !in_array('Agenda overlap', array_column($todos->getDateData($owner, $futureDate)['items'], 'title'), true), 'Conflicting later range rolls back the whole item');
$someday = $todos->create($owner, ['title' => 'Agenda someday', 'date' => $today, 'date_mode' => 'someday']);
check($someday['ok'] && $someday['date'] === null && array_column($todos->getAgenda($owner, $today)['someday'], 'title') === ['Agenda someday'], 'Someday remains unlisted on the dated agenda');
check($todos->getAgenda($other, $today)['someday'] === [], 'Someday is account scoped');
check(in_array('Agenda multiple', array_column($todos->getAgenda($owner, $today)['upcoming'][$futureDate], 'title'), true), 'Future item appears under its date');
check(!$todos->create($owner, ['title' => 'Invalid someday', 'date_mode' => 'someday', 'plan_start' => ['36'], 'plan_end' => ['42']])['ok'], 'Someday requires a date before time placement');
check($todos->updateToday($owner, ['daily_plan_item_id' => (string) $someday['item']['id'], 'title' => 'Agenda someday', 'schedule_someday_for' => $futureDate])['ok']
    && $todos->getAgenda($owner, $today)['someday'] === [], 'Someday can be assigned to a date through the editor');
$agendaId = $agendaTodo['item']['id'];
$originalPlans = $calendar->getDailyPlanBlocks($owner, $agendaId);
$originalBlock = (int) $originalPlans[0]['id'];
$futureActual = $calendar->createActualFromDailyPlanBlock($owner, $futureDate, $originalBlock, 36, 42);
$move = ['daily_plan_item_id' => $agendaId, 'source_date' => $futureDate, 'destination' => 'today'];
check(!$todos->moveAgenda($other, $move)['ok'], 'Moving requires ownership');
$moveReceipt = null;
check($todos->moveAgenda($owner, $move, $moveReceipt)['ok'] && !$todos->moveAgenda($owner, $move)['ok'], 'Move succeeds once even if the original request is retried');
check($calendar->getTodoFollowup($owner, $agendaId)['calendar_date'] === $today && $calendar->getDailyPlanBlocks($owner, $agendaId) === [], 'Today keeps the same untimed Todo ID');
$futureDayId = (int) $calendar->findDay($owner, $futureDate)['id'];
check(in_array($originalBlock, array_map('intval', array_column($calendar->getDailyPlanBlocksForDay($owner, $futureDayId), 'daily_plan_block_id')), true), 'Original plan is still present on its date');
check($futureActual !== null && (int) $calendar->getActualEvents($owner, $futureDayId)[0]['daily_plan_block_id'] === $originalBlock, 'Original Actual link is preserved');
check(!$todos->undoAgendaMove($other, $moveReceipt) && $todos->undoAgendaMove($owner, $moveReceipt)
    && !$todos->undoAgendaMove($owner, $moveReceipt), 'Undo is scoped to the owner and can be used once');
check($calendar->getTodoFollowup($owner, $agendaId)['calendar_date'] === $futureDate
    && (int) $calendar->getDailyPlanBlocks($owner, $agendaId)[0]['id'] === $originalBlock
    && (int) $calendar->getActualEvents($owner, $futureDayId)[0]['daily_plan_block_id'] === $originalBlock, 'Undo restores original plan and Actual links');
$somedayId = $someday['item']['id'];
check($todos->moveAgenda($owner, ['daily_plan_item_id' => $somedayId, 'source_date' => $futureDate, 'destination' => 'someday'])['ok'], 'Clearing the upcoming date returns it to Someday');
check(array_column($todos->getReviewAgenda($owner, $today)['someday'], 'id') == [$somedayId], 'Open Someday items are included in review');
$undated = App\Models\CalendarRepository::SOMEDAY_DATE;
check($todos->moveAgenda($owner, ['daily_plan_item_id' => $somedayId, 'source_date' => $undated, 'destination' => 'today'])['ok']
    && $todos->moveAgenda($owner, ['daily_plan_item_id' => $somedayId, 'source_date' => $today, 'destination' => 'upcoming', 'target_date' => $futureDate])['ok']
    && $todos->moveAgenda($owner, ['daily_plan_item_id' => $somedayId, 'source_date' => $futureDate, 'destination' => 'someday'])['ok'], 'Undated, today and future destinations can be changed');
$oldDate = date('Y-m-d', strtotime('-3 days'));
$carryId = $calendar->createDailyPlanItem($owner, $oldDate, 'Three-day carryover', 'A', null, null, null, null);
foreach ([-2, -1, 0] as $offset) {
    check($calendar->updateTodoStatus($owner, $carryId, 'postponed'), 'Carryover fixture can be postponed');
    $carryDate = date('Y-m-d', strtotime("$offset days"));
    $candidates = array_column($calendar->listTodoCarryovers($owner, $carryDate), 'registered_item_id', 'id');
    $carryId = (int) $candidates[$carryId];
}
check(in_array($carryId, array_column($todos->getReviewAgenda($owner, $today)['carried'], 'id'), true), 'Three-day carryover is included in daily review');
$favoriteSource = $todos->create($owner, ['title' => 'Snapshot source', 'date' => $today, 'agenda_form' => '1',
    'plan_reminder' => '10', 'plan_start' => ['65'], 'plan_end' => ['68'],
    'location_json' => '{"name":"Library","address":"Main Street","lat":37.5,"lng":127}']);
check($favoriteSource['ok'], 'Sheet saves an untimed task with a pending reminder');
$favoriteId = $favoriteSource['item']['id'];
check($calendar->getDailyPlanBlocks($owner, $favoriteId) === [], 'Sheet never creates a plan');
check(!$todos->saveFavorite($other, ['daily_plan_item_id' => $favoriteId])['ok'], 'Another account cannot snapshot');
check($todos->saveFavorite($owner, ['daily_plan_item_id' => $favoriteId])['ok'], 'Snapshot saves');
$duplicate = $todos->saveFavorite($owner, ['daily_plan_item_id' => $favoriteId]);
check(!$duplicate['ok'] && isset($duplicate['replaceId']), 'Duplicate requires confirmation');
$draftSnapshot = $todos->saveFavorite($owner, ['daily_plan_item_id' => $favoriteId, 'title' => 'Draft snapshot', 'importance' => 'A']);
check($draftSnapshot['ok'] && $calendar->getTodoFollowup($owner, $favoriteId)['title'] === 'Snapshot source', 'Current sheet values can be snapshotted without editing the original');
check($todos->updateToday($owner, ['daily_plan_item_id' => $favoriteId, 'title' => 'Changed source', 'sheet_edit' => '1',
    'date' => $today, 'plan_reminder' => '30', 'location_json' => 'null'])['ok'], 'Editing source is independent');
$copied = $todos->create($owner, ['plan_block_template_id' => $duplicate['replaceId'], 'date' => $laterDate]);
check($copied['ok'] && $copied['item']['title'] === 'Snapshot source' && $copied['date'] === $laterDate, 'Snapshot copies to viewed date');
$copyId = $copied['item']['id'];
check((new App\Models\LocationRepository())->find($owner, 'todo', $copyId)['name'] === 'Library', 'Snapshot preserves location');
check($calendar->getDailyPlanBlocks($owner, $copyId) === [], 'Snapshot copy has no plan');
$placement = $calendar->createDailyPlanBlock($owner, $copyId, 96, 102);
check($placement !== null && (int) $calendar->getPlanBlockReminder($owner, $placement)['reminder_minutes_before'] === 10, 'Reminder attaches on placement');
check($todos->updateToday($owner, ['daily_plan_item_id' => $favoriteId, 'title' => 'Changed source', 'sheet_edit' => '1',
    'date' => $today, 'is_routine' => '1'])['ok'], 'Converting to a routine preserves source identity');
check(!$todos->saveFavorite($owner, ['daily_plan_item_id' => $favoriteId])['ok']
    && !in_array($duplicate['replaceId'], array_map('intval', array_column((new App\Models\PlanBlockTemplateRepository())->listForUser($owner), 'id')), true), 'Routine cannot retain a snapshot');
echo "PASS dashboard list, review, ownership, time order, completion and rollback\n";
