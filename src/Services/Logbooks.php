<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\UserError;
use App\Domain\User;
use App\Domain\WeekPlan;

final class Logbooks
{
    public function __construct(private readonly Db $db, private readonly Notifier $notifier)
    {
    }

    /** @return array<int, array<string, mixed>> keyed by week number */
    public function byWeek(int $studentId): array
    {
        $rows = $this->db->all(
            'SELECT l.*, u.full_name AS reviewer FROM logbooks l LEFT JOIN users u ON u.id = l.reviewed_by WHERE l.student_id = ? ORDER BY l.week_number',
            [$studentId],
        );

        return array_column($rows, null, 'week_number');
    }

    /**
     * @param array<string, mixed> $placement
     * @param array<int, array<string, mixed>> $entries
     * @return list<array{number: int, start: string, end: string, state: string, label: string}>
     */
    public static function plan(array $placement, array $entries): array
    {
        $statuses = array_map(static fn (array $entry): string => (string) $entry['status'], $entries);

        return WeekPlan::build((string) $placement['start_date'], (int) $placement['weeks'], $statuses, date('Y-m-d'));
    }

    /**
     * @param array<string, mixed>|null $placement
     * @return array{number: int, start: string, end: string, state: string, label: string}
     */
    public function editableWeek(?array $placement, int $studentId, int $week): array
    {
        if ($placement === null || $placement['status'] !== 'confirmed') {
            throw new UserError('Logbooks open once your placement is confirmed.');
        }
        $plan = self::plan($placement, $this->byWeek($studentId));
        $entry = $plan[$week - 1] ?? throw new UserError('That week is not part of your placement.');
        if ($entry['state'] === 'upcoming') {
            throw new UserError("Week {$week} has not started yet.");
        }
        if ($entry['state'] === 'reviewed') {
            throw new UserError("Week {$week} has been verified and can no longer be changed.");
        }

        return $entry;
    }

    public function save(User $student, int $week, string $activities, string $challenges, string $plans, bool $submit): void
    {
        $this->db->transaction(function () use ($student, $week, $activities, $challenges, $plans, $submit): void {
            $current = $this->db->one('SELECT status FROM logbooks WHERE student_id = ? AND week_number = ? FOR UPDATE', [$student->profileId, $week]);
            if (($current['status'] ?? '') === 'reviewed') {
                throw new UserError("Week {$week} has been verified and can no longer be changed.");
            }
            $status = $submit ? 'submitted' : 'draft';
            $submittedAt = $submit ? date('Y-m-d H:i:s') : null;
            $this->db->run(
                'INSERT INTO logbooks (student_id, week_number, activities, challenges, plans, status, submitted_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE activities = VALUES(activities), challenges = VALUES(challenges), plans = VALUES(plans), status = VALUES(status), submitted_at = VALUES(submitted_at)',
                [$student->profileId, $week, $activities, $challenges, $plans, $status, $submittedAt],
            );
            if ($submit) {
                $supervisors = $this->db->all(
                    "SELECT i.user_id FROM allocations a JOIN industrial_supervisors i ON i.organization_id = a.organization_id
                     JOIN users u ON u.id = i.user_id WHERE a.student_id = ? AND u.status = 'active'",
                    [$student->profileId],
                );
                foreach ($supervisors as $supervisor) {
                    $this->notifier->notify((int) $supervisor['user_id'], "Week {$week} logbook to review", "{$student->name} submitted their week {$week} logbook.", "/students/{$student->profileId}");
                }
            }
        });
    }

    /** @param array<string, mixed> $logbook */
    public function review(array $logbook, User $reviewer, bool $verify, string $comment): void
    {
        $changed = $this->db->run(
            "UPDATE logbooks SET status = ?, supervisor_comment = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ? AND status = 'submitted'",
            [$verify ? 'reviewed' : 'returned', $comment, $reviewer->id, date('Y-m-d H:i:s'), $logbook['id']],
        );
        if ($changed === 0) {
            throw new UserError('That logbook is not waiting for review.');
        }
        $userId = $this->db->int('SELECT user_id FROM students WHERE id = ?', [$logbook['student_id']]);
        $week = (int) $logbook['week_number'];
        $this->notifier->notify(
            $userId,
            $verify ? "Week {$week} verified" : "Week {$week} returned",
            $verify ? 'Your supervisor verified this logbook.' : 'Your supervisor asked for changes. Read the comment, then submit it again.',
            "/logbook/{$week}",
        );
    }
}
