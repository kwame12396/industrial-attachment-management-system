<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Db;

final class Notifier
{
    public function __construct(private readonly Db $db)
    {
    }

    public function notify(int $userId, string $title, string $message, ?string $link = null, ?string $dueDate = null): void
    {
        $this->db->insert('notifications', [
            'user_id' => $userId, 'title' => $title, 'message' => $message, 'link' => $link, 'due_date' => $dueDate,
        ]);
    }

    public function notifyRole(string $role, string $title, string $message, ?string $link = null, ?string $dueDate = null): int
    {
        return $this->db->run(
            "INSERT INTO notifications (user_id, title, message, link, due_date)
             SELECT id, ?, ?, ?, ? FROM users WHERE role = ? AND status = 'active'",
            [$title, $message, $link, $dueDate, $role],
        );
    }

    public function unread(int $userId): int
    {
        return $this->db->int('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }
}
