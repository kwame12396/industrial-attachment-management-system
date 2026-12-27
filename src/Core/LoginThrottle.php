<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Slows down password guessing. The tight limit is per account and address together,
 * so a stranger cannot lock someone out just by typing their email.
 */
final class LoginThrottle
{
    public const PER_PAIR = 5;
    public const PER_ACCOUNT = 30;
    public const PER_ADDRESS = 30;
    public const MINUTES = 15;

    public function __construct(private readonly Db $db)
    {
    }

    public function blocked(string $email, string $ip): bool
    {
        $row = $this->db->one(
            'SELECT COALESCE(SUM(email = ? AND ip_address = ?), 0) AS pair, COALESCE(SUM(email = ?), 0) AS account,
                    COALESCE(SUM(ip_address = ?), 0) AS address
             FROM login_attempts
             WHERE (email = ? OR ip_address = ?) AND attempted_at > NOW() - INTERVAL ' . self::MINUTES . ' MINUTE',
            [$email, $ip, $email, $ip, $email, $ip],
        ) ?? [];

        return ($row['pair'] ?? 0) >= self::PER_PAIR
            || ($row['account'] ?? 0) >= self::PER_ACCOUNT
            || ($row['address'] ?? 0) >= self::PER_ADDRESS;
    }

    public function record(string $email, string $ip): void
    {
        $this->db->insert('login_attempts', ['email' => mb_substr($email, 0, 150), 'ip_address' => $ip]);
        $this->db->run('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    }

    public function clear(string $email, string $ip): void
    {
        $this->db->run('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?', [$email, $ip]);
    }
}
