<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class TodoSheetRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // Callers resolve ownership before using these item and template IDs.
    public function reminder(int $itemId): ?int
    {
        if (!$this->available()) return null;
        $stmt = $this->db->prepare('SELECT minutes_before FROM todo_reminder_defaults WHERE item_id = ?');
        $stmt->execute([$itemId]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (int) $value;
    }

    public function saveReminder(int $itemId, ?int $minutes): void
    {
        if ($minutes === null && !$this->available()) return;
        $this->db->prepare('DELETE FROM todo_reminder_defaults WHERE item_id = ?')->execute([$itemId]);
        if ($minutes !== null) {
            $this->db->prepare('INSERT INTO todo_reminder_defaults (item_id, minutes_before) VALUES (?, ?)')->execute([$itemId, $minutes]);
        }
    }

    public function snapshot(int $templateId): ?array
    {
        if (!$this->available()) return null;
        $stmt = $this->db->prepare('SELECT source_item_id, minutes_before, location_json FROM todo_template_snapshots WHERE template_id = ?');
        $stmt->execute([$templateId]);
        return $stmt->fetch() ?: null;
    }

    public function saveSnapshot(int $templateId, int $sourceId, ?int $minutes, ?array $location): void
    {
        $this->db->prepare('DELETE FROM todo_template_snapshots WHERE template_id = ?')->execute([$templateId]);
        $this->db->prepare('INSERT INTO todo_template_snapshots (template_id, source_item_id, minutes_before, location_json) VALUES (?, ?, ?, ?)')
            ->execute([$templateId, $sourceId, $minutes, $location === null ? null : json_encode($location, JSON_THROW_ON_ERROR)]);
    }

    public function removeSnapshotsForRoutine(int $itemId): void
    {
        if (!$this->available()) return;
        $this->db->prepare('UPDATE plan_block_templates SET deleted_at = CURRENT_TIMESTAMP
            WHERE deleted_at IS NULL AND id IN (SELECT template_id FROM todo_template_snapshots WHERE source_item_id = ?)')
            ->execute([$itemId]);
    }

    private function available(): bool
    {
        try {
            $this->db->query('SELECT item_id FROM todo_reminder_defaults WHERE 1 = 0');
            $this->db->query('SELECT template_id FROM todo_template_snapshots WHERE 1 = 0');
            return true;
        } catch (\PDOException) {
            return false;
        }
    }
}
