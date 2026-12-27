<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\UserError;
use App\Core\Validator;
use App\Domain\Role;
use App\Services\Logbooks;
use PDOException;

/** One student's full record. What each role can do on it is decided here. */
final class RecordController extends Controller
{
    public const PERFORMANCE = ['attendance' => 'Attendance', 'technical' => 'Technical skills', 'communication' => 'Communication', 'teamwork' => 'Teamwork'];
    public const VISIT = ['presentation' => 20, 'project_knowledge' => 20, 'attitude' => 10];

    public function show(Request $request, int $id): Response
    {
        $this->authorise($id);

        return $this->page($id, [], []);
    }

    public function reviewLogbook(Request $request, int $id): Response
    {
        $logbook = $this->app->db->one('SELECT * FROM logbooks WHERE id = ?', [$id]) ?? throw HttpException::notFound();
        $studentId = (int) $logbook['student_id'];
        $this->authorise($studentId);
        $verify = $request->text('action') === 'verify';
        $v = new Validator($request);
        $comment = $v->text('comment', 'a comment that says what to change', 2000, !$verify);
        if (!$v->ok()) {
            throw new UserError($v->errors['comment']);
        }
        $this->app->logbooks->review($logbook, $request->text('version'), $this->user(), $verify, $comment);
        $this->app->log($verify ? 'logbook_verified' : 'logbook_returned', "Student {$studentId}, week {$logbook['week_number']}", $request->ip);

        return $this->done("/students/{$studentId}", $verify ? "Week {$logbook['week_number']} verified." : "Week {$logbook['week_number']} returned to the student.");
    }

    public function savePerformance(Request $request, int $id): Response
    {
        $this->authorise($id);
        $v = new Validator($request);
        $data = [];
        foreach (self::PERFORMANCE as $key => $label) {
            $data[$key] = $v->int($key, 'a score', 1, 10);
        }
        $data['strengths'] = $v->text('strengths', 'what the student does well', 2000);
        $data['improvements'] = $v->text('improvements', 'what the student should work on', 2000);

        return $this->saveOnce($v, $request, $id, 'industrial_reports', $data, 'performance_reported', 'Performance report submitted.', 'attendance', 'A performance report has already been submitted for this student.');
    }

    public function saveVisit(Request $request, int $id): Response
    {
        $this->authorise($id);
        $v = new Validator($request);
        $data = ['visit_number' => $v->int('visit_number', 'a visit', 1, 2), 'visit_date' => $v->date('visit_date', 'the visit date')];
        if ($data['visit_date'] > date('Y-m-d')) {
            $v->fail('visit_date', 'The visit date cannot be in the future.');
        }
        foreach (self::VISIT as $key => $max) {
            $data[$key] = $v->int($key, 'a score', 0, $max);
        }
        $data['comments'] = $v->text('comments', 'your comments', 2000);

        return $this->saveOnce($v, $request, $id, 'university_assessments', $data, 'visit_recorded', 'Visit recorded.', 'visit_number', 'That visit has already been recorded.');
    }

    public function downloadReport(Request $request, int $id): Response
    {
        $report = $this->report($id);

        return Response::download($this->app->uploads->path((string) $report['stored_name']), (string) $report['original_name'], 'application/pdf');
    }

    public function reviewReport(Request $request, int $id): Response
    {
        $report = $this->report($id);
        $accept = $request->text('action') === 'accept';
        $v = new Validator($request);
        $feedback = $v->text('feedback', 'feedback that says what to change', 2000, !$accept);
        if (!$v->ok()) {
            throw new UserError($v->errors['feedback']);
        }
        $changed = $this->app->db->run(
            "UPDATE final_reports SET status = ?, feedback = ? WHERE id = ? AND status = 'submitted' AND SHA2(stored_name, 256) = ?",
            [$accept ? 'reviewed' : 'returned', $feedback, $id, $request->text('version')],
        );
        if ($changed === 0) {
            throw new UserError('The student has sent a new version, or someone else has reviewed this one. Open the report again, then review it.');
        }
        $studentId = (int) $report['student_id'];
        $this->app->notifier->notify(
            $this->app->db->int('SELECT user_id FROM students WHERE id = ?', [$studentId]),
            $accept ? 'Final report accepted' : 'Final report returned',
            $accept ? 'Your final report has been accepted.' : 'Your final report needs changes. Read the feedback, then upload a new version.',
            '/final-report',
        );
        $this->app->log($accept ? 'final_report_accepted' : 'final_report_returned', "Student {$studentId}", $request->ip);

        return $this->done("/students/{$studentId}", $accept ? 'Report accepted.' : 'Report returned to the student.');
    }

    /** @return array<string, mixed> */
    private function report(int $id): array
    {
        $report = $this->app->db->one('SELECT * FROM final_reports WHERE id = ?', [$id]) ?? throw HttpException::notFound();
        $this->authorise((int) $report['student_id']);

        return $report;
    }

    /** 404 rather than 403, so record numbers cannot be probed. */
    private function authorise(int $studentId): void
    {
        if (!$this->app->placements->canView($this->user(), $studentId)) {
            throw HttpException::notFound('We could not find that record.');
        }
    }

    /** @param array<string, mixed> $data */
    private function saveOnce(Validator $v, Request $request, int $studentId, string $table, array $data, string $action, string $done, string $field, string $duplicate): Response
    {
        if ($v->ok()) {
            try {
                $this->app->db->insert($table, ['student_id' => $studentId, 'supervisor_id' => $this->user()->profileId] + $data);
                $this->app->log($action, "Student {$studentId}", $request->ip);

                return $this->done("/students/{$studentId}", $done);
            } catch (PDOException $e) {
                if (!Db::isDuplicate($e)) {
                    throw $e;
                }
                $v->fail($field, $duplicate);
            }
        }

        return $this->page($studentId, $v->errors, $request->body);
    }

    /**
     * @param array<string, string> $errors
     * @param array<array-key, mixed> $old
     */
    private function page(int $id, array $errors, array $old): Response
    {
        $db = $this->app->db;
        $student = $db->one('SELECT s.*, u.full_name, u.email, u.status AS account_status, u.id AS account_id FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$id]) ?? throw HttpException::notFound();
        $placement = $this->app->placements->forStudent($id);
        $logbooks = $this->app->logbooks->byWeek($id);

        return $this->app->render('record', (string) $student['full_name'], [
            'student' => $student,
            'placement' => $placement,
            // A draft is private to the student until they submit it.
            'logbooks' => array_filter($logbooks, static fn (array $row): bool => $row['status'] !== 'draft'),
            'plan' => $placement === null ? [] : Logbooks::plan($placement, $logbooks),
            'report' => $db->one('SELECT * FROM final_reports WHERE student_id = ?', [$id]),
            'performance' => $db->one('SELECT r.*, u.full_name AS supervisor FROM industrial_reports r JOIN industrial_supervisors i ON i.id = r.supervisor_id JOIN users u ON u.id = i.user_id WHERE r.student_id = ?', [$id]),
            'visits' => $db->all('SELECT a.*, u.full_name AS supervisor FROM university_assessments a JOIN university_supervisors v ON v.id = a.supervisor_id JOIN users u ON u.id = v.user_id WHERE a.student_id = ? ORDER BY a.visit_number', [$id]),
            'isIndustrial' => $this->user()->is(Role::INDUSTRIAL),
            'isUniversity' => $this->user()->is(Role::UNIVERSITY),
            'errors' => $errors,
            'old' => $old,
        ], $errors === [] ? 200 : 422);
    }
}
