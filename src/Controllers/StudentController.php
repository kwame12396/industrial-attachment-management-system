<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\UserError;
use App\Core\Validator;
use App\Domain\Role;

final class StudentController extends Controller
{
    public const RATINGS = [
        'mentorship' => 'Guidance from your supervisor', 'environment' => 'Working environment',
        'learning' => 'Chances to learn', 'support' => 'Equipment and support',
    ];

    public function logbook(Request $request, int $week): Response
    {
        return $this->logbookPage($week, [], []);
    }

    public function saveLogbook(Request $request, int $week): Response
    {
        $user = $this->user();
        $this->app->logbooks->editableWeek($this->app->placements->forStudent($user->profileId), $user->profileId, $week);
        $submit = $request->text('action') === 'submit';
        $v = new Validator($request);
        $activities = $v->text('activities', 'what you worked on this week', 5000, $submit);
        $challenges = $v->text('challenges', 'challenges', 5000, false);
        $plans = $v->text('plans', 'plans', 5000, false);
        if (!$v->ok()) {
            return $this->logbookPage($week, $v->errors, $request->body);
        }
        $this->app->logbooks->save($user, $week, $activities, $challenges, $plans, $submit);
        $this->app->log($submit ? 'logbook_submitted' : 'logbook_saved', "Week {$week}", $request->ip);

        return $submit
            ? $this->done('/dashboard', "Week {$week} submitted to your supervisor.")
            : $this->done("/logbook/{$week}", 'Draft saved. Submit it when it is ready.');
    }

    public function report(Request $request): Response
    {
        return $this->reportPage([]);
    }

    public function saveReport(Request $request): Response
    {
        $user = $this->user();
        $this->requirePlacement();
        $file = $request->file('report');
        if ($file === null) {
            return $this->reportPage(['report' => 'Choose your report as a PDF.']);
        }
        try {
            $stored = $this->app->uploads->store($file);
        } catch (UserError $e) {
            return $this->reportPage(['report' => $e->getMessage()]);
        }

        try {
            $previous = $this->app->db->transaction(function () use ($user, $stored): ?string {
                $existing = $this->app->db->one('SELECT * FROM final_reports WHERE student_id = ? FOR UPDATE', [$user->profileId]);
                if (($existing['status'] ?? '') === 'reviewed') {
                    throw new UserError('Your report has been accepted and can no longer be replaced.');
                }
                $data = ['stored_name' => $stored['stored_name'], 'original_name' => $stored['original_name'], 'status' => 'submitted', 'submitted_at' => date('Y-m-d H:i:s')];
                if ($existing === null) {
                    $this->app->db->insert('final_reports', ['student_id' => $user->profileId] + $data);
                } else {
                    $this->app->db->update('final_reports', (int) $existing['id'], $data);
                }

                return $existing === null ? null : (string) $existing['stored_name'];
            });
        } catch (\Throwable $e) {
            $this->app->uploads->delete($stored['stored_name']);
            throw $e;
        }
        if ($previous !== null) {
            $this->app->uploads->delete($previous);
        }
        $this->app->notifier->notifyRole(Role::COORDINATOR, 'Final report submitted', "{$user->name} submitted their final report.", "/students/{$user->profileId}");
        $supervisor = $this->app->db->one("SELECT u.id FROM allocations a JOIN university_supervisors v ON v.id = a.university_supervisor_id JOIN users u ON u.id = v.user_id WHERE a.student_id = ? AND u.status = 'active'", [$user->profileId]);
        if ($supervisor !== null) {
            $this->app->notifier->notify((int) $supervisor['id'], 'Final report submitted', "{$user->name} submitted their final report.", "/students/{$user->profileId}");
        }
        $this->app->log('final_report_submitted', $stored['original_name'], $request->ip);

        return $this->done('/final-report', 'Final report submitted.');
    }

    public function rating(Request $request): Response
    {
        return $this->ratingPage([], []);
    }

    public function saveRating(Request $request): Response
    {
        $user = $this->user();
        $placement = $this->requirePlacement();
        $v = new Validator($request);
        $data = [];
        foreach (self::RATINGS as $key => $label) {
            $data[$key] = $v->int($key, 'a score', 1, 10);
        }
        $data['would_recommend'] = $v->choice('would_recommend', 'yes or no', ['1', '0']);
        $data['comments'] = $v->text('comments', 'comments', 2000, false);
        if (!$v->ok()) {
            return $this->ratingPage($v->errors, $request->body);
        }
        $this->app->db->run(
            'INSERT INTO student_company_ratings (student_id, organization_id, mentorship, environment, learning, support, would_recommend, comments) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE mentorship = VALUES(mentorship), environment = VALUES(environment), learning = VALUES(learning), support = VALUES(support), would_recommend = VALUES(would_recommend), comments = VALUES(comments)',
            [$user->profileId, $placement['organization_id'], ...array_values($data)],
        );

        return $this->done('/dashboard', 'Rating saved. Only the coordinator can see it.');
    }

    public function profile(Request $request): Response
    {
        return $this->profilePage([], []);
    }

    public function saveProfile(Request $request): Response
    {
        $v = new Validator($request);
        $data = RegisterController::studentProfile($v);
        if (!$v->ok()) {
            return $this->profilePage($v->errors, $request->body);
        }
        $this->app->db->update('students', $this->user()->profileId, $data);

        return $this->done('/profile', 'Profile saved.');
    }

    /** @return array<string, mixed> */
    private function requirePlacement(): array
    {
        return $this->app->placements->forStudent($this->user()->profileId) ?? throw new UserError('This opens once your placement is confirmed.');
    }

    /**
     * @param array<string, string> $errors
     * @param array<array-key, mixed> $old
     */
    private function logbookPage(int $week, array $errors, array $old): Response
    {
        $user = $this->user();
        $placement = $this->requirePlacement();
        $entries = $this->app->logbooks->byWeek($user->profileId);
        $entry = $entries[$week] ?? null;
        $locked = ($entry['status'] ?? '') === 'reviewed' || ($placement['status'] === 'completed' && $entry !== null);
        $weekInfo = $locked
            ? \App\Services\Logbooks::plan($placement, $entries)[$week - 1]
            : $this->app->logbooks->editableWeek($placement, $user->profileId, $week);

        return $this->app->render('student/logbook', "Week {$week} logbook", [
            'week' => $weekInfo, 'entry' => $entry, 'locked' => $locked, 'errors' => $errors, 'old' => $old,
        ], $errors === [] ? 200 : 422);
    }

    /** @param array<string, string> $errors */
    private function reportPage(array $errors): Response
    {
        $this->requirePlacement();
        $report = $this->app->db->one('SELECT * FROM final_reports WHERE student_id = ?', [$this->user()->profileId]);

        return $this->app->render('student/report', 'Final report', ['report' => $report, 'errors' => $errors], $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string> $errors
     * @param array<array-key, mixed> $old
     */
    private function ratingPage(array $errors, array $old): Response
    {
        $placement = $this->requirePlacement();
        $rating = $this->app->db->one('SELECT * FROM student_company_ratings WHERE student_id = ? AND organization_id = ?', [$this->user()->profileId, $placement['organization_id']]);

        return $this->app->render('student/rating', 'Rate your placement', ['placement' => $placement, 'rating' => $rating, 'errors' => $errors, 'old' => $old], $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string> $errors
     * @param array<array-key, mixed> $old
     */
    private function profilePage(array $errors, array $old): Response
    {
        $profile = $this->app->db->one('SELECT * FROM students WHERE id = ?', [$this->user()->profileId]);

        return $this->app->render('student/profile', 'Your profile', ['profile' => $profile, 'errors' => $errors, 'old' => $old], $errors === [] ? 200 : 422);
    }
}
