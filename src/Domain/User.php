<?php

declare(strict_types=1);

namespace App\Domain;

/** The signed-in person. profileId points at their row in students or one of the supervisor tables. */
final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $role,
        public readonly string $name,
        public readonly int $profileId,
        public readonly int $organizationId,
    ) {
    }

    public function is(string $role): bool
    {
        return $this->role === $role;
    }
}
