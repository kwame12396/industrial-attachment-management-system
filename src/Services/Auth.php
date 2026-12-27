<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Db;
use App\Core\LoginThrottle;
use App\Core\Mailer;
use App\Core\PasswordPolicy;
use App\Core\Session;
use App\Core\UserError;
use App\Domain\User;

final class Auth
{
    private const RESET_MINUTES = 60;
    private const INVITE_MINUTES = 60 * 24 * 3;

    private bool $resolved = false;
    private ?User $user = null;

    public function __construct(
        private readonly Db $db,
        private readonly Session $session,
        private readonly Mailer $mailer,
        private readonly Config $config,
    ) {
    }

    /** Re-read on every request, so locking an account or changing a password takes effect at once. */
    public function user(): ?User
    {
        if ($this->resolved) {
            return $this->user;
        }
        $this->resolved = true;
        $id = $this->session->get('user_id');
        if (!is_int($id)) {
            return null;
        }

        $row = $this->db->one(
            "SELECT u.*, COALESCE(s.id, i.id, v.id, 0) AS profile_id, COALESCE(i.organization_id, 0) AS organization_id
             FROM users u
             LEFT JOIN students s ON s.user_id = u.id
             LEFT JOIN industrial_supervisors i ON i.user_id = u.id
             LEFT JOIN university_supervisors v ON v.user_id = u.id
             WHERE u.id = ? AND u.status = 'active'",
            [$id],
        );
        if ($row === null || $row['session_version'] !== $this->session->get('session_version')) {
            $this->session->destroy();

            return null;
        }

        return $this->user = new User(
            $id,
            (string) $row['email'],
            (string) $row['role'],
            (string) $row['full_name'],
            (int) $row['profile_id'],
            (int) $row['organization_id'],
        );
    }

    public function login(string $email, string $password, string $ip): int
    {
        $email = mb_strtolower($email);
        $throttle = new LoginThrottle($this->db);
        if ($throttle->blocked($email, $ip)) {
            throw new UserError('Too many attempts. Wait ' . LoginThrottle::MINUTES . ' minutes, or reset your password.');
        }

        $row = $this->db->one('SELECT id, password_hash, status, session_version FROM users WHERE email = ?', [$email]);
        // Unknown emails still cost one hash check, so response time does not reveal who has an account.
        $hash = $row === null ? '$2y$12$2Z//sxCcnYLwOR7GN0Uh7OsSaHlqha/XES.IeVaCYy9Hn4tVqHHlm' : (string) $row['password_hash'];
        $valid = password_verify($password, $hash);
        if ($row === null || !$valid) {
            $throttle->record($email, $ip);
            throw new UserError('That email and password do not match an account.');
        }
        if ($row['status'] === 'pending') {
            throw new UserError('Your account is waiting for the coordinator to approve it.');
        }
        if ($row['status'] !== 'active') {
            throw new UserError('This account is locked. Contact the attachment coordinator.');
        }

        $throttle->clear($email, $ip);
        $id = (int) $row['id'];
        if (password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => $this->config->get('APP_ENV') === 'testing' ? 4 : 12])) {
            $this->db->update('users', $id, ['password_hash' => PasswordPolicy::hash($password)]);
        }
        $this->remember($id, (int) $row['session_version']);

        return $id;
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->user = null;
        $this->resolved = true;
    }

    /** Says nothing about whether the account exists. */
    public function requestReset(string $email): void
    {
        $row = $this->db->one("SELECT id, email, full_name, reset_expires_at FROM users WHERE email = ? AND status = 'active'", [mb_strtolower($email)]);
        if ($row === null) {
            return;
        }
        // One email every few minutes is enough. It stops the form being used to flood an inbox.
        $expires = is_string($row['reset_expires_at']) ? (int) strtotime($row['reset_expires_at']) : 0;
        if ($expires > time() + (self::RESET_MINUTES - 5) * 60) {
            return;
        }
        $link = $this->issueLink((int) $row['id'], self::RESET_MINUTES);
        $this->mailer->send(
            (string) $row['email'],
            'Reset your attachment system password',
            "Hello {$row['full_name']}\n\nOpen this link within an hour to choose a new password:\n{$link}\n\nIf you did not ask for this, ignore this email. Your password has not changed.",
        );
    }

    public function invite(int $userId, string $email, string $name): void
    {
        $link = $this->issueLink($userId, self::INVITE_MINUTES);
        $this->mailer->send(
            $email,
            'Your attachment system account',
            "Hello {$name}\n\nAn account has been created for you. Choose a password within three days:\n{$link}",
        );
    }

    public function issueLink(int $userId, int $minutes): string
    {
        $token = bin2hex(random_bytes(32));
        // Only the hash is stored, so a leaked database cannot be used to reset passwords.
        $this->db->update('users', $userId, [
            'reset_token_hash' => hash('sha256', $token),
            'reset_expires_at' => date('Y-m-d H:i:s', time() + $minutes * 60),
        ]);

        return rtrim($this->config->require('APP_URL'), '/') . '/reset-password?token=' . $token;
    }

    public function userForToken(string $token): ?int
    {
        $row = $this->db->one(
            "SELECT id FROM users WHERE reset_token_hash = ? AND reset_expires_at > ? AND status = 'active'",
            [hash('sha256', $token), date('Y-m-d H:i:s')],
        );

        return $row === null ? null : (int) $row['id'];
    }

    /** Also signs the account out everywhere else and uses up any reset link. */
    public function setPassword(int $userId, string $password): void
    {
        $this->db->run(
            'UPDATE users SET password_hash = ?, session_version = session_version + 1, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = ?',
            [PasswordPolicy::hash($password), $userId],
        );
    }

    public function changePassword(User $user, string $current, string $new): void
    {
        $row = $this->db->one('SELECT password_hash FROM users WHERE id = ?', [$user->id]);
        if ($row === null || !password_verify($current, (string) $row['password_hash'])) {
            throw new UserError('Your current password is not correct.');
        }
        $this->setPassword($user->id, $new);
        $this->remember($user->id, $this->db->int('SELECT session_version FROM users WHERE id = ?', [$user->id]));
    }

    private function remember(int $userId, int $version): void
    {
        $this->session->regenerate();
        $this->session->set('user_id', $userId);
        $this->session->set('session_version', $version);
        $this->resolved = false;
    }
}
