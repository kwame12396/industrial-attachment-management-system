<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Matches students to organisations.
 *
 * Each student and organisation pair gets a score out of 100. The pairs are then chosen together,
 * so the total score is as high as it can be. The old version placed students one at a time in
 * sign-up order, which let an early student take a place that suited someone else far better.
 */
final class Matching
{
    public const LOCATION = 30;
    public const FIELD = 40;
    public const SKILLS = 30;

    /**
     * @param array<string, mixed> $student
     * @param array<string, mixed> $organization
     */
    public static function score(array $student, array $organization): int
    {
        $required = self::phrases($organization['required_skills'] ?? '');
        $location = self::normalise($student['preferred_location'] ?? '') === self::normalise($organization['location'] ?? '') ? self::LOCATION : 0;

        // Field: full marks when the organisation lists it, otherwise a share for each word in common.
        $field = self::normalise($student['preferred_field'] ?? '');
        $fieldScore = 0.0;
        if ($field !== '') {
            $offered = [...$required, self::normalise($organization['industry'] ?? '')];
            $words = explode(' ', $field);
            $offeredWords = explode(' ', implode(' ', $offered));
            $fieldScore = in_array($field, $offered, true)
                ? self::FIELD
                : self::FIELD * 0.5 * count(array_intersect($words, $offeredWords)) / count($words);
        }

        // Skills: the share of the required skills the student has. Whole phrases, so Java never counts as JavaScript.
        $has = self::phrases($student['skills'] ?? '');
        $skillScore = $required === [] ? 0.0 : self::SKILLS * count(array_intersect($required, $has)) / count($required);

        return (int) round($location + $fieldScore + $skillScore);
    }

    /**
     * @param list<array<string, mixed>> $students
     * @param list<array<string, mixed>> $organizations each with id and free (places left)
     * @return list<array{student_id: int, organization_id: int, score: int}>
     */
    public static function assign(array $students, array $organizations): array
    {
        $slots = [];
        foreach ($organizations as $organization) {
            $places = min((int) $organization['free'], count($students));
            for ($i = 0; $i < $places; $i++) {
                $slots[] = $organization;
            }
        }
        if ($students === [] || $slots === []) {
            return [];
        }

        $cost = [];
        foreach ($students as $student) {
            $cache = [];
            $row = [];
            foreach ($slots as $slot) {
                $row[] = $cache[(int) $slot['id']] ??= 100 - self::score($student, $slot);
            }
            // Extra "no place" columns let the method run when there are more students than places.
            // They cost more than any real place, so a real place is always used first.
            $cost[] = array_pad($row, max(count($slots), count($students)), 101);
        }

        $matches = [];
        foreach (self::cheapestAssignment($cost) as $studentIndex => $slotIndex) {
            if (isset($slots[$slotIndex])) {
                $matches[] = [
                    'student_id' => (int) $students[$studentIndex]['id'],
                    'organization_id' => (int) $slots[$slotIndex]['id'],
                    'score' => 100 - $cost[$studentIndex][$slotIndex],
                ];
            }
        }

        return $matches;
    }

    /**
     * Hungarian algorithm. Adds one row at a time and re-routes earlier choices when that lowers the total.
     *
     * @param list<list<int>> $cost rows must not outnumber columns
     * @return array<int, int> row => column
     */
    private static function cheapestAssignment(array $cost): array
    {
        $rows = count($cost);
        $columns = count($cost[0]);
        $rowOffset = array_fill(0, $rows + 1, 0);
        $columnOffset = array_fill(0, $columns + 1, 0);
        $rowAt = array_fill(0, $columns + 1, 0);
        $previous = array_fill(0, $columns + 1, 0);

        for ($row = 1; $row <= $rows; $row++) {
            $rowAt[0] = $row;
            $column = 0;
            $least = array_fill(0, $columns + 1, PHP_INT_MAX);
            $used = array_fill(0, $columns + 1, false);
            do {
                $used[$column] = true;
                $currentRow = $rowAt[$column];
                $step = PHP_INT_MAX;
                $next = 0;
                for ($j = 1; $j <= $columns; $j++) {
                    if ($used[$j]) {
                        continue;
                    }
                    $reduced = $cost[$currentRow - 1][$j - 1] - $rowOffset[$currentRow] - $columnOffset[$j];
                    if ($reduced < $least[$j]) {
                        $least[$j] = $reduced;
                        $previous[$j] = $column;
                    }
                    if ($least[$j] < $step) {
                        $step = $least[$j];
                        $next = $j;
                    }
                }
                for ($j = 0; $j <= $columns; $j++) {
                    if ($used[$j]) {
                        $rowOffset[$rowAt[$j]] += $step;
                        $columnOffset[$j] -= $step;
                    } else {
                        $least[$j] -= $step;
                    }
                }
                $column = $next;
            } while ($rowAt[$column] !== 0);

            do {
                $rowAt[$column] = $rowAt[$previous[$column]];
                $column = $previous[$column];
            } while ($column !== 0);
        }

        $result = [];
        for ($j = 1; $j <= $columns; $j++) {
            if ($rowAt[$j] !== 0) {
                $result[$rowAt[$j] - 1] = $j - 1;
            }
        }
        ksort($result);

        return $result;
    }

    /** @return list<string> */
    private static function phrases(mixed $list): array
    {
        $phrases = array_map(self::normalise(...), explode(',', is_string($list) ? $list : ''));

        return array_values(array_unique(array_filter($phrases, static fn (string $phrase): bool => $phrase !== '')));
    }

    private static function normalise(mixed $text): string
    {
        return is_string($text) ? mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $text))) : '';
    }
}
