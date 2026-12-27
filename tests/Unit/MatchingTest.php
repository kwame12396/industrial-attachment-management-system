<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Matching;
use PHPUnit\Framework\TestCase;

final class MatchingTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function student(int $id, string $location, string $field, string $skills = ''): array
    {
        return ['id' => $id, 'preferred_location' => $location, 'preferred_field' => $field, 'skills' => $skills];
    }

    /** @return array<string, mixed> */
    private static function organization(int $id, string $location, string $skills, int $free = 1): array
    {
        return ['id' => $id, 'location' => $location, 'industry' => 'Other', 'required_skills' => $skills, 'free' => $free];
    }

    public function testPerfectMatchScoresOneHundred(): void
    {
        self::assertSame(100, Matching::score(self::student(1, 'Maun', 'Networking', 'networking,  linux'), self::organization(1, 'maun', 'Networking, Linux')));
    }

    public function testNothingInCommonScoresZero(): void
    {
        self::assertSame(0, Matching::score(self::student(1, 'Maun', 'Networking', 'Linux'), self::organization(1, 'Gaborone', 'Excel')));
    }

    public function testEmptyPreferencesEarnNothing(): void
    {
        self::assertSame(0, Matching::score(self::student(1, '', '', ''), self::organization(1, 'Gaborone', 'PHP')));
    }

    public function testJavaIsNotCountedAsJavaScript(): void
    {
        self::assertSame(0, Matching::score(self::student(1, 'Maun', 'Networking', 'Java'), self::organization(1, 'Gaborone', 'JavaScript')));
    }

    public function testChoosesTheBestTotalRatherThanFirstComeFirstServed(): void
    {
        // Student 1 suits both places. Student 2 only suits organisation 10.
        $students = [self::student(1, 'Gaborone', 'Networking', 'PHP'), self::student(2, 'Gaborone', 'Data Science', 'PHP')];
        $organizations = [self::organization(10, 'Gaborone', 'PHP'), self::organization(20, 'Maun', 'Networking, PHP')];

        self::assertSame([1 => 20, 2 => 10], array_column(Matching::assign($students, $organizations), 'organization_id', 'student_id'));
    }

    public function testNeverPlacesMoreStudentsThanThereArePlaces(): void
    {
        $students = array_map(static fn (int $id): array => self::student($id, 'Maun', 'Networking'), range(1, 5));

        self::assertCount(2, Matching::assign($students, [self::organization(1, 'Maun', 'Networking', 2)]));
    }

    public function testUsesEveryPlaceEvenWhenScoresAreZero(): void
    {
        self::assertCount(1, Matching::assign([self::student(1, 'Maun', 'Networking')], [self::organization(1, 'Kasane', 'Excel')]));
    }

    public function testHandlesNobodyAndNowhere(): void
    {
        self::assertSame([], Matching::assign([], [self::organization(1, 'Maun', 'PHP')]));
        self::assertSame([], Matching::assign([self::student(1, 'Maun', 'PHP')], [self::organization(1, 'Maun', 'PHP', 0)]));
    }

    public function testAgreesWithCheckingEveryPossibleAssignment(): void
    {
        mt_srand(7);
        $places = ['Maun', 'Gaborone', 'Kasane'];
        $fields = ['Networking', 'Data Science', 'Web Development'];
        $skills = ['PHP', 'SQL', 'Linux', 'Python'];
        for ($round = 0; $round < 40; $round++) {
            $students = $organizations = [];
            for ($i = 0; $i < 5; $i++) {
                $students[] = self::student($i, $places[mt_rand(0, 2)], $fields[mt_rand(0, 2)], $skills[mt_rand(0, 3)] . ',' . $skills[mt_rand(0, 3)]);
                $organizations[] = self::organization($i, $places[mt_rand(0, 2)], $fields[mt_rand(0, 2)] . ',' . $skills[mt_rand(0, 3)]);
            }
            self::assertSame($this->best($students, $organizations), array_sum(array_column(Matching::assign($students, $organizations), 'score')));
        }
    }

    /**
     * @param list<array<string, mixed>> $students
     * @param array<int, array<string, mixed>> $organizations
     */
    private function best(array $students, array $organizations): int
    {
        if ($students === []) {
            return 0;
        }
        $student = array_shift($students);
        $best = 0;
        foreach ($organizations as $key => $organization) {
            $rest = $organizations;
            unset($rest[$key]);
            $best = max($best, Matching::score($student, $organization) + $this->best($students, $rest));
        }

        return $best;
    }
}
