<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PersonalAnniversary
{
    public function forDate(int $userId, string $date): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, title, anniversary_date, repeats_yearly FROM personal_anniversaries
             WHERE user_id = :user_id AND (
                anniversary_date = :exact_date OR
                (repeats_yearly = 1 AND anniversary_date <= :through_date AND SUBSTR(anniversary_date, 6) = :month_day)
             ) ORDER BY id'
        );
        $stmt->execute(['user_id' => $userId, 'exact_date' => $date, 'through_date' => $date, 'month_day' => substr($date, 5)]);
        return $stmt->fetchAll();
    }

    public function save(int $userId, ?int $id, string $title, string $date, bool $yearly): void
    {
        $sql = $id === null
            ? 'INSERT INTO personal_anniversaries (user_id, title, anniversary_date, repeats_yearly) VALUES (:user_id, :title, :date, :yearly)'
            : 'UPDATE personal_anniversaries SET title = :title, anniversary_date = :date, repeats_yearly = :yearly WHERE id = :id AND user_id = :user_id';
        $params = ['user_id' => $userId, 'title' => $title, 'date' => $date, 'yearly' => (int) $yearly];
        if ($id !== null) $params['id'] = $id;
        Database::connection()->prepare($sql)->execute($params);
    }

    public function delete(int $userId, int $id): void
    {
        Database::connection()->prepare('DELETE FROM personal_anniversaries WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }
}
