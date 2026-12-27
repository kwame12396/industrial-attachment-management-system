<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\UserError;
use App\Core\Validator;
use App\Domain\Role;
use App\Services\Logbooks;

final class AccountController extends Controller
{
    private const ON_OVERVIEW = 100;

    public function dashboard(Request $request): Response
    {
        return match ($this->user()->role) {
            Role::COORDINATOR => $this->coordinator(),
            Role::STUDENT => $this->student(),
            default => $this->supervisor(),
        };
    }

    public function notifications(Request $request): Response
    {
        $rows = $this->app->db->all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100', [$this->user()->id]);

        return $this->app->render('notifications', 'Notifications', ['notifications' => $rows]);
    }

    public function markRead(Request $request): Response
    {
        $this->app->db->run('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [date('Y-m-d H:i:s'), $this->user()->id]);

        return $this->done('/notifications', 'All notifications marked as read.');
    }

    public function account(Request $request): Response
    {
        return $this->app->render('account', 'Your account');
    }

    public function changePassword(Request $request): Response
    {
        $v = new Validator($request);
        $new = $v->newPassword();
        if ($v->ok()) {
            try {
                $this->app->auth->changePassword($this->user(), $request->secret('current_password'), $new, $request->ip);
                $this->app->log('password_changed', '', $request->ip);

                return $this->done('/account', 'Password changed. Other devices have been signed out.');
            } catch (UserError $e) {
                $v->fail('current_password', $e->getMessage());
            }
        }

        return $this->app->render('account', 'Your account', ['errors' => $v->errors], 422);
    }

    private function student(): Response
    {
        $user = $this->user();
        $placement = $this->app->placements->forStudent($user->profileId);
        $logbooks = $this->app->logbooks->byWeek($user->profileId);

        return $this->app->render('student/dashboard', 'Your attachment', [
            'placement' => $placement,
            'plan' => $placement === null ? [] : Logbooks::plan($placement, $logbooks),
            'report' => $this->app->db->one('SELECT * FROM final_reports WHERE student_id = ?', [$user->profileId]),
            'rated' => $this->app->db->int('SELECT COUNT(*) FROM student_company_ratings WHERE student_id = ?', [$user->profileId]) > 0,
        ]);
    }

    private function supervisor(): Response
    {
        $user = $this->user();
        $industrial = $user->is(Role::INDUSTRIAL);
        $rows = $this->app->db->all(
            "SELECT s.id, s.student_number, s.programme, u.full_name, o.name AS organization, a.start_date, a.weeks, a.status,
                    (SELECT COUNT(*) FROM logbooks l WHERE l.student_id = s.id AND l.status = 'submitted') AS waiting,
                    (SELECT COUNT(*) FROM university_assessments v WHERE v.student_id = s.id) AS visits,
                    (SELECT COUNT(*) FROM industrial_reports r WHERE r.student_id = s.id) AS performance
             FROM allocations a JOIN students s ON s.id = a.student_id JOIN users u ON u.id = s.user_id JOIN organizations o ON o.id = a.organization_id
             WHERE a.status <> 'pending' AND " . ($industrial ? 'a.organization_id = ?' : 'a.university_supervisor_id = ?') . '
             ORDER BY a.status, u.full_name',
            [$industrial ? $user->organizationId : $user->profileId],
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['plan'] = Logbooks::plan($row, $this->app->logbooks->byWeek((int) $row['id']));
        }

        return $this->app->render('supervisor/dashboard', 'Your students', ['students' => $rows, 'industrial' => $industrial]);
    }

    private function coordinator(): Response
    {
        $db = $this->app->db;
        $placed = $db->all(
            "SELECT s.id, u.full_name, o.name AS organization, a.start_date, a.weeks, a.status
             FROM allocations a JOIN students s ON s.id = a.student_id JOIN users u ON u.id = s.user_id JOIN organizations o ON o.id = a.organization_id
             WHERE a.status = 'confirmed' ORDER BY u.full_name",
        );
        // One query for every logbook, rather than one per student.
        $statuses = [];
        foreach ($db->all("SELECT l.student_id, l.week_number, l.status FROM logbooks l JOIN allocations a ON a.student_id = l.student_id WHERE a.status = 'confirmed'") as $row) {
            $statuses[(int) $row['student_id']][(int) $row['week_number']] = $row;
        }
        foreach ($placed as $i => $row) {
            $placed[$i]['plan'] = Logbooks::plan($row, $statuses[(int) $row['id']] ?? []);
            $placed[$i]['overdue'] = count(array_filter($placed[$i]['plan'], static fn (array $week): bool => $week['state'] === 'overdue'));
        }
        usort($placed, static fn (array $a, array $b): int => $b['overdue'] <=> $a['overdue']);

        return $this->app->render('coordinator/dashboard', 'Overview', [
            'placed' => array_slice($placed, 0, self::ON_OVERVIEW),
            'placedTotal' => count($placed),
            'tasks' => [
                ['count' => $db->int("SELECT COUNT(*) FROM organizations WHERE status = 'pending'"), 'label' => 'organisations to approve', 'link' => '/organizations'],
                ['count' => $db->int("SELECT COUNT(*) FROM users u JOIN industrial_supervisors i ON i.user_id = u.id JOIN organizations o ON o.id = i.organization_id WHERE u.status = 'pending' AND o.status = 'approved'"), 'label' => 'supervisors to approve', 'link' => '/supervisors'],
                ['count' => $db->int("SELECT COUNT(*) FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN allocations a ON a.student_id = s.id WHERE a.id IS NULL AND u.status = 'active'"), 'label' => 'students without a placement', 'link' => '/placements'],
                ['count' => $db->int("SELECT COUNT(*) FROM allocations WHERE status = 'pending'"), 'label' => 'proposed placements to confirm', 'link' => '/placements'],
                ['count' => $db->int("SELECT COUNT(*) FROM allocations a LEFT JOIN university_supervisors v ON v.id = a.university_supervisor_id LEFT JOIN users u ON u.id = v.user_id WHERE a.status = 'confirmed' AND (u.id IS NULL OR u.status <> 'active')"), 'label' => 'placements without a university supervisor', 'link' => '/placements'],
                ['count' => $db->int("SELECT COUNT(*) FROM final_reports WHERE status = 'submitted'"), 'label' => 'final reports to review', 'link' => '/students?show=reports'],
            ],
        ]);
    }
}
