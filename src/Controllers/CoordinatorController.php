<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\HttpException;
use App\Core\PasswordPolicy;
use App\Core\Request;
use App\Core\Response;
use App\Core\UserError;
use App\Core\Validator;
use App\Domain\Role;
use PDOException;

final class CoordinatorController extends Controller
{
    public function students(Request $request): Response
    {
        $search = $request->queryText('q');
        $show = $request->queryText('show');
        $where = ' WHERE (u.full_name LIKE ? OR s.student_number LIKE ?)';
        $where .= match ($show) {
            'unplaced' => " AND (a.id IS NULL OR a.status = 'pending')",
            'placed' => " AND a.status = 'confirmed'",
            'completed' => " AND a.status = 'completed'",
            'reports' => " AND f.status = 'submitted'",
            default => '',
        };
        $from = ' FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN allocations a ON a.student_id = s.id
                  LEFT JOIN organizations o ON o.id = a.organization_id LEFT JOIN final_reports f ON f.student_id = s.id';
        $params = [self::like($search), self::like($search)];
        $total = $this->app->db->int('SELECT COUNT(*)' . $from . $where, $params);
        $rows = $this->app->db->all(
            'SELECT s.id, s.student_number, s.programme, s.year_of_study, u.full_name, u.status AS account, a.status, o.name AS organization, f.status AS report'
            . $from . $where . ' ORDER BY u.full_name, s.id LIMIT ' . self::PER_PAGE . ' OFFSET ' . ($request->page() - 1) * self::PER_PAGE,
            $params,
        );

        return $this->app->render('coordinator/students', 'Students', [
            'students' => $rows, 'search' => $search, 'show' => $show, 'total' => $total, 'page' => $request->page(), 'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
        ]);
    }

    public function export(Request $request): Response
    {
        $rows = $this->app->db->all(
            "SELECT s.student_number, u.full_name, s.programme, s.year_of_study, COALESCE(o.name, ''), COALESCE(a.status, 'not placed'),
                    (SELECT COUNT(*) FROM logbooks l WHERE l.student_id = s.id AND l.status = 'reviewed'), COALESCE(r.total, ''),
                    COALESCE((SELECT v.total FROM university_assessments v WHERE v.student_id = s.id AND v.visit_number = 1), ''),
                    COALESCE((SELECT v.total FROM university_assessments v WHERE v.student_id = s.id AND v.visit_number = 2), ''),
                    COALESCE(f.status, 'not submitted')
             FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN allocations a ON a.student_id = s.id LEFT JOIN organizations o ON o.id = a.organization_id
             LEFT JOIN industrial_reports r ON r.student_id = s.id LEFT JOIN final_reports f ON f.student_id = s.id ORDER BY u.full_name",
        );
        $this->app->log('results_exported', count($rows) . ' students', $request->ip);

        return Response::csv('attachment-results-' . date('Y-m-d') . '.csv', [
            'Student number', 'Name', 'Programme', 'Year', 'Organisation', 'Placement', 'Logbooks verified', 'Industrial report (of 40)', 'Visit 1 (of 50)', 'Visit 2 (of 50)', 'Final report',
        ], $rows);
    }

    public function organizations(Request $request): Response
    {
        return $this->app->render('coordinator/organizations', 'Organisations', ['organizations' => $this->app->db->all(
            "SELECT o.*, (SELECT COUNT(*) FROM allocations a WHERE a.organization_id = o.id AND a.status = 'confirmed') AS placed
             FROM organizations o ORDER BY o.status = 'approved', o.name",
        )]);
    }

    public function updateOrganization(Request $request, int $id): Response
    {
        $db = $this->app->db;
        $name = $db->transaction(function () use ($db, $request, $id): string {
            $organization = $db->one('SELECT * FROM organizations WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpException::notFound();
            $v = new Validator($request);
            $status = $v->choice('status', 'a status', ['pending', 'approved', 'suspended']);
            $capacity = $v->int('capacity', 'a number of places', 0, 200);
            if (!$v->ok()) {
                throw new UserError((string) reset($v->errors));
            }
            $placed = $db->int("SELECT COUNT(*) FROM allocations WHERE organization_id = ? AND status = 'confirmed'", [$id]);
            if ($capacity < $placed) {
                throw new UserError("{$organization['name']} already has {$placed} students, so its places cannot go below that.");
            }
            if ($status === 'pending' && $organization['status'] !== 'pending') {
                throw new UserError("{$organization['name']} has already been reviewed. Suspend it instead.");
            }
            if ($status !== 'approved') {
                // Proposals nobody has been told about yet. Confirming them would fail.
                $db->run("DELETE FROM allocations WHERE organization_id = ? AND status = 'pending'", [$id]);
            }
            $db->update('organizations', $id, ['status' => $status, 'capacity' => $capacity]);
            if ($organization['status'] === 'pending' && $status === 'approved') {
                // Approving a new organisation also approves the supervisor who registered it.
                foreach ($db->all("SELECT u.id, u.email, u.full_name FROM users u JOIN industrial_supervisors i ON i.user_id = u.id WHERE i.organization_id = ? AND u.status = 'pending'", [$id]) as $user) {
                    $this->approve($user);
                }
            }

            return (string) $organization['name'];
        });
        $this->app->log('organization_updated', $name, $request->ip);

        return $this->done('/organizations', "{$name} updated.");
    }

    /** Turns down a registration. Only for organisations that were never approved. */
    public function removeOrganization(Request $request, int $id): Response
    {
        $db = $this->app->db;
        $name = $db->transaction(function () use ($db, $id): string {
            $organization = $db->one('SELECT name, status FROM organizations WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpException::notFound();
            if ($organization['status'] !== 'pending') {
                throw new UserError('Only an organisation waiting for approval can be removed. Suspend it instead.');
            }
            $db->run('DELETE u FROM users u JOIN industrial_supervisors i ON i.user_id = u.id WHERE i.organization_id = ?', [$id]);
            $db->run('DELETE FROM organizations WHERE id = ?', [$id]);

            return (string) $organization['name'];
        });
        $this->app->log('organization_removed', $name, $request->ip);

        return $this->done('/organizations', "{$name} and its supervisor's account have been removed.");
    }

    /** Turns down a registration, or frees a student number that someone else registered. */
    public function removeUser(Request $request, int $id): Response
    {
        $db = $this->app->db;
        $user = $db->transaction(function () use ($db, $id): array {
            $user = $db->one('SELECT id, email, full_name, role, status FROM users WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpException::notFound();
            $placed = $db->one("SELECT a.id FROM allocations a JOIN students s ON s.id = a.student_id WHERE s.user_id = ? AND a.status <> 'pending'", [$id]) !== null;
            $removable = $user['role'] === Role::STUDENT ? !$placed : ($user['role'] === Role::INDUSTRIAL && $user['status'] === 'pending');
            if (!$removable) {
                throw new UserError('That account has records linked to it. Lock it instead.');
            }
            $db->run('DELETE FROM users WHERE id = ?', [$id]);

            return $user;
        });
        $this->app->log('account_removed', (string) $user['email'], $request->ip);

        return $this->done($user['role'] === Role::STUDENT ? '/students' : '/supervisors', "{$user['full_name']}'s account has been removed.");
    }

    public function supervisors(Request $request): Response
    {
        return $this->supervisorPage([], []);
    }

    public function addSupervisor(Request $request): Response
    {
        $v = new Validator($request);
        $name = $v->personName('full_name', 'their full name');
        $email = $v->email();
        $number = strtoupper($v->text('employee_number', 'their employee number', 30));
        $department = $v->text('department', 'their department', 100);
        if ($v->ok()) {
            try {
                $userId = $this->app->db->transaction(function () use ($name, $email, $number, $department): int {
                    // A random password nobody knows. The invitation link lets them choose their own.
                    $userId = $this->app->db->insert('users', [
                        'email' => $email, 'password_hash' => PasswordPolicy::hash(bin2hex(random_bytes(20))), 'role' => Role::UNIVERSITY, 'full_name' => $name, 'status' => 'active',
                    ]);
                    $this->app->db->insert('university_supervisors', ['user_id' => $userId, 'employee_number' => $number, 'department' => $department]);

                    return $userId;
                });
                $this->app->auth->invite($userId, $email, $name);
                $this->app->log('supervisor_added', $email, $request->ip);

                return $this->done('/supervisors', "{$name} added. An email with a link to choose a password has been sent.");
            } catch (PDOException $e) {
                if (!Db::isDuplicate($e)) {
                    throw $e;
                }
                $v->fail('email', 'That email or employee number is already in use.');
            }
        }

        return $this->supervisorPage($v->errors, $request->body);
    }

    public function setStatus(Request $request, int $id): Response
    {
        $user = $this->app->db->one('SELECT id, email, full_name, role, status FROM users WHERE id = ?', [$id]) ?? throw HttpException::notFound();
        if ($user['role'] === Role::COORDINATOR) {
            throw new UserError('Coordinator accounts cannot be locked from here.');
        }
        $status = $request->text('status');
        if (!in_array($status, ['active', 'locked'], true)) {
            throw new UserError('Choose a valid account status.');
        }
        if ($user['status'] === 'pending' && $status === 'active') {
            $this->approve($user);
        } else {
            $this->app->db->update('users', $id, ['status' => $status]);
        }
        $this->app->log('account_' . $status, (string) $user['email'], $request->ip);
        $studentId = $user['role'] === Role::STUDENT ? $this->app->db->int('SELECT id FROM students WHERE user_id = ?', [$id]) : 0;

        return $this->done($studentId > 0 ? "/students/{$studentId}" : '/supervisors', "{$user['full_name']}'s account is now {$status}.");
    }

    public function reminders(Request $request): Response
    {
        return $this->app->render('coordinator/reminders', 'Send a reminder');
    }

    public function sendReminder(Request $request): Response
    {
        $roles = [Role::STUDENT, Role::INDUSTRIAL, Role::UNIVERSITY];
        $v = new Validator($request);
        $to = $v->choice('to', 'who should get this', ['everyone', ...$roles]);
        $title = $v->text('title', 'a title', 150);
        $message = $v->text('message', 'a message', 1000);
        $due = $request->text('due_date') === '' ? null : $v->date('due_date', 'the due date');
        if (!$v->ok()) {
            return $this->app->render('coordinator/reminders', 'Send a reminder', ['errors' => $v->errors, 'old' => $request->body], 422);
        }
        $count = 0;
        foreach ($to === 'everyone' ? $roles : [$to] as $role) {
            $count += $this->app->notifier->notifyRole($role, $title, $message, null, $due);
        }
        $this->app->log('reminder_sent', "{$title}, {$count} people", $request->ip);

        return $this->done('/reminders', "Reminder sent to {$count} people.");
    }

    public function insights(Request $request): Response
    {
        return $this->app->render('coordinator/insights', 'Organisation ratings', [
            'ratings' => $this->app->db->all(
                'SELECT o.name, o.location, COUNT(*) AS total, AVG(r.mentorship) AS mentorship, AVG(r.environment) AS environment, AVG(r.learning) AS learning, AVG(r.support) AS support,
                        AVG((r.mentorship + r.environment + r.learning + r.support) / 4) AS overall, AVG(r.would_recommend) * 100 AS recommend
                 FROM student_company_ratings r JOIN organizations o ON o.id = r.organization_id GROUP BY o.id, o.name, o.location ORDER BY overall DESC',
            ),
            'comments' => $this->app->db->all("SELECT o.name, r.comments, r.submitted_at FROM student_company_ratings r JOIN organizations o ON o.id = r.organization_id WHERE r.comments <> '' ORDER BY r.submitted_at DESC LIMIT 20"),
        ]);
    }

    public function activity(Request $request): Response
    {
        $total = $this->app->db->int('SELECT COUNT(*) FROM activity_log');
        $rows = $this->app->db->all('SELECT l.*, u.email FROM activity_log l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 50 OFFSET ' . ($request->page() - 1) * 50);

        return $this->app->render('coordinator/activity', 'Activity log', ['rows' => $rows, 'page' => $request->page(), 'pages' => max(1, (int) ceil($total / 50))]);
    }

    /** @param array<string, mixed> $user */
    private function approve(array $user): void
    {
        $this->app->db->update('users', (int) $user['id'], ['status' => 'active']);
        $this->app->mailer->send((string) $user['email'], 'Your attachment system account is approved', "Hello {$user['full_name']}\n\nYour account has been approved. You can sign in at " . $this->app->config->get('APP_URL'));
    }

    /**
     * @param array<string, string> $errors
     * @param array<array-key, mixed> $old
     */
    private function supervisorPage(array $errors, array $old): Response
    {
        return $this->app->render('coordinator/supervisors', 'Supervisors', [
            'industrial' => $this->app->db->all("SELECT u.id, u.full_name, u.email, u.status, i.position, o.name AS organization, o.status AS organization_status FROM industrial_supervisors i JOIN users u ON u.id = i.user_id JOIN organizations o ON o.id = i.organization_id ORDER BY u.status = 'active', u.full_name"),
            'university' => $this->app->db->all("SELECT u.id, u.full_name, u.email, u.status, v.department, (SELECT COUNT(*) FROM allocations a WHERE a.university_supervisor_id = v.id AND a.status <> 'pending') AS students FROM university_supervisors v JOIN users u ON u.id = v.user_id ORDER BY u.full_name"),
            'errors' => $errors,
            'old' => $old,
        ], $errors === [] ? 200 : 422);
    }
}
