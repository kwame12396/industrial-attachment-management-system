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

        return WeekPlan::build((string) $placement['start_date'], (int) $placement['weeks'], $statuses, date('Y-m-d'), $placement['status'] === 'completed');
    }

    /**
     * @param array<string, mixed>|null $placement
     * @return array{number: int, start: string, end: string, state: string, label: string}
     */
    public function editableWeek(?array $placement, int $studentId, int $week): array
    {
        if ($placement !== null && $placement['status'] === 'completed') {
            throw new UserError('Your placement is complete, so its logbooks are closed.');
        }
        if ($placement === null) {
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

    /**
     * Changes whenever the text does, so a reviewer cannot approve something they have not read.
     *
     * @param array<string, mixed> $logbook
     */
    public static function version(array $logbook): string
    {
        return hash('sha256', json_encode([$logbook['activities'], $logbook['challenges'], $logbook['plans']], JSON_THROW_ON_ERROR));
    }

    public function save(User $student, int $week, string $activities, string $challenges, string $plans, bool $submit): void
    {
        $this->db->transaction(function () use ($student, $week, $activities, $challenges, $plans, $submit): void {
            // Locked so that a logbook cannot be submitted while the placement is being marked complete.
            $placement = $this->db->one('SELECT status FROM allocations WHERE student_id = ? FOR UPDATE', [$student->profileId]);
            if (($placement['status'] ?? '') !== 'confirmed') {
                throw new UserError('Your placement is not open for logbooks.');
            }
            $current = $this->db->one('SELECT status FROM logbooks WHERE student_id = ? AND week_number = ? FOR UPDATE', [$student->profileId, $week]);
            if (($current['status'] ?? '') === 'reviewed') {
                throw new UserError("Week {$week} has been verified and can no longer be changed.");
            }
            $before = (string) ($current['status'] ?? '');
            if (!$submit && $before === 'submitted') {
                throw new UserError("Week {$week} is already with your supervisor. Submit it again to send your changes.");
            }
            // A returned week stays returned until it is submitted again, so it never drops off anyone's list.
            $status = $submit ? 'submitted' : ($before === 'returned' ? 'returned' : 'draft');
            $submittedAt = $submit ? date('Y-m-d H:i:s') : null;
            $this->db->run(
                'INSERT INTO logbooks (student_id, week_number, activities, challenges, plans, status, submitted_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE activities = VALUES(activities), challenges = VALUES(challenges), plans = VALUES(plans), status = VALUES(status), submitted_at = COALESCE(VALUES(submitted_at), submitted_at)',
                [$student->profileId, $week, $activities, $challenges, $plans, $status, $submittedAt],
            );
            if ($submit) {
                $supervisors = $this->db->all(
                    "SELECT i.user_id FROM allocations a JOIN industrial_supervisors i ON i.organization_id = a.organization_id JOIN organizations o ON o.id = i.organization_id AND o.status = 'approved'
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
    public function review(array $logbook, string $version, User $reviewer, bool $verify, string $comment): void
    {
        $this->db->transaction(function () use ($logbook, $version, $reviewer, $verify, $comment): void {
            $current = $this->db->one('SELECT * FROM logbooks WHERE id = ? FOR UPDATE', [$logbook['id']]);
            if ($current !== null && $current['status'] === 'submitted' && !hash_equals(self::version($current), $version)) {
                throw new UserError('The student changed this logbook after you opened it. Read the new version, then review it.');
            }
            $this->recordReview($logbook, $reviewer, $verify, $comment);
        });
    }

    /** @param array<string, mixed> $logbook */
    private function recordReview(array $logbook, User $reviewer, bool $verify, string $comment): void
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
