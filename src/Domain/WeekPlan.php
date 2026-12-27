<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Works out what each week of a placement needs, from its start date and the logbooks written so far. */
final class WeekPlan
{
    /**
     * @param array<int, string> $statusByWeek week number => logbook status
     * @return list<array{number: int, start: string, end: string, state: string, label: string}>
     */
    public static function build(string $startDate, int $weeks, array $statusByWeek, string $today): array
    {
        $labels = [
            'upcoming' => 'Not started', 'open' => 'This week', 'overdue' => 'Overdue', 'draft' => 'Draft',
            'submitted' => 'Awaiting review', 'returned' => 'Returned', 'reviewed' => 'Verified',
        ];
        $first = new DateTimeImmutable($startDate);
        $plan = [];
        for ($number = 1; $number <= $weeks; $number++) {
            $start = $first->modify('+' . ($number - 1) * 7 . ' days')->format('Y-m-d');
            $end = $first->modify('+' . (($number - 1) * 7 + 4) . ' days')->format('Y-m-d');
            $status = $statusByWeek[$number] ?? null;
            // A logbook is due by the end of the weekend after the working week.
            $due = $first->modify('+' . (($number - 1) * 7 + 6) . ' days')->format('Y-m-d');
            $state = match (true) {
                $status !== null && $status !== 'draft' => $status,
                $today < $start => 'upcoming',
                $today > $due => 'overdue',
                $status === 'draft' => 'draft',
                default => 'open',
            };
            $plan[] = ['number' => $number, 'start' => $start, 'end' => $end, 'state' => $state, 'label' => $labels[$state]];
        }

        return $plan;
    }
}
