<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\HttpException;
use App\Core\UserError;
use App\Domain\Role;
use App\Domain\User;

final class Placements
{
    public function __construct(private readonly Db $db, private readonly Notifier $notifier)
    {
    }

    /** @return array<string, mixed>|null */
    public function forStudent(int $studentId): ?array
    {
        return $this->db->one(
            "SELECT a.*, o.name AS organization, o.location, o.contact_email, o.contact_phone, u.full_name AS university_supervisor, u.email AS university_supervisor_email
             FROM allocations a
             JOIN organizations o ON o.id = a.organization_id
             LEFT JOIN university_supervisors v ON v.id = a.university_supervisor_id
             LEFT JOIN users u ON u.id = v.user_id
             WHERE a.student_id = ? AND a.status <> 'pending'",
            [$studentId],
        );
    }

    /** The one rule for who may open a student's record. */
    public function canView(User $user, int $studentId): bool
    {
        return match ($user->role) {
            Role::COORDINATOR => true,
            Role::STUDENT => $user->profileId === $studentId,
            Role::INDUSTRIAL => $this->db->one("SELECT id FROM allocations WHERE student_id = ? AND organization_id = ? AND status <> 'pending'", [$studentId, $user->organizationId]) !== null,
            Role::UNIVERSITY => $this->db->one("SELECT id FROM allocations WHERE student_id = ? AND university_supervisor_id = ? AND status <> 'pending'", [$studentId, $user->profileId]) !== null,
            default => false,
        };
    }

    /**
     * Replaces earlier proposals with new ones. Confirmed and completed placements are never touched.
     *
     * @return array{matched: int, unmatched: int}
     */
    public function propose(string $startDate, int $weeks, int $byUserId): array
    {
        return $this->db->transaction(function () use ($startDate, $weeks, $byUserId): array {
            $this->db->run("DELETE FROM allocations WHERE status = 'pending'");
            // Organisations are locked first, so nobody can be placed by hand while this runs.
            $organizations = $this->db->all(
                "SELECT o.*, GREATEST(CAST(o.capacity AS SIGNED) - (SELECT COUNT(*) FROM allocations a WHERE a.organization_id = o.id AND a.status = 'confirmed'), 0) AS free
                 FROM organizations o WHERE o.status = 'approved' ORDER BY o.id FOR UPDATE",
            );
            $students = $this->db->all(
                "SELECT s.* FROM students s JOIN users u ON u.id = s.user_id
                 LEFT JOIN allocations a ON a.student_id = s.id
                 WHERE a.id IS NULL AND u.status = 'active' ORDER BY s.id",
            );
            $matches = Matching::assign($students, $organizations);
            foreach ($matches as $match) {
                $this->db->insert('allocations', [
                    'student_id' => $match['student_id'], 'organization_id' => $match['organization_id'], 'match_score' => $match['score'],
                    'start_date' => $startDate, 'weeks' => $weeks, 'allocated_by' => $byUserId,
                ]);
            }

            return ['matched' => count($matches), 'unmatched' => count($students) - count($matches)];
        });
    }

    public function place(int $studentId, int $organizationId, string $startDate, int $weeks, int $byUserId): void
    {
        $this->db->transaction(function () use ($studentId, $organizationId, $startDate, $weeks, $byUserId): void {
            $student = $this->db->one("SELECT s.* FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ? AND u.status = 'active'", [$studentId]);
            if ($student === null) {
                throw new UserError('Choose a student with an active account.');
            }
            $existing = $this->db->one('SELECT status FROM allocations WHERE student_id = ? FOR UPDATE', [$studentId]);
            if ($existing !== null && $existing['status'] !== 'pending') {
                throw new UserError('That student already has a placement. Remove it first.');
            }
            $organization = $this->lockWithSpace($organizationId);
            $this->db->run('DELETE FROM allocations WHERE student_id = ?', [$studentId]);
            $this->db->insert('allocations', [
                'student_id' => $studentId, 'organization_id' => $organizationId, 'status' => 'confirmed',
                'match_score' => Matching::score($student, $organization),
                'start_date' => $startDate, 'weeks' => $weeks, 'allocated_by' => $byUserId,
            ]);
            $this->announce($studentId, $organizationId);
        });
    }

    public function confirm(int $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $allocation = $this->lock($id);
            if ($allocation['status'] !== 'pending') {
                throw new UserError('That placement is already confirmed.');
            }
            $this->lockWithSpace((int) $allocation['organization_id']);
            $this->db->update('allocations', $id, ['status' => 'confirmed']);
            $this->announce((int) $allocation['student_id'], (int) $allocation['organization_id']);
        });
    }

    /** All or nothing: if one proposal no longer fits, none are confirmed. */
    public function confirmAll(): int
    {
        return $this->db->transaction(function (): int {
            $pending = $this->db->all("SELECT id FROM allocations WHERE status = 'pending' ORDER BY id");
            foreach ($pending as $row) {
                $this->confirm((int) $row['id']);
            }

            return count($pending);
        });
    }

    public function complete(int $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $allocation = $this->lock($id);
            if ($allocation['status'] !== 'confirmed') {
                throw new UserError('Only a confirmed placement can be marked complete.');
            }
            $waiting = $this->db->int("SELECT COUNT(*) FROM logbooks WHERE student_id = ? AND status = 'submitted'", [$allocation['student_id']]);
            if ($waiting > 0) {
                throw new UserError("This student has logbooks waiting for review ({$waiting}). Review them on the student's record first.");
            }
            $this->db->update('allocations', $id, ['status' => 'completed']);
            $this->notifier->notify($this->studentUserId((int) $allocation['student_id']), 'Placement complete', 'Your coordinator has marked your attachment as complete.', '/dashboard');
        });
    }

    /** For a placement that was marked complete too early. */
    public function reopen(int $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $allocation = $this->lock($id);
            if ($allocation['status'] !== 'completed') {
                throw new UserError('Only a completed placement can be reopened.');
            }
            $this->lockWithSpace((int) $allocation['organization_id']);
            $this->db->update('allocations', $id, ['status' => 'confirmed']);
            $this->notifier->notify($this->studentUserId((int) $allocation['student_id']), 'Placement reopened', 'Your coordinator has reopened your placement. You can write logbooks again.', '/dashboard');
        });
    }

    /** Moves a student part of the way through. Dates, logbooks, visits and the final report stay with the student. */
    public function move(int $id, int $organizationId): void
    {
        $this->db->transaction(function () use ($id, $organizationId): void {
            $allocation = $this->lock($id);
            $studentId = (int) $allocation['student_id'];
            if ($allocation['status'] !== 'confirmed') {
                throw new UserError('Only a confirmed placement can be moved.');
            }
            if ((int) $allocation['organization_id'] === $organizationId) {
                throw new UserError('The student is already at that organisation.');
            }
            if ($this->db->int('SELECT COUNT(*) FROM industrial_reports WHERE student_id = ?', [$studentId]) > 0) {
                throw new UserError('The organisation has already written its performance report, so this student cannot be moved. Mark the placement complete instead.');
            }
            $student = $this->db->one('SELECT * FROM students WHERE id = ?', [$studentId]) ?? throw HttpException::notFound();
            $organization = $this->lockWithSpace($organizationId);
            $this->db->update('allocations', $id, ['organization_id' => $organizationId, 'match_score' => Matching::score($student, $organization)]);
            $this->announce($studentId, $organizationId);
        });
    }

    public function remove(int $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $allocation = $this->lock($id);
            $studentId = (int) $allocation['student_id'];
            if ($allocation['status'] === 'completed' || $this->hasWork($studentId)) {
                throw new UserError('This placement already has work recorded against it, so it cannot be removed. You can move the student to another organisation instead.');
            }
            $this->db->run('DELETE FROM allocations WHERE id = ?', [$id]);
            if ($allocation['status'] === 'confirmed') {
                $this->notifier->notify($this->studentUserId($studentId), 'Placement removed', 'Your coordinator has removed your placement and will arrange another one.', '/dashboard');
            }
        });
    }

    private function hasWork(int $studentId): bool
    {
        foreach (['logbooks', 'final_reports', 'industrial_reports', 'university_assessments'] as $table) {
            if ($this->db->int("SELECT COUNT(*) FROM {$table} WHERE student_id = ?", [$studentId]) > 0) {
                return true;
            }
        }

        return false;
    }

    /** @param int $supervisorId 0 takes the current supervisor off the placement */
    public function assignSupervisor(int $id, int $supervisorId): void
    {
        if ($supervisorId === 0) {
            $this->lock($id);
            $this->db->update('allocations', $id, ['university_supervisor_id' => null]);

            return;
        }
        $this->db->transaction(function () use ($id, $supervisorId): void {
            $allocation = $this->lock($id);
            $supervisor = $this->db->one("SELECT v.id, v.user_id FROM university_supervisors v JOIN users u ON u.id = v.user_id WHERE v.id = ? AND u.status = 'active'", [$supervisorId]);
            if ($supervisor === null) {
                throw new UserError('Choose a university supervisor from the list.');
            }
            $this->db->update('allocations', $id, ['university_supervisor_id' => $supervisorId]);
            if ($allocation['status'] !== 'pending') {
                $this->notifier->notify((int) $supervisor['user_id'], 'New student assigned', 'A student has been added to your list.', '/students/' . $allocation['student_id']);
            }
        });
    }

    /** @return array<string, mixed> */
    private function lock(int $id): array
    {
        return $this->db->one('SELECT * FROM allocations WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpException::notFound('That placement no longer exists.');
    }

    /**
     * Locks the organisation row, so two people confirming at once cannot overfill it.
     *
     * @return array<string, mixed>
     */
    private function lockWithSpace(int $organizationId): array
    {
        $organization = $this->db->one('SELECT * FROM organizations WHERE id = ? FOR UPDATE', [$organizationId]);
        if ($organization === null) {
            throw new UserError('Choose an approved organisation.');
        }
        if ($organization['status'] !== 'approved') {
            throw new UserError("{$organization['name']} is not approved.");
        }
        $taken = $this->db->int("SELECT COUNT(*) FROM allocations WHERE organization_id = ? AND status = 'confirmed'", [$organizationId]);
        if ($taken >= (int) $organization['capacity']) {
            throw new UserError("{$organization['name']} has no places left.");
        }

        return $organization;
    }

    private function announce(int $studentId, int $organizationId): void
    {
        $name = (string) ($this->db->one('SELECT name FROM organizations WHERE id = ?', [$organizationId])['name'] ?? '');
        $this->notifier->notify($this->studentUserId($studentId), 'Placement confirmed', "You have been placed at {$name}.", '/dashboard');
        $supervisors = $this->db->all("SELECT i.user_id FROM industrial_supervisors i JOIN users u ON u.id = i.user_id WHERE i.organization_id = ? AND u.status = 'active'", [$organizationId]);
        foreach ($supervisors as $supervisor) {
            $this->notifier->notify((int) $supervisor['user_id'], 'New student placed', 'A student has been placed with your organisation.', "/students/{$studentId}");
        }
    }

    private function studentUserId(int $studentId): int
    {
        return $this->db->int('SELECT user_id FROM students WHERE id = ?', [$studentId]);
    }
}
