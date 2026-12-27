<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\WeekPlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WeekPlanTest extends TestCase
{
    /** @return iterable<string, array{string, array<int, string>, string}> */
    public static function firstWeek(): iterable
    {
        yield 'before it starts' => ['2027-01-03', [], 'upcoming'];
        yield 'first day' => ['2027-01-04', [], 'open'];
        yield 'last day to write it' => ['2027-01-10', [], 'open'];
        yield 'one day late' => ['2027-01-11', [], 'overdue'];
        yield 'a late draft is still overdue' => ['2027-01-11', [1 => 'draft'], 'overdue'];
        yield 'draft in time' => ['2027-01-06', [1 => 'draft'], 'draft'];
        yield 'submitted stays submitted' => ['2027-03-01', [1 => 'submitted'], 'submitted'];
        yield 'verified stays verified' => ['2027-03-01', [1 => 'reviewed'], 'reviewed'];
        yield 'returned needs attention' => ['2027-01-20', [1 => 'returned'], 'returned'];
    }

    /** @param array<int, string> $statuses */
    #[DataProvider('firstWeek')]
    public function testStateOfTheFirstWeek(string $today, array $statuses, string $expected): void
    {
        self::assertSame($expected, WeekPlan::build('2027-01-04', 8, $statuses, $today)[0]['state']);
    }

    public function testMissingWeeksCloseWithThePlacement(): void
    {
        $states = array_column(WeekPlan::build('2027-01-04', 4, [1 => 'reviewed', 2 => 'draft', 3 => 'returned'], '2027-01-20', true), 'state');

        self::assertSame(['reviewed', 'closed', 'returned', 'closed'], $states);
    }

    public function testWeeksRunMondayToFriday(): void
    {
        $plan = WeekPlan::build('2027-01-04', 2, [], '2027-01-04');

        self::assertCount(2, $plan);
        self::assertSame(['2027-01-11', '2027-01-15'], [$plan[1]['start'], $plan[1]['end']]);
    }
}
