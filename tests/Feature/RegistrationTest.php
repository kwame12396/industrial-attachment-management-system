<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Role;
use Tests\AppTestCase;

final class RegistrationTest extends AppTestCase
{
    private const NEW_PASSWORD = ['password' => 'green kettle moon', 'password_confirm' => 'green kettle moon'];
    private const STUDENT = self::NEW_PASSWORD + [
        'full_name' => 'Ame Kgosi', 'email' => 'ame@example.com', 'student_number' => '202112345', 'programme' => 'Computer Science', 'year_of_study' => '3', 'phone' => '+267 71 000 000',
        'preferred_location' => 'Maun', 'preferred_field' => 'Networking', 'skills' => 'Linux',
    ];
    private const ORGANIZATION = self::NEW_PASSWORD + [
        'name' => 'Delta Works', 'registration_number' => 'bw99', 'industry' => 'Other', 'location' => 'Maun', 'contact_email' => 'office@example.com', 'contact_phone' => '3000000',
        'required_skills' => 'Linux', 'capacity' => '2', 'full_name' => 'Boss Person', 'position' => 'Manager', 'email' => 'boss@example.com',
    ];

    public function testStudentCanRegisterOnce(): void
    {
        $this->assertRedirect('/', $this->post('/register/student', self::STUDENT));
        self::assertSame('active', $this->db->one("SELECT status FROM users WHERE email = 'ame@example.com'")['status'] ?? null);

        $again = $this->post('/register/student', self::STUDENT);
        self::assertSame(422, $again->status);
        self::assertStringContainsString('already registered', $again->body);
        self::assertStringNotContainsString('green kettle moon', $again->body);
    }

    public function testValuesOutsideTheListsAreRefused(): void
    {
        self::assertSame(422, $this->post('/register/student', ['programme' => 'Wizardry', 'year_of_study' => '99'] + self::STUDENT)->status);
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM students'));
    }

    public function testOrganizationAndItsSupervisorWaitForApproval(): void
    {
        $coordinator = $this->user(Role::COORDINATOR);
        $this->assertRedirect('/', $this->post('/register/organization', self::ORGANIZATION));
        $organization = $this->db->one("SELECT id, status FROM organizations WHERE registration_number = 'BW99'") ?? [];
        self::assertSame('pending', $organization['status']);
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$coordinator]));

        $this->signIn($coordinator);
        $this->assertRedirect('/organizations', $this->post("/organizations/{$organization['id']}", ['status' => 'approved', 'capacity' => '2']));
        self::assertSame('active', $this->db->one("SELECT status FROM users WHERE email = 'boss@example.com'")['status'] ?? null);
        self::assertCount(1, $this->mailFiles());
    }

    public function testDuplicateOrganizationLeavesNothingBehind(): void
    {
        $this->db->insert('organizations', ['name' => 'X', 'registration_number' => 'BW99', 'industry' => 'Other', 'location' => 'Maun', 'contact_email' => 'x@example.com', 'contact_phone' => '3000000', 'required_skills' => 'x']);

        self::assertSame(422, $this->post('/register/organization', self::ORGANIZATION)->status);
    }

    public function testJoiningAnOrganizationNeedsApproval(): void
    {
        $id = $this->organization();
        $coordinator = $this->user(Role::COORDINATOR);
        $form = self::NEW_PASSWORD + ['organization_id' => (string) $id, 'full_name' => 'New Person', 'position' => 'Lead', 'phone' => '3000000', 'email' => 'new@example.com'];

        $this->assertRedirect('/', $this->post('/register/supervisor', $form));
        $user = $this->db->one("SELECT id, status FROM users WHERE email = 'new@example.com'") ?? [];
        self::assertSame('pending', $user['status']);

        $this->signIn($coordinator);
        $this->assertRedirect('/supervisors', $this->post("/users/{$user['id']}/status", ['status' => 'active']));
        self::assertSame('active', $this->db->one('SELECT status FROM users WHERE id = ?', [$user['id']])['status'] ?? null);
    }

    public function testCannotJoinAnUnapprovedOrganization(): void
    {
        $id = $this->organization(1, 'pending');
        $form = self::NEW_PASSWORD + ['organization_id' => (string) $id, 'full_name' => 'New Person', 'position' => 'Lead', 'phone' => '3000000', 'email' => 'new@example.com'];

        self::assertSame(422, $this->post('/register/supervisor', $form)->status);
    }
}
