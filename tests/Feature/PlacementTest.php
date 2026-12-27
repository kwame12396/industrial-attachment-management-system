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
