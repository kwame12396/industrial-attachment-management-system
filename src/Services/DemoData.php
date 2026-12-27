<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\PasswordPolicy;
use App\Domain\Role;

/** Invented people and organisations for trying the system out. Never runs in production. */
final class DemoData
{
    public function __construct(private readonly Db $db, private readonly Placements $placements)
    {
    }

    public function load(string $password): void
    {
        $this->db->transaction(function () use ($password): void {
            $hash = PasswordPolicy::hash($password);
            $coordinator = $this->user('coordinator@example.com', 'Naledi Mokone', Role::COORDINATOR, $hash);
            $lecturer = $this->user('lecturer@example.com', 'Thabo Kgosi', Role::UNIVERSITY, $hash);
            $lecturerId = $this->db->insert('university_supervisors', ['user_id' => $lecturer, 'employee_number' => 'EMP001', 'department' => 'Computer Science']);

            $organizations = [
                ['Kalahari Digital', 'Gaborone', 'Information Technology', 'Web Development, PHP, JavaScript, SQL', 3, 'approved'],
                ['Okavango Data Services', 'Maun', 'Information Technology', 'Data Science, Python, SQL', 2, 'approved'],
                ['Tswapong Bank', 'Gaborone', 'Finance and Banking', 'Database Administration, SQL, Business Analysis', 2, 'approved'],
                ['Makgadikgadi Networks', 'Francistown', 'Telecommunications', 'Networking, Cybersecurity, Linux', 1, 'approved'],
                ['Chobe Health Systems', 'Kasane', 'Health', 'IT Support, Networking', 2, 'pending'],
            ];
            $ids = [];
            foreach ($organizations as $i => [$name, $location, $industry, $skills, $capacity, $status]) {
                $number = $i + 1;
                $ids[] = $this->db->insert('organizations', [
                    'name' => $name, 'registration_number' => "BW0000{$number}", 'industry' => $industry, 'location' => $location, 'contact_email' => "office{$number}@example.com",
                    'contact_phone' => "+267 300 000{$number}", 'required_skills' => $skills, 'capacity' => $capacity, 'status' => $status,
                ]);
            }
            $supervisor = $this->user('supervisor@example.com', 'Lesego Tau', Role::INDUSTRIAL, $hash);
            $supervisorId = $this->db->insert('industrial_supervisors', ['user_id' => $supervisor, 'organization_id' => $ids[0], 'position' => 'Development lead', 'phone' => '+267 300 0001']);
            $waiting = $this->user('newsupervisor@example.com', 'Mpho Sebina', Role::INDUSTRIAL, $hash, 'pending');
            $this->db->insert('industrial_supervisors', ['user_id' => $waiting, 'organization_id' => $ids[4], 'position' => 'IT manager', 'phone' => '+267 300 0005']);

            $students = [
                ['student', 'Amantle Dube', 'Gaborone', 'Web Development', 'PHP, JavaScript, HTML'],
                ['student2', 'Kabo Molefe', 'Gaborone', 'Web Development', 'JavaScript, React'],
                ['student3', 'Tumelo Ntsima', 'Maun', 'Data Science', 'Python, SQL, R'],
                ['student4', 'Boitumelo Phiri', 'Gaborone', 'Database Administration', 'SQL, Excel'],
                ['student5', 'Onalenna Moyo', 'Francistown', 'Cybersecurity', 'Linux, Networking'],
                ['student6', 'Refilwe Sento', 'Maun', 'Web Development', 'Python, SQL'],
            ];
            $studentIds = [];
            foreach ($students as $i => [$login, $name, $location, $field, $skills]) {
                $studentIds[] = $this->db->insert('students', [
                    'user_id' => $this->user("{$login}@example.com", $name, Role::STUDENT, $hash), 'student_number' => '20210000' . ($i + 1), 'programme' => 'Computer Science',
                    'year_of_study' => 3, 'phone' => '+267 7000 000' . ($i + 1), 'preferred_location' => $location, 'preferred_field' => $field, 'skills' => $skills,
                ]);
            }

            // Two placements already under way, so every page has something on it. The rest are left for matching.
            $start = date('Y-m-d', (int) strtotime('monday this week -4 weeks'));
            $this->placements->place($studentIds[0], $ids[0], $start, 8, $coordinator);
            $this->placements->place($studentIds[1], $ids[0], $start, 8, $coordinator);
            $this->db->run('UPDATE allocations SET university_supervisor_id = ? WHERE student_id = ?', [$lecturerId, $studentIds[0]]);

            $weeks = [
                ['Set up my computer, met the team and read the coding guide. Fixed a spelling mistake on the contact page as my first change.', 'reviewed', 'A good start. Keep notes on the commands you use most.'],
                ['Built the form that lets clients request a quote, and checked every field on the server.', 'reviewed', 'Clear work. Next time, write the tests before the form.'],
                ['Wrote tests for the quote form and found two bugs with empty phone numbers.', 'reviewed', ''],
                ['Moved the client list to a new page with search and paging.', 'submitted', null],
            ];
            foreach ($weeks as $i => [$text, $status, $comment]) {
                $this->db->insert('logbooks', [
                    'student_id' => $studentIds[0], 'week_number' => $i + 1, 'activities' => $text, 'challenges' => $i === 2 ? 'Testing file uploads took longer than I planned.' : '',
                    'plans' => '', 'status' => $status, 'submitted_at' => date('Y-m-d H:i:s', (int) strtotime("{$start} +{$i} weeks +4 days 16:30")),
                    'supervisor_comment' => $comment, 'reviewed_by' => $status === 'reviewed' ? $supervisor : null,
                    'reviewed_at' => $status === 'reviewed' ? date('Y-m-d H:i:s', (int) strtotime("{$start} +{$i} weeks +7 days 09:00")) : null,
                ]);
            }
            $this->db->insert('logbooks', [
                'student_id' => $studentIds[1], 'week_number' => 1, 'activities' => 'Joined the support desk and shadowed calls.', 'challenges' => '', 'plans' => '', 'status' => 'returned',
                'submitted_at' => date('Y-m-d H:i:s', (int) strtotime("{$start} +4 days 15:00")), 'supervisor_comment' => 'Say what you did on the calls, not only that you listened.', 'reviewed_by' => $supervisor,
                'reviewed_at' => date('Y-m-d H:i:s', (int) strtotime("{$start} +7 days 10:00")),
            ]);
            $this->db->insert('university_assessments', [
                'student_id' => $studentIds[0], 'supervisor_id' => $lecturerId, 'visit_number' => 1, 'visit_date' => date('Y-m-d', (int) strtotime("{$start} +16 days")),
                'presentation' => 15, 'project_knowledge' => 16, 'attitude' => 9, 'comments' => 'Explains the work well and knows what to improve.',
            ]);
            $this->db->insert('student_company_ratings', [
                'student_id' => $studentIds[0], 'organization_id' => $ids[0], 'mentorship' => 9, 'environment' => 8, 'learning' => 9, 'support' => 7, 'would_recommend' => 1, 'comments' => 'Helpful team. The test server is slow.',
            ]);
        });
    }

    private function user(string $email, string $name, string $role, string $hash, string $status = 'active'): int
    {
        return $this->db->insert('users', ['email' => $email, 'password_hash' => $hash, 'role' => $role, 'full_name' => $name, 'status' => $status]);
    }
}
