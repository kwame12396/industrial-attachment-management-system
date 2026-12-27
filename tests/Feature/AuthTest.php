<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Role;
use Tests\AppTestCase;

final class AuthTest extends AppTestCase
{
    private function email(int $userId): string
    {
        return (string) ($this->db->one('SELECT email FROM users WHERE id = ?', [$userId])['email'] ?? '');
    }

    public function testSignsInAndOut(): void
    {
        $id = $this->user(Role::COORDINATOR);

        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => strtoupper($this->email($id)), 'password' => self::PASSWORD]));
        self::assertSame(200, $this->get('/dashboard')->status);
        $this->assertRedirect('/', $this->post('/logout'));
        $this->assertRedirect('/', $this->get('/dashboard'));
    }

    public function testWrongPasswordAndUnknownEmailLookTheSame(): void
    {
        $id = $this->user(Role::STUDENT);
        $message = 'That email and password do not match an account.';

        self::assertStringContainsString($message, $this->post('/login', ['email' => $this->email($id), 'password' => 'wrong'])->body);
        self::assertStringContainsString($message, $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])->body);
    }

    public function testFiveWrongPasswordsPauseThatAddressButNotOthers(): void
    {
        $email = $this->email($this->student()['user_id']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $email, 'password' => 'wrong']);
        }

        self::assertStringContainsString('Too many attempts', $this->post('/login', ['email' => $email, 'password' => self::PASSWORD])->body);
        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => $email, 'password' => self::PASSWORD], [], '10.0.0.2'));
    }

    public function testPendingAndLockedAccountsCannotSignIn(): void
    {
        foreach (['pending' => 'waiting for the coordinator', 'locked' => 'locked'] as $status => $text) {
            $email = $this->email($this->user(Role::INDUSTRIAL, $status));
            self::assertStringContainsString($text, $this->post('/login', ['email' => $email, 'password' => self::PASSWORD])->body);
        }
    }

    public function testLockingAnAccountEndsItsSession(): void
    {
        $student = $this->student();
        $this->signIn($student['user_id']);
        self::assertSame(200, $this->get('/dashboard')->status);

        $this->db->update('users', $student['user_id'], ['status' => 'locked']);
        $this->assertRedirect('/', $this->get('/dashboard'));
    }

    public function testFormsWithoutATokenAreRefused(): void
    {
        $this->signIn($this->user(Role::COORDINATOR));

        self::assertSame(419, $this->post('/reminders', ['_csrf' => 'wrong'])->status);
        self::assertSame(0, $this->db->int('SELECT COUNT(*) FROM notifications'));
    }

    public function testResetLinkIsEmailedAndNeverShown(): void
    {
        $id = $this->student()['user_id'];
        $old = $this->session = [];
        $response = $this->post('/forgot-password', ['email' => $this->email($id)]);
        $known = $this->flash();
        $files = $this->mailFiles();

        self::assertCount(1, $files);
        self::assertStringNotContainsString('token', $known . $response->body);
        preg_match('/token=([0-9a-f]{64})/', (string) file_get_contents($files[0]), $match);
        $token = $match[1] ?? '';
        self::assertNotSame($token, $this->db->one('SELECT reset_token_hash FROM users WHERE id = ?', [$id])['reset_token_hash'] ?? null);

        // The same answer for an email with no account, and no email sent.
        $this->session = $old;
        $this->post('/forgot-password', ['email' => 'nobody@example.com']);
        self::assertSame($known, $this->flash());
        self::assertCount(1, $this->mailFiles());

        // The link works once, and signs other devices out.
        $this->signIn($id);
        $other = $this->session;
        $this->session = [];
        $this->assertRedirect('/', $this->post('/reset-password', ['token' => $token, 'password' => 'green kettle moon', 'password_confirm' => 'green kettle moon']));
        self::assertSame(422, $this->post('/reset-password', ['token' => $token, 'password' => 'another good one', 'password_confirm' => 'another good one'])->status);
        $this->session = $other;
        $this->assertRedirect('/', $this->get('/dashboard'));
        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => $this->email($id), 'password' => 'green kettle moon']));
    }

    public function testAResetLiftsTheSignInPause(): void
    {
        $id = $this->student()['user_id'];
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => $this->email($id), 'password' => 'wrong']);
        }
        $new = ['password' => 'green kettle moon', 'password_confirm' => 'green kettle moon'];
        $this->post('/reset-password', $new + ['token' => substr($this->app()->auth->issueLink($id, 60), -64)]);
        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => $this->email($id), 'password' => 'green kettle moon']));
    }

    public function testAnInvitedPersonCanAskForAnotherLinkButNotManyAtOnce(): void
    {
        $id = $this->universitySupervisor()['user_id'];
        $this->app()->auth->invite($id, $this->email($id), 'Test Person');
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => $this->email($id)]);
        }
        self::assertCount(2, $this->mailFiles());
    }

    public function testSuspendingAnOrganizationEndsItsSupervisorsAccess(): void
    {
        $organization = $this->organization();
        $supervisor = $this->industrialSupervisor($organization)['user_id'];
        $this->signIn($supervisor);
        self::assertSame(200, $this->get('/dashboard')->status);

        $this->db->update('organizations', $organization, ['status' => 'suspended']);
        $this->assertRedirect('/', $this->get('/dashboard'));
        self::assertStringContainsString('suspended', $this->post('/login', ['email' => $this->email($supervisor), 'password' => self::PASSWORD])->body);
    }

    public function testAnUnconfirmedStudentCanRecoverByResettingButASupervisorStillWaits(): void
    {
        $new = ['password' => 'green kettle moon', 'password_confirm' => 'green kettle moon'];
        $student = $this->student()['user_id'];
        $this->db->update('users', $student, ['status' => 'pending']);
        $this->post('/forgot-password', ['email' => $this->email($student)]);
        preg_match('/reset-password\?token=([0-9a-f]{64})/', (string) file_get_contents($this->mailFiles()[0]), $match);
        $this->post('/reset-password', $new + ['token' => $match[1] ?? '']);
        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => $this->email($student), 'password' => 'green kettle moon']));

        // Supervisors need the coordinator's approval, which a reset must not get round.
        $supervisor = $this->user(Role::INDUSTRIAL);
        $this->db->update('users', $supervisor, ['status' => 'pending']);
        $this->post('/forgot-password', ['email' => $this->email($supervisor)]);
        self::assertCount(1, $this->mailFiles());
    }

    public function testExpiredResetLinksAreRefused(): void
    {
        $id = $this->student()['user_id'];
        $link = $this->app()->auth->issueLink($id, -1);
        $token = substr($link, -64);

        self::assertStringContainsString('expired', $this->get('/reset-password', ['token' => $token])->body);
    }

    public function testChangingPasswordNeedsTheCurrentOneAndKeepsThisDeviceSignedIn(): void
    {
        $this->signIn($this->student()['user_id']);
        $new = ['password' => 'green kettle moon', 'password_confirm' => 'green kettle moon'];

        self::assertSame(422, $this->post('/account/password', $new + ['current_password' => 'wrong'])->status);
        $this->assertRedirect('/account', $this->post('/account/password', $new + ['current_password' => self::PASSWORD]));
        self::assertSame(200, $this->get('/account')->status);
    }

    public function testGuessingTheCurrentPasswordIsLimited(): void
    {
        $this->signIn($this->user(Role::COORDINATOR));
        $new = ['password' => 'green kettle moon', 'password_confirm' => 'green kettle moon'];
        for ($i = 0; $i < 5; $i++) {
            $this->post('/account/password', $new + ['current_password' => 'wrong']);
        }

        self::assertStringContainsString('Too many attempts', $this->post('/account/password', $new + ['current_password' => self::PASSWORD])->body);
    }

    public function testEveryResponseHasSecurityHeaders(): void
    {
        foreach ([$this->get('/'), $this->get('/missing'), $this->get('/dashboard')] as $response) {
            self::assertStringContainsString("default-src 'self'", $response->headers['Content-Security-Policy']);
            self::assertSame('DENY', $response->headers['X-Frame-Options']);
        }
    }
}
