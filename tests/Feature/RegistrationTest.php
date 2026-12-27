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

    public function testStudentConfirmsTheirEmailBeforeUsingTheAccount(): void
    {
        $this->assertRedirect('/', $this->post('/register/student', self::STUDENT));
        $signIn = ['email' => 'ame@example.com', 'password' => 'green kettle moon'];
        self::assertStringContainsString('Confirm your email', $this->post('/login', $signIn)->body);
        self::assertCount(1, $this->mailFiles());

        preg_match('/confirm-email\?token=([0-9a-f]{64})/', (string) file_get_contents($this->mailFiles()[0]), $match);
        $token = $match[1] ?? '';
        self::assertStringContainsString($token, $this->get('/confirm-email', ['token' => $token])->body);
        // Opening the link is not enough, because some mail programs open every link to check it.
        self::assertSame(1, $this->db->int("SELECT COUNT(*) FROM users WHERE email = 'ame@example.com' AND status = 'pending'"));
        $this->post('/confirm-email', ['token' => $token]);
        $this->assertRedirect('/dashboard', $this->post('/login', $signIn));
        $this->post('/confirm-email', ['token' => $token]);
        self::assertStringContainsString('already used', $this->flash());
    }

    public function testUnconfirmedStudentsAreNotMatchedAndLoseTheirNumberInTime(): void
    {
        $this->organization();
        $this->post('/register/student', self::STUDENT);
        $this->app()->placements->propose('2027-01-04', 8, $this->user(Role::COORDINATOR));
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM allocations'));

        self::assertSame(422, $this->post('/register/student', ['email' => 'early@example.com'] + self::STUDENT)->status);
        $this->db->run("UPDATE users SET reset_expires_at = '2020-01-01' WHERE email = 'ame@example.com'");
        $this->assertRedirect('/', $this->post('/register/student', ['email' => 'real@example.com'] + self::STUDENT));
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM students'));
    }

    public function testNamesThatLookLikeLinksAreRefused(): void
    {
        foreach (['Win at https://bad.example', 'bad.example', 'Claim 500'] as $name) {
            self::assertSame(422, $this->post('/register/student', ['full_name' => $name] + self::STUDENT)->status, $name);
        }
        self::assertSame(303, $this->post('/register/student', ['full_name' => "Dr. Zoë O'Neil-Kgosi"] + self::STUDENT)->status);
    }

    public function testRegistrationsFromOneAddressAreLimited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->db->insert('login_attempts', ['email' => ':register', 'ip_address' => '10.0.0.1']);
        }
        $this->post('/register/student', self::STUDENT);
        self::assertStringContainsString('Too many accounts', $this->flash());
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM students'));
    }

    public function testCoordinatorCanTurnDownRegistrations(): void
    {
        $this->post('/register/organization', self::ORGANIZATION);
        $approved = $this->organization();
        $pending = $this->industrialSupervisor($approved, 'pending')['user_id'];
        $active = $this->industrialSupervisor($approved)['user_id'];
        $student = $this->student();
        $placed = $this->student();
        $this->placement($placed['id'], $approved);
        $this->signIn($this->user(Role::COORDINATOR));

        $id = $this->db->int("SELECT id FROM organizations WHERE registration_number = 'BW99'");
        $this->post("/organizations/{$id}/remove");
        $this->post("/organizations/{$approved}/remove");
        foreach ([$pending, $active, $student['user_id'], $placed['user_id']] as $userId) {
            $this->post("/users/{$userId}/remove");
        }

        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM organizations'));
        self::assertSame(0, $this->db->int("SELECT COUNT(*) FROM users WHERE email = 'boss@example.com'"));
        self::assertSame([$active, $placed['user_id']], array_column($this->db->all('SELECT id FROM users WHERE id IN (?, ?, ?, ?) ORDER BY id', [$pending, $active, $student['user_id'], $placed['user_id']]), 'id'));
    }

    public function testReapprovingAnOrganizationDoesNotApproveNewSupervisors(): void
    {
        $id = $this->organization();
        $pending = $this->industrialSupervisor($id, 'pending')['user_id'];
        $this->signIn($this->user(Role::COORDINATOR));

        $this->post("/organizations/{$id}", ['status' => 'pending', 'capacity' => '2']);
        self::assertStringContainsString('already been reviewed', $this->flash());
        $this->post("/organizations/{$id}", ['status' => 'suspended', 'capacity' => '2']);
        $this->post("/organizations/{$id}", ['status' => 'approved', 'capacity' => '2']);
        self::assertSame('pending', $this->db->one('SELECT status FROM users WHERE id = ?', [$pending])['status'] ?? null);
    }

    public function testStudentCanRegisterOnce(): void
    {
        $this->assertRedirect('/', $this->post('/register/student', self::STUDENT));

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
