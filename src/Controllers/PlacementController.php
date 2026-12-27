<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\UserError;
use App\Core\Validator;

final class PlacementController extends Controller
{
    public function index(Request $request): Response
    {
        $db = $this->app->db;

        return $this->app->render('coordinator/placements', 'Placements', [
            'placements' => $db->all(
                'SELECT a.*, s.student_number, u.full_name, o.name AS organization, o.location, s.preferred_location, s.preferred_field, vu.full_name AS supervisor
                 FROM allocations a JOIN students s ON s.id = a.student_id JOIN users u ON u.id = s.user_id JOIN organizations o ON o.id = a.organization_id
                 LEFT JOIN university_supervisors v ON v.id = a.university_supervisor_id LEFT JOIN users vu ON vu.id = v.user_id
                 ORDER BY a.status, u.full_name',
            ),
            'unplaced' => array_column($db->all(
                "SELECT s.id, CONCAT(u.full_name, ' (', s.student_number, ')') AS label FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN allocations a ON a.student_id = s.id
                 WHERE u.status = 'active' AND (a.id IS NULL OR a.status = 'pending') ORDER BY u.full_name",
            ), 'label', 'id'),
            'organizations' => array_column($db->all(
                "SELECT * FROM (SELECT o.id, o.name, CAST(o.capacity AS SIGNED) - (SELECT COUNT(*) FROM allocations a WHERE a.organization_id = o.id AND a.status = 'confirmed') AS free
                 FROM organizations o WHERE o.status = 'approved') x WHERE free > 0 ORDER BY name",
            ), 'name', 'id'),
            'supervisors' => array_column($db->all("SELECT v.id, u.full_name FROM university_supervisors v JOIN users u ON u.id = v.user_id WHERE u.status = 'active' ORDER BY u.full_name"), 'full_name', 'id'),
            'nextMonday' => date('Y-m-d', (int) strtotime('next monday')),
        ]);
    }

    public function match(Request $request): Response
    {
        [$start, $weeks] = $this->period($request);
        $result = $this->app->placements->propose($start, $weeks, $this->user()->id);
        $this->app->log('matching_run', "{$result['matched']} proposed", $request->ip);
        $message = self::count($result['matched'], 'placement') . ' proposed. Check them, then confirm.';
        if ($result['unmatched'] > 0) {
            $message .= ' ' . self::count($result['unmatched'], 'student') . ' could not be placed because there are not enough places.';
        }

        return $this->done('/placements', $message);
    }

    public function place(Request $request): Response
    {
        [$start, $weeks] = $this->period($request);
        $this->app->placements->place($request->int('student_id'), $request->int('organization_id'), $start, $weeks, $this->user()->id);
        $this->app->log('student_placed', "Student {$request->int('student_id')}", $request->ip);

        return $this->done('/placements', 'Student placed and notified.');
    }

    public function confirm(Request $request, int $id): Response
    {
        $this->app->placements->confirm($id);
        $this->app->log('placement_confirmed', "Placement {$id}", $request->ip);

        return $this->done('/placements', 'Placement confirmed. The student has been notified.');
    }

    public function confirmAll(Request $request): Response
    {
        $count = $this->app->placements->confirmAll();
        $this->app->log('placements_confirmed', "{$count} placements", $request->ip);

        return $this->done('/placements', self::count($count, 'placement') . ' confirmed. Everyone has been notified.');
    }

    public function complete(Request $request, int $id): Response
    {
        $this->app->placements->complete($id);
        $this->app->log('placement_completed', "Placement {$id}", $request->ip);

        return $this->done('/placements', 'Placement marked as complete.');
    }

    public function reopen(Request $request, int $id): Response
    {
        $this->app->placements->reopen($id);
        $this->app->log('placement_reopened', "Placement {$id}", $request->ip);

        return $this->done('/placements', 'Placement reopened.');
    }

    public function move(Request $request, int $id): Response
    {
        $this->app->placements->move($id, $request->int('organization_id'));
        $this->app->log('placement_moved', "Placement {$id}", $request->ip);

        return $this->done('/placements', 'Student moved. They and the new organisation have been notified.');
    }

    public function remove(Request $request, int $id): Response
    {
        $this->app->placements->remove($id);
        $this->app->log('placement_removed', "Placement {$id}", $request->ip);

        return $this->done('/placements', 'Placement removed.');
    }

    public function supervisor(Request $request, int $id): Response
    {
        $this->app->placements->assignSupervisor($id, $request->int('supervisor_id'));
        $this->app->log('supervisor_assigned', "Placement {$id}", $request->ip);

        return $this->done('/placements', $request->int('supervisor_id') === 0 ? 'University supervisor removed from this placement.' : 'University supervisor assigned.');
    }

    private static function count(int $number, string $noun): string
    {
        return $number . ' ' . $noun . ($number === 1 ? '' : 's');
    }

    /** @return array{string, int} */
    private function period(Request $request): array
    {
        $v = new Validator($request);
        $start = $v->date('start_date', 'the first day');
        $weeks = $v->int('weeks', 'a number of weeks', 1, 52);
        if ($v->ok() && date('N', (int) strtotime($start)) !== '1') {
            $v->fail('start_date', 'Placements start on a Monday. Choose a Monday.');
        }
        if (!$v->ok()) {
            throw new UserError((string) reset($v->errors));
        }

        return [$start, $weeks];
    }
}
