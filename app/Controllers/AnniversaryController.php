<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Models\PersonalAnniversary;
use DateTimeImmutable;

final class AnniversaryController
{
    public function save(): void
    {
        if (!Csrf::verify(is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : null)) {
            http_response_code(403);
            exit('요청이 만료되었습니다. 다시 시도해 주세요.');
        }
        $returnDate = $this->date($_POST['view_date'] ?? null) ?? date('Y-m-d');
        $mode = ($_POST['mode'] ?? '') === 'plan' ? 'plan' : 'actual';
        $repo = new PersonalAnniversary();
        $userId = (int) $_SESSION['user_id'];
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $date = $this->date($_POST['anniversary_date'] ?? null);
        if (($_POST['operation'] ?? '') === 'delete' && $id !== false) {
            $repo->delete($userId, $id);
        } elseif (($_POST['operation'] ?? '') === 'save' && $title !== '' && mb_strlen($title) <= 80 && $date !== null
            && ($id !== false || ($_POST['id'] ?? '') === '')) {
            $repo->save($userId, $id === false ? null : $id, $title, $date, ($_POST['repeats_yearly'] ?? '') === '1');
            if ($id === false) $returnDate = $date;
        } else {
            $_SESSION['errors'] = ['anniversary' => '기념일 이름과 날짜를 확인해 주세요.'];
        }
        header('Location: /calendar?date=' . $returnDate . '&mode=' . $mode, true, 303);
        exit;
    }

    private function date(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
