<?php

declare(strict_types=1);

namespace App\Domain;

final class Role
{
    public const COORDINATOR = 'coordinator';
    public const STUDENT = 'student';
    public const INDUSTRIAL = 'industrial_supervisor';
    public const UNIVERSITY = 'university_supervisor';

    public const LABELS = [
        self::COORDINATOR => 'Coordinator',
        self::STUDENT => 'Student',
        self::INDUSTRIAL => 'Industrial supervisor',
        self::UNIVERSITY => 'University supervisor',
    ];
}
