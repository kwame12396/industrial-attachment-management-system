<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Role;
use App\Services\Logbooks;
use Tests\AppTestCase;

final class AttachmentTest extends AppTestCase
{
    /** @var array{id: int, user_id: int} */
    private array $student;
    /** @var array{id: int, user_id: int} */
    private array $industrial;
    /** @var array{id: int, user_id: int} */
    private array $university;

    protected function setUp(): void
    {
        parent::setUp();
        $organization = $this->organization();
        $this->student = $this->student();
        $this->industrial = $this->industrialSupervisor($organization);
        $this->university = $this->universitySupervisor();
        $this->placement($this->student['id'], $organization, 'confirmed', $this->university['id']);
    }

    public function testLogbookGoesFromDraftToReturnedToVerified(): void
    {
        $this->signIn($this->student['user_id']);
        $this->assertRedirect('/logbook/1', $this->post('/logbook/1', ['activities' => 'First draft', 'action' => 'draft']));

        // A supervisor cannot read the draft.
        $this->signIn($this->industrial['user_id']);
        self::assertStringNotContainsString('First draft', $this->get("/students/{$this->student['id']}")->body);

        $this->signIn($this->student['user_id']);
        $this->assertRedirect('/dashboard', $this->post('/logbook/1', ['activities' => 'Built the login page', 'action' => 'submit']));
        $id = $this->db->int('SELECT id FROM logbooks');

        $this->signIn($this->industrial['user_id']);
        $this->post("/logbooks/{$id}/review", ['action' => 'return']);
        self::assertStringContainsString('Enter a comment', $this->flash());
        $this->post("/logbooks/{$id}/review", ['action' => 'return', 'comment' => 'Add more detail', 'version' => $this->logbookVersion()]);
        self::assertSame('returned', $this->db->one('SELECT status FROM logbooks')['status'] ?? null);

        $this->signIn($this->student['user_id']);
        self::assertStringContainsString('Add more detail', $this->get('/logbook/1')->body);
        $this->post('/logbook/1', ['activities' => 'Built and tested the login page', 'action' => 'submit']);

        $this->signIn($this->industrial['user_id']);
        $this->post("/logbooks/{$id}/review", ['action' => 'verify', 'version' => $this->logbookVersion()]);
        $this->signIn($this->student['user_id']);
        $this->post('/logbook/1', ['activities' => 'Changed afterwards', 'action' => 'submit']);
        self::assertStringContainsString('can no longer be changed', $this->flash());
        self::assertSame('Built and tested the login page', $this->db->one('SELECT activities FROM logbooks')['activities'] ?? null);
        self::assertSame(200, $this->get('/logbook/1')->status);
    }

    private function logbookVersion(): string
    {
        return Logbooks::version($this->db->one('SELECT * FROM logbooks') ?? []);
    }

    private function reportVersion(): string
    {
        return hash('sha256', (string) ($this->db->one('SELECT stored_name FROM final_reports')['stored_name'] ?? ''));
    }

    public function testAReviewerCannotApproveAVersionTheyHaveNotSeen(): void
    {
        $id = $this->logbook($this->student['id'], 1, 'submitted');
        $this->db->insert('final_reports', ['student_id' => $this->student['id'], 'stored_name' => 'first.pdf', 'original_name' => 'first.pdf']);
        $report = $this->db->int('SELECT id FROM final_reports');
        [$logbookSeen, $reportSeen] = [$this->logbookVersion(), $this->reportVersion()];
        $this->db->run("UPDATE logbooks SET activities = 'Swapped'");
        $this->db->run("UPDATE final_reports SET stored_name = 'second.pdf'");

        $this->signIn($this->industrial['user_id']);
        $this->post("/logbooks/{$id}/review", ['action' => 'verify', 'version' => $logbookSeen]);
        self::assertStringContainsString('changed this logbook', $this->flash());
        $this->signIn($this->university['user_id']);
        $this->post("/reports/{$report}/review", ['action' => 'accept', 'version' => $reportSeen]);
        self::assertStringContainsString('new version', $this->flash());
        self::assertSame('submitted', $this->db->one('SELECT status FROM logbooks')['status'] ?? null);
        self::assertSame('submitted', $this->db->one('SELECT status FROM final_reports')['status'] ?? null);

        // The page itself carries the current version.
        self::assertStringContainsString($this->reportVersion(), $this->get("/students/{$this->student['id']}")->body);
    }

    public function testSavingADraftNeverWithdrawsAWeek(): void
    {
        $id = $this->logbook($this->student['id'], 1, 'submitted');
        $this->signIn($this->student['user_id']);
        self::assertStringNotContainsString('value="draft"', $this->get('/logbook/1')->body);
        $this->post('/logbook/1', ['activities' => 'Quiet change', 'action' => 'draft']);
        self::assertStringContainsString('already with your supervisor', $this->flash());

        $this->db->update('logbooks', $id, ['status' => 'returned']);
        $this->post('/logbook/1', ['activities' => 'Working on it', 'action' => 'draft']);
        $row = $this->db->one('SELECT * FROM logbooks') ?? [];
        self::assertSame(['returned', 'Working on it'], [$row['status'], $row['activities']]);
        self::assertNotNull($row['submitted_at']);
    }

    public function testFutureAndMissingWeeksAreClosed(): void
    {
        $this->signIn($this->student['user_id']);
        $this->post('/logbook/8', ['activities' => 'Too soon', 'action' => 'submit']);
        self::assertStringContainsString('has not started', $this->flash());
        $this->post('/logbook/9', ['activities' => 'No such week', 'action' => 'submit']);
        self::assertStringContainsString('not part of your placement', $this->flash());
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM logbooks'));
    }

    public function testSupervisorsOnlySeeTheirOwnStudents(): void
    {
        $logbook = $this->logbook($this->student['id'], 1, 'submitted');
        $outsiders = [$this->industrialSupervisor($this->organization())['user_id'], $this->universitySupervisor()['user_id']];
        foreach ($outsiders as $userId) {
            $this->signIn($userId);
            self::assertSame(404, $this->get("/students/{$this->student['id']}")->status);
        }
        $this->signIn($outsiders[0]);
        self::assertSame(404, $this->post("/logbooks/{$logbook}/review", ['action' => 'verify'])->status);

        foreach ([$this->industrial['user_id'], $this->university['user_id']] as $userId) {
            $this->signIn($userId);
            self::assertSame(200, $this->get("/students/{$this->student['id']}")->status);
        }
    }

    public function testStudentsCannotOpenStaffPages(): void
    {
        $this->signIn($this->student['user_id']);
        foreach (['/students', '/placements', '/activity', '/students/export', "/students/{$this->student['id']}"] as $path) {
            self::assertSame(403, $this->get($path)->status, $path);
        }
        self::assertSame(403, $this->post('/placements/confirm-all')->status);
    }

    public function testPerformanceReportIsSubmittedOnce(): void
    {
        $this->signIn($this->industrial['user_id']);
        $form = ['attendance' => '9', 'technical' => '8', 'communication' => '7', 'teamwork' => '10', 'strengths' => 'Careful', 'improvements' => 'Ask sooner'];
        $path = "/students/{$this->student['id']}/performance";

        self::assertSame(422, $this->post($path, ['attendance' => '11'] + $form)->status);
        $this->assertRedirect("/students/{$this->student['id']}", $this->post($path, $form));
        self::assertSame(34, $this->db->int('SELECT total FROM industrial_reports'));
        self::assertSame(422, $this->post($path, $form)->status);
    }

    public function testVisitsAreScoredAndCannotBeInTheFuture(): void
    {
        $this->signIn($this->university['user_id']);
        $form = ['visit_number' => '1', 'visit_date' => date('Y-m-d'), 'presentation' => '18', 'project_knowledge' => '17', 'attitude' => '9', 'comments' => 'Good'];
        $path = "/students/{$this->student['id']}/visit";

        self::assertSame(422, $this->post($path, ['visit_date' => date('Y-m-d', time() + 172800)] + $form)->status);
        self::assertSame(303, $this->post($path, $form)->status);
        self::assertSame(44, $this->db->int('SELECT total FROM university_assessments'));
        self::assertStringContainsString('already been recorded', $this->post($path, $form)->body);
    }

    public function testFinalReportCanBeReturnedReplacedAndAccepted(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF";
        $this->signIn($this->student['user_id']);
        self::assertSame(422, $this->post('/final-report', [], ['report' => $this->upload('shell.pdf', '<?php echo 1;')])->status);
        $this->assertRedirect('/final-report', $this->post('/final-report', [], ['report' => $this->upload('Final.pdf', $pdf)]));
        $report = $this->db->one('SELECT * FROM final_reports') ?? [];
        self::assertStringEndsWith('.pdf', (string) $report['stored_name']);
        self::assertStringNotContainsString('Final', (string) $report['stored_name']);
        self::assertNotNull($this->get("/reports/{$report['id']}/file")->filePath);

        // Another student cannot download it.
        $this->signIn($this->student()['user_id']);
        self::assertSame(404, $this->get("/reports/{$report['id']}/file")->status);

        $this->signIn($this->university['user_id']);
        $this->post("/reports/{$report['id']}/review", ['action' => 'return', 'feedback' => 'Add a conclusion', 'version' => $this->reportVersion()]);
        $this->signIn($this->student['user_id']);
        self::assertStringContainsString('Add a conclusion', $this->get('/final-report')->body);
        $this->post('/final-report', [], ['report' => $this->upload('Final 2.pdf', $pdf)]);
        self::assertFileDoesNotExist($this->config->get('STORAGE_PATH') . '/uploads/' . $report['stored_name']);

        $this->signIn($this->university['user_id']);
        $this->post("/reports/{$report['id']}/review", ['action' => 'accept', 'version' => $this->reportVersion()]);
        $this->signIn($this->student['user_id']);
        $this->post('/final-report', [], ['report' => $this->upload('Final 3.pdf', $pdf)]);
        self::assertStringContainsString('can no longer be replaced', $this->flash());
        self::assertSame('Final 2.pdf', $this->db->one('SELECT original_name FROM final_reports')['original_name'] ?? null);
    }

    public function testRatingIsPrivateToTheCoordinator(): void
    {
        $this->signIn($this->student['user_id']);
        $form = ['mentorship' => '9', 'environment' => '8', 'learning' => '9', 'support' => '6', 'would_recommend' => '1', 'comments' => 'Slow laptops'];
        $this->assertRedirect('/dashboard', $this->post('/rate-organization', $form));
        $this->post('/rate-organization', ['support' => '7'] + $form);
        self::assertSame(7, $this->db->int('SELECT support FROM student_company_ratings'));

        $this->signIn($this->industrial['user_id']);
        self::assertStringNotContainsString('Slow laptops', $this->get("/students/{$this->student['id']}")->body);
        $this->signIn($this->user(Role::COORDINATOR));
        self::assertStringContainsString('Slow laptops', $this->get('/insights')->body);
    }

    public function testScriptsInLogbooksAreShownAsText(): void
    {
        $this->logbook($this->student['id'], 1, 'submitted', '<script>alert(1)</script>');
        $this->signIn($this->industrial['user_id']);
        $body = $this->get("/students/{$this->student['id']}")->body;

        self::assertStringNotContainsString('<script>alert', $body);
        self::assertStringContainsString('&lt;script&gt;alert(1)', $body);
    }

    public function testReminderReachesTheChosenRoleOnly(): void
    {
        $this->signIn($this->user(Role::COORDINATOR));
        $this->assertRedirect('/reminders', $this->post('/reminders', ['to' => 'student', 'title' => 'Logbooks', 'message' => 'Due Friday', 'due_date' => '2027-01-08']));
        self::assertSame(1, $this->db->int('SELECT COUNT(*) FROM notifications'));

        $this->signIn($this->student['user_id']);
        self::assertStringContainsString('Due 8 Jan 2027', $this->get('/notifications')->body);
        $this->post('/notifications/read');
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM notifications WHERE read_at IS NULL'));
    }

    public function testStudentAndSupervisorPagesOpen(): void
    {
        $this->signIn($this->student['user_id']);
        foreach (['/dashboard', '/logbook/1', '/final-report', '/rate-organization', '/profile', '/account'] as $path) {
            self::assertSame(200, $this->get($path)->status, $path);
        }
        foreach ([$this->industrial, $this->university] as $supervisor) {
            $this->signIn($supervisor['user_id']);
            self::assertStringContainsString('Test Person', $this->get('/dashboard')->body);
        }
    }
}
