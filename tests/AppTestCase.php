<?php

declare(strict_types=1);

namespace Tests;

use App\App;
use App\Core\Config;
use App\Core\Db;
use App\Core\PasswordPolicy;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domain\Role;
use PHPUnit\Framework\TestCase;

/** Sends requests through the whole app. Each test runs in a transaction that is undone afterwards. */
abstract class AppTestCase extends TestCase
{
    protected const PASSWORD = 'quiet river stone';

    protected Db $db;
    protected Config $config;
    /** @var array<array-key, mixed> */
    protected array $session = [];
    private int $sequence = 0;

    protected function setUp(): void
    {
        /** @var Db $db */
        $db = $GLOBALS['test_db'];
        /** @var Config $config */
        $config = $GLOBALS['test_config'];
        $this->db = $db;
        $this->config = $config;
        $this->session = [];
        $this->db->pdo->beginTransaction();
        array_map(unlink(...), $this->mailFiles());
    }

    protected function tearDown(): void
    {
        if ($this->db->pdo->inTransaction()) {
            $this->db->pdo->rollBack();
        }
    }

    protected function app(): App
    {
        return new App($this->config, $this->db, new Session($this->session), dirname(__DIR__));
    }

    /** @param array<string, string> $query */
    protected function get(string $path, array $query = []): Response
    {
        return $this->app()->handle(new Request('GET', $path, $query, [], [], '10.0.0.1'));
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $files
     */
    protected function post(string $path, array $body = [], array $files = [], string $ip = '10.0.0.1'): Response
    {
        $token = (new Session($this->session))->csrf();

        return $this->app()->handle(new Request('POST', $path, [], $body + ['_csrf' => $token], $files, $ip));
    }

    protected function signIn(int $userId): void
    {
        $this->session = ['user_id' => $userId, 'session_version' => $this->db->int('SELECT session_version FROM users WHERE id = ?', [$userId])];
    }

    protected function flash(): string
    {
        $flash = $this->session['_flash'] ?? null;

        return is_array($flash) ? (string) $flash['message'] : '';
    }

    protected function assertRedirect(string $path, Response $response): void
    {
        self::assertSame(303, $response->status, strip_tags($response->body));
        self::assertSame($path, $response->headers['Location']);
    }

    /** @return list<string> */
    protected function mailFiles(): array
    {
        return glob($this->config->get('STORAGE_PATH') . '/mail/*.txt') ?: [];
    }

    protected function user(string $role, string $status = 'active', string $name = 'Test Person'): int
    {
        $this->sequence++;

        return $this->db->insert('users', [
            'email' => "person{$this->sequence}@example.com", 'password_hash' => PasswordPolicy::hash(self::PASSWORD), 'role' => $role, 'full_name' => $name, 'status' => $status,
        ]);
    }

    /**
     * @param array<string, mixed> $override
     * @return array{id: int, user_id: int}
     */
    protected function student(array $override = []): array
    {
        $userId = $this->user(Role::STUDENT);
        $id = $this->db->insert('students', $override + [
            'user_id' => $userId, 'student_number' => sprintf('2021%05d', $this->sequence), 'programme' => 'Computer Science', 'year_of_study' => 3, 'phone' => '71000000',
            'preferred_location' => 'Gaborone', 'preferred_field' => 'Web Development', 'skills' => 'PHP, SQL',
        ]);

        return ['id' => $id, 'user_id' => $userId];
    }

    protected function organization(int $capacity = 2, string $status = 'approved', string $location = 'Gaborone', string $skills = 'Web Development, PHP, SQL'): int
    {
        $this->sequence++;

        return $this->db->insert('organizations', [
            'name' => "Organisation {$this->sequence}", 'registration_number' => "BW{$this->sequence}", 'industry' => 'Information Technology', 'location' => $location,
            'contact_email' => 'office@example.com', 'contact_phone' => '3000000', 'required_skills' => $skills, 'capacity' => $capacity, 'status' => $status,
        ]);
    }

    /** @return array{id: int, user_id: int} */
    protected function industrialSupervisor(int $organizationId, string $status = 'active'): array
    {
        $userId = $this->user(Role::INDUSTRIAL, $status);

        return ['id' => $this->db->insert('industrial_supervisors', ['user_id' => $userId, 'organization_id' => $organizationId, 'position' => 'Lead', 'phone' => '3000000']), 'user_id' => $userId];
    }

    /** @return array{id: int, user_id: int} */
    protected function universitySupervisor(): array
    {
        $userId = $this->user(Role::UNIVERSITY);

        return ['id' => $this->db->insert('university_supervisors', ['user_id' => $userId, 'employee_number' => "E{$userId}", 'department' => 'CS']), 'user_id' => $userId];
    }

    protected function placement(int $studentId, int $organizationId, string $status = 'confirmed', ?int $supervisorId = null, string $start = 'monday this week -2 weeks'): int
    {
        return $this->db->insert('allocations', [
            'student_id' => $studentId, 'organization_id' => $organizationId, 'status' => $status, 'university_supervisor_id' => $supervisorId,
            'start_date' => date('Y-m-d', (int) strtotime($start)), 'weeks' => 8,
        ]);
    }

    protected function logbook(int $studentId, int $week, string $status, string $text = 'Built a form'): int
    {
        return $this->db->insert('logbooks', ['student_id' => $studentId, 'week_number' => $week, 'activities' => $text, 'challenges' => '', 'plans' => '', 'status' => $status, 'submitted_at' => date('Y-m-d H:i:s')]);
    }

    /** @return array{name: string, tmp_name: string, size: int, error: int} */
    protected function upload(string $name, string $contents): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $contents);

        return ['name' => $name, 'tmp_name' => $path, 'size' => strlen($contents), 'error' => UPLOAD_ERR_OK];
    }
}
