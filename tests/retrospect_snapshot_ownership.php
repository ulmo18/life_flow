<?php
declare(strict_types=1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec((string) file_get_contents($root . '/sql/schema.sqlite.sql'));
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
$users = new App\Models\User();
foreach (['owner', 'other'] as $name) $users->create($name . '@example.invalid', password_hash('fixture', PASSWORD_DEFAULT), $name, true);
$owner = (int) $users->findByEmail('owner@example.invalid')['id'];
$other = (int) $users->findByEmail('other@example.invalid')['id'];
$db->prepare("INSERT INTO retrospect_reports (user_id, report_date, status) VALUES (?, '2026-11-15', 'submitted')")->execute([$owner]);
$reportId = (int) $db->lastInsertId();
$fixtures = [
    'INSERT INTO retrospect_report_plan_items (report_id, title_snapshot) VALUES (?, ?)',
    'INSERT INTO retrospect_report_actual_items (report_id, title_snapshot, start_index, end_index) VALUES (?, ?, 0, 1)',
    'INSERT INTO retrospect_report_routine_items (report_id, routine_name_snapshot) VALUES (?, ?)',
    "INSERT INTO retrospect_report_memo_items (report_id, content_snapshot, created_at_snapshot) VALUES (?, ?, '2026-11-15')",
    "INSERT INTO retrospect_report_milestone_items (report_id, item_type, title_snapshot, feedback_snapshot) VALUES (?, 'goal', ?, '')",
];
foreach ($fixtures as $sql) $db->prepare($sql)->execute([$reportId, 'private fixture']);
$repo = new App\Models\RetrospectRepository();
$readers = [
    fn(int $id) => $repo->listPlanItems($reportId, $id),
    fn(int $id) => $repo->listActualItems($reportId, $id, 'time'),
    fn(int $id) => $repo->listActualItems($reportId, $id, 'tag'),
    fn(int $id) => $repo->listRoutineItems($reportId, $id),
    fn(int $id) => $repo->listMemoItems($reportId, $id),
    fn(int $id) => $repo->listMilestoneItems($reportId, $id),
];
foreach ($readers as $read) {
    if (count($read($owner)) !== 1 || $read($other) !== [] || $read(0) !== []) throw new RuntimeException('Snapshot ownership check failed');
}
echo "PASS snapshot ownership for all item types and Actual sort orders\n";
