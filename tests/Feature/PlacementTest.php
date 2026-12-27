<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Role;
use Tests\AppTestCase;

final class PlacementTest extends AppTestCase
{
    private const PERIOD = ['start_date' => '2027-01-04', 'weeks' => '8'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn($this->user(Role::COORDINATOR));
    }

    public function testMatchingProposesWithoutTellingAnyoneThenConfirms(): void
    {
        $student = $this->student();
        $this->organization();

        $this->assertRedirect('/placements', $this->post('/placements/match', self::PERIOD));
        self::assertSame('pending', $this->db->one('SELECT status FROM allocations WHERE student_id = ?', [$student['id']])['status'] ?? null);
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM notifications'));
        self::assertNull($this->app()->placements->forStudent($student['id']));

        $this->post('/placements/confirm-all');
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$student['user_id']]));
        self::assertNotNull($this->app()->placements->forStudent($student['id']));
    }

    public function testMatchingAgainKeepsConfirmedPlacements(): void
    {
        $placed = $this->student();
        $this->student();
        $organization = $this->organization(2);
        $id = $this->placement($placed['id'], $organization);

        $this->post('/placements/match', self::PERIOD);
        $this->post('/placements/match', self::PERIOD);

        self::assertSame('confirmed', $this->db->one('SELECT status FROM allocations WHERE id = ?', [$id])['status'] ?? null);
        self::assertSame(2, $this->db->int('SELECT COUNT(*) FROM allocations'));
    }

    public function testMatchingRespectsPlacesAlreadyTakenAndSkipsUnapproved(): void
    {
        $organization = $this->organization(1);
        $this->organization(5, 'suspended');
        $this->placement($this->student()['id'], $organization);
        $this->student();

        $this->post('/placements/match', self::PERIOD);
        self::assertStringContainsString('1 student could not be placed', $this->flash());
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM allocations'));
    }

    public function testFullOrganizationRefusesAnotherStudent(): void
    {
        $organization = $this->organization(1);
        $this->placement($this->student()['id'], $organization);

        $this->post('/placements', self::PERIOD + ['student_id' => (string) $this->student()['id'], 'organization_id' => (string) $organization]);
        self::assertStringContainsString('no places left', $this->flash());
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM allocations'));
    }

    public function testPlacementsMustStartOnAMonday(): void
    {
        $this->post('/placements/match', ['start_date' => '2027-01-05', 'weeks' => '8']);
        self::assertStringContainsString('Monday', $this->flash());
    }

    public function testPlacementWithWorkCannotBeRemoved(): void
    {
        $student = $this->student();
        $id = $this->placement($student['id'], $this->organization());
        $this->logbook($student['id'], 1, 'submitted');

        $this->post("/placements/{$id}/remove");
        self::assertStringContainsString('work recorded', $this->flash());
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM allocations'));
    }

    public function testAnyKindOfWorkBlocksRemoval(): void
    {
        $student = $this->student()['id'];
        $organization = $this->organization();
        $id = $this->placement($student, $organization);
        $work = [
            'final_reports' => ['stored_name' => 'a.pdf', 'original_name' => 'a.pdf'],
            'industrial_reports' => ['supervisor_id' => $this->industrialSupervisor($organization)['id'], 'attendance' => 5, 'technical' => 5, 'communication' => 5, 'teamwork' => 5, 'strengths' => 'x', 'improvements' => 'x'],
            'university_assessments' => ['supervisor_id' => $this->universitySupervisor()['id'], 'visit_number' => 1, 'visit_date' => '2027-01-05', 'presentation' => 5, 'project_knowledge' => 5, 'attitude' => 5, 'comments' => 'x'],
        ];
        foreach ($work as $table => $row) {
            $this->db->insert($table, ['student_id' => $student] + $row);
            $this->post("/placements/{$id}/remove");
            self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM allocations'), $table);
            $this->db->run("DELETE FROM {$table}");
        }
        $this->post("/placements/{$id}/remove");
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM allocations'));
    }

    public function testMovingAStudentKeepsTheirWork(): void
    {
        $student = $this->student();
        [$old, $new, $full] = [$this->organization(), $this->organization(), $this->organization(0)];
        [$before, $after] = [$this->industrialSupervisor($old)['user_id'], $this->industrialSupervisor($new)['user_id']];
        $id = $this->placement($student['id'], $old);
        $this->logbook($student['id'], 1, 'submitted');
        $coordinator = $this->session;

        $this->post("/placements/{$id}/move", ['organization_id' => (string) $full]);
        self::assertStringContainsString('no places left', $this->flash());
        $this->post("/placements/{$id}/move", ['organization_id' => (string) $new]);
        foreach ([[$before, 404], [$after, 200]] as [$userId, $status]) {
            $this->signIn($userId);
            self::assertSame($status, $this->get("/students/{$student['id']}")->status);
        }
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM logbooks'));

        // Once the performance report is written, the new organisation could not write its own.
        $this->db->insert('industrial_reports', ['student_id' => $student['id'], 'supervisor_id' => $this->db->int('SELECT id FROM industrial_supervisors WHERE user_id = ?', [$after]), 'attendance' => 5, 'technical' => 5, 'communication' => 5, 'teamwork' => 5, 'strengths' => 'x', 'improvements' => 'x']);
        $this->session = $coordinator;
        $this->post("/placements/{$id}/move", ['organization_id' => (string) $old]);
        self::assertSame($new, $this->db->int('SELECT organization_id FROM allocations'));
    }

    public function testCompletionWaitsForReviewsAndCanBeUndone(): void
    {
        $student = $this->student();
        $id = $this->placement($student['id'], $this->organization());
        $this->logbook($student['id'], 1, 'submitted');
        $this->post("/placements/{$id}/complete");
        self::assertStringContainsString('waiting for review', $this->flash());

        $this->db->run("UPDATE logbooks SET status = 'reviewed'");
        $this->post("/placements/{$id}/complete");
        $coordinator = $this->session;
        $this->signIn($student['user_id']);
        $this->post('/logbook/2', ['activities' => 'Late', 'action' => 'submit']);
        self::assertStringContainsString('logbooks are closed', $this->flash());
        self::assertStringContainsString('Not submitted', $this->get('/dashboard')->body);

        $this->session = $coordinator;
        $this->post("/placements/{$id}/reopen");
        self::assertSame('confirmed', $this->db->one('SELECT status FROM allocations')['status'] ?? null);
    }

    public function testSuspendingDropsProposalsButKeepsStudents(): void
    {
        $organization = $this->organization();
        $this->placement($this->student()['id'], $organization);
        $this->placement($this->student()['id'], $organization, 'pending');
        $this->post("/organizations/{$organization}", ['status' => 'suspended', 'capacity' => '2']);

        self::assertSame(['confirmed'], array_column($this->db->all('SELECT status FROM allocations'), 'status'));
    }

    public function testLockedUniversitySupervisorIsShownCountedAndReplaceable(): void
    {
        $supervisor = $this->universitySupervisor();
        $id = $this->placement($this->student()['id'], $this->organization(), 'confirmed', $supervisor['id']);
        $this->db->update('users', $supervisor['user_id'], ['status' => 'locked']);

        self::assertStringContainsString('(account locked)', $this->get('/placements')->body);
        self::assertStringContainsString('<b>1</b>placements without a university supervisor', $this->get('/dashboard')->body);
        $this->post("/placements/{$id}/supervisor", ['supervisor_id' => '']);
        self::assertNull($this->db->one('SELECT university_supervisor_id FROM allocations')['university_supervisor_id'] ?? null);
    }

    public function testCapacityCannotDropBelowStudentsAlreadyPlaced(): void
    {
        $organization = $this->organization(2);
        $this->placement($this->student()['id'], $organization);

        $this->post("/organizations/{$organization}", ['status' => 'approved', 'capacity' => '0']);
        self::assertStringContainsString('cannot go below', $this->flash());
        self::assertSame(2, $this->db->int('SELECT capacity FROM organizations WHERE id = ?', [$organization]));
    }

    public function testAssignsUniversitySupervisorAndCompletes(): void
    {
        $student = $this->student();
        $supervisor = $this->universitySupervisor();
        $id = $this->placement($student['id'], $this->organization());

        $this->post("/placements/{$id}/supervisor", ['supervisor_id' => (string) $supervisor['id']]);
        $this->post("/placements/{$id}/complete");
        $row = $this->db->one('SELECT * FROM allocations WHERE id = ?', [$id]) ?? [];
        self::assertSame($supervisor['id'], $row['university_supervisor_id']);
        self::assertSame('completed', $row['status']);
    }

    public function testInvitedSupervisorGetsALinkToSetAPassword(): void
    {
        $this->assertRedirect('/supervisors', $this->post('/supervisors', ['full_name' => 'Dr Sebego', 'email' => 'sebego@example.com', 'employee_number' => 'e55', 'department' => 'CS']));
        self::assertStringContainsString('/reset-password?token=', (string) file_get_contents($this->mailFiles()[0]));
    }

    public function testEveryCoordinatorPageOpens(): void
    {
        $student = $this->student();
        $this->placement($student['id'], $this->organization());
        $this->student();
        $this->post('/placements/match', self::PERIOD);
        foreach (['/dashboard', '/students', '/placements', '/organizations', '/supervisors', '/reminders', '/insights', '/activity', '/notifications', '/account', "/students/{$student['id']}", '/students/export'] as $path) {
            self::assertSame(200, $this->get($path)->status, $path);
        }
    }

    public function testSearchTreatsWildcardsAsText(): void
    {
        $this->student();
        self::assertStringContainsString('0 students', $this->get('/students', ['q' => '%'])->body);
        self::assertStringContainsString('1 student', $this->get('/students', ['q' => 'Test'])->body);
    }
}
