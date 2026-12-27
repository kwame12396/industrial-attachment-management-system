<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\LoginThrottle;
use App\Core\PasswordPolicy;
use App\Core\Request;
use App\Core\Response;
use App\Core\UserError;
use App\Core\Validator;
use App\Domain\Options;
use App\Domain\Role;
use PDOException;

final class RegisterController extends Controller
{
    private const WAITING = 'Registration received. You can sign in once the coordinator approves your account.';

    public function student(Request $request): Response
    {
        return $this->app->render('register/student', 'Register as a student');
    }

    public function saveStudent(Request $request): Response
    {
        $v = new Validator($request);
        $name = $v->personName('full_name', 'your full name');
        $email = $v->email();
        $number = strtoupper($v->text('student_number', 'your student number', 20));
        if (preg_match('/^(\d{9}|[A-Z]{2,4}\d{7,8})$/D', $number) !== 1) {
            $v->fail('student_number', 'Enter your nine-digit student number, or a code such as CS20210001.');
        }
        $profile = ['student_number' => $number] + self::studentProfile($v);
        $password = $v->newPassword();

        if ($v->ok()) {
            $saved = $this->create($v, $request->ip, $email, $name, Role::STUDENT, $password, 'pending', function (int $userId) use ($profile): void {
                // Registrations nobody confirmed in time no longer hold on to a student number.
                $this->app->db->run("DELETE u FROM users u JOIN students s ON s.user_id = u.id WHERE u.status = 'pending' AND s.student_number = ? AND u.reset_expires_at < ?", [$profile['student_number'], date('Y-m-d H:i:s')]);
                $this->app->db->insert('students', ['user_id' => $userId] + $profile);
            }, 'student_number', 'That email or student number is already registered.');
            if ($saved) {
                $this->app->auth->sendConfirmation($this->app->db->int('SELECT id FROM users WHERE email = ?', [$email]));
                $this->app->log('student_registered', $number, $request->ip);

                return $this->done('/', 'Almost done. Open the link we have emailed you to confirm your address, then sign in.');
            }
        }

        return $this->app->render('register/student', 'Register as a student', ['errors' => $v->errors, 'old' => $request->body], 422);
    }

    /** @return array<string, mixed> */
    public static function studentProfile(Validator $v): array
    {
        return [
            'programme' => $v->choice('programme', 'your programme', Options::PROGRAMMES),
            'year_of_study' => $v->int('year_of_study', 'a year', 1, 6),
            'phone' => $v->phone(),
            'preferred_location' => $v->choice('preferred_location', 'where you would like to work', Options::LOCATIONS),
            'preferred_field' => $v->choice('preferred_field', 'the kind of work you want', Options::FIELDS),
            'skills' => $v->text('skills', 'your skills', 500, false),
        ];
    }

    public function organization(Request $request): Response
    {
        return $this->app->render('register/organization', 'Register an organisation');
    }

    public function saveOrganization(Request $request): Response
    {
        $v = new Validator($request);
        $organization = [
            'name' => $v->text('name', 'the organisation name', 150),
            'registration_number' => strtoupper($v->text('registration_number', 'the company registration number', 50)),
            'industry' => $v->choice('industry', 'an industry', Options::INDUSTRIES),
            'location' => $v->choice('location', 'a location', Options::LOCATIONS),
            'contact_email' => $v->email('contact_email'),
            'contact_phone' => $v->phone('contact_phone'),
            'required_skills' => $v->text('required_skills', 'the skills you need', 500),
            'description' => $v->text('description', 'a description', 1000, false),
            'capacity' => $v->int('capacity', 'a number of places', 1, 200),
        ];
        $name = $v->personName('full_name', "the supervisor's full name");
        $position = $v->text('position', "the supervisor's position", 100);
        $email = $v->email();
        $password = $v->newPassword();

        if ($v->ok()) {
            $saved = $this->create($v, $request->ip, $email, $name, Role::INDUSTRIAL, $password, 'pending', function (int $userId) use ($organization, $position): void {
                $organizationId = $this->app->db->insert('organizations', $organization);
                $this->app->db->insert('industrial_supervisors', [
                    'user_id' => $userId, 'organization_id' => $organizationId, 'position' => $position, 'phone' => $organization['contact_phone'],
                ]);
            }, 'registration_number', 'That registration number or supervisor email is already registered.');
            if ($saved) {
                $this->app->notifier->notifyRole(Role::COORDINATOR, 'Organisation to approve', "{$organization['name']} has registered.", '/organizations');
                $this->app->log('organization_registered', $organization['name'], $request->ip);

                return $this->done('/', self::WAITING);
            }
        }

        return $this->app->render('register/organization', 'Register an organisation', ['errors' => $v->errors, 'old' => $request->body], 422);
    }

    public function supervisor(Request $request): Response
    {
        return $this->app->render('register/supervisor', 'Register as a supervisor', ['organizations' => $this->approved()]);
    }

    public function saveSupervisor(Request $request): Response
    {
        $organizations = $this->approved();
        $v = new Validator($request);
        $organizationId = (int) $v->choice('organization_id', 'your organisation', array_map(strval(...), array_keys($organizations)));
        $name = $v->personName('full_name', 'your full name');
        $position = $v->text('position', 'your position', 100);
        $phone = $v->phone();
        $email = $v->email();
        $password = $v->newPassword();

        if ($v->ok()) {
            // Pending until approved: otherwise anyone could pick a company and read its students' records.
            $saved = $this->create($v, $request->ip, $email, $name, Role::INDUSTRIAL, $password, 'pending', function (int $userId) use ($organizationId, $position, $phone): void {
                $this->app->db->insert('industrial_supervisors', ['user_id' => $userId, 'organization_id' => $organizationId, 'position' => $position, 'phone' => $phone]);
            }, 'email', 'That email is already registered.');
            if ($saved) {
                $this->app->notifier->notifyRole(Role::COORDINATOR, 'Supervisor to approve', "{$name} asked to join {$organizations[$organizationId]}.", '/supervisors');
                $this->app->log('supervisor_registered', $email, $request->ip);

                return $this->done('/', self::WAITING);
            }
        }

        return $this->app->render('register/supervisor', 'Register as a supervisor', ['organizations' => $organizations, 'errors' => $v->errors, 'old' => $request->body], 422);
    }

    /** @return array<int, string> */
    private function approved(): array
    {
        $rows = $this->app->db->all("SELECT id, name FROM organizations WHERE status = 'approved' ORDER BY name");

        return array_map(strval(...), array_column($rows, 'name', 'id'));
    }

    /** @param callable(int): void $profile */
    private function create(Validator $v, string $ip, string $email, string $name, string $role, string $password, string $status, callable $profile, string $field, string $duplicate): bool
    {
        if (!(new LoginThrottle($this->app->db))->allowRegistration($ip)) {
            throw new UserError('Too many accounts have been created from this address. Try again in an hour.');
        }
        try {
            $this->app->db->transaction(function () use ($email, $name, $role, $password, $status, $profile): void {
                $profile($this->app->db->insert('users', [
                    'email' => $email, 'password_hash' => PasswordPolicy::hash($password), 'role' => $role, 'full_name' => $name, 'status' => $status,
                ]));
            });

            return true;
        } catch (PDOException $e) {
            if (!Db::isDuplicate($e)) {
                throw $e;
            }
            $v->fail($field, $duplicate);

            return false;
        }
    }
}
