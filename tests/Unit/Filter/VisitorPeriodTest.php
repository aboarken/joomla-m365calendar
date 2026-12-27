<?php

/**
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace M365Integration\Tests\Unit\Filter;

use Joomla\Component\M365integration\Administrator\Filter\VisitorPeriod;
use PHPUnit\Framework\TestCase;

/**
 * The period a visitor looks at: this month first, then whatever was chosen.
 */
final class VisitorPeriodTest extends TestCase
{
    private \DateTimeImmutable $today;

    private VisitorPeriod $thisMonth;

    protected function setUp(): void
    {
        $this->today     = new \DateTimeImmutable('2026-12-27 10:00:00', new \DateTimeZone('UTC'));
        $this->thisMonth = new VisitorPeriod(12, 2026);
    }

    /**
     * @param  mixed  $month
     * @param  mixed  $year
     */
    private function listPeriod(?VisitorPeriod $stored, $month = null, $year = null, string $link = '', bool $dates = false, bool $datesChanged = false): VisitorPeriod
    {
        return VisitorPeriod::resolve('list', $stored, $this->thisMonth, $month, $year, $link, $this->today, $dates, $datesChanged);
    }

    public function testTheListOpensOnThisMonth(): void
    {
        $period = $this->listPeriod(null);

        $this->assertSame([12, 2026], [$period->month, $period->year]);
        $this->assertSame(['2026-12-01', '2026-12-31'], $period->dates());
        $this->assertSame('2026-11', $period->neighbour(-1));
        $this->assertSame('2027-01', $period->neighbour(1));
    }

    public function testAMenuItemCanOpenOnAllEvents(): void
    {
        $period = VisitorPeriod::resolve('list', null, new VisitorPeriod(), null, null, '', $this->today);

        $this->assertSame([0, 0], [$period->month, $period->year]);
        $this->assertNull($period->dates());
        $this->assertSame('', $period->neighbour(1));
    }

    public function testAFormThatSendsTheMonthShownChangesNothing(): void
    {
        $period = $this->listPeriod(null, '12', '2026');

        $this->assertTrue($period->equals($this->thisMonth));
    }

    public function testPreviousAndNextMonthLinks(): void
    {
        $january = $this->listPeriod(null, null, null, '2027-01');

        $this->assertSame([1, 2027], [$january->month, $january->year]);
        $this->assertSame('2026-12', $january->neighbour(-1));

        // The month reached is remembered: a later page without a link stays there.
        $this->assertTrue($this->listPeriod($january)->equals($january));
    }

    public function testSearchAllDatesLink(): void
    {
        $period = $this->listPeriod(null, null, null, VisitorPeriod::ALL);

        $this->assertSame([0, 0], [$period->month, $period->year]);
        $this->assertNull($period->dates());

        // The month view keeps its month.
        $grid = VisitorPeriod::resolve('month', new VisitorPeriod(3, 2027), $this->thisMonth, null, null, VisitorPeriod::ALL, $this->today);

        $this->assertSame('2027-03', $grid->monthKey());
    }

    public function testAMonthFieldChangeWinsOverTheStoredMonth(): void
    {
        $period = $this->listPeriod(new VisitorPeriod(1, 2027), '3', '2027');

        $this->assertSame([3, 2027], [$period->month, $period->year]);
    }

    public function testAllMonthsShowsTheWholeYear(): void
    {
        $period = $this->listPeriod(null, '', '2026');

        $this->assertSame([0, 2026], [$period->month, $period->year]);
        $this->assertSame(['2026-01-01', '2026-12-31'], $period->dates());
        $this->assertSame('', $period->monthKey());
        $this->assertSame('', $period->neighbour(-1));
    }

    public function testAllYearsShowsEverything(): void
    {
        // The Year field is cleared while a month is shown: the form still sends that month.
        $period = $this->listPeriod(null, '12', '');

        $this->assertSame([0, 0], [$period->month, $period->year]);
    }

    public function testAMonthChosenWhileEverythingIsShownIsOfThisYear(): void
    {
        $period = $this->listPeriod(new VisitorPeriod(), '3', '');

        $this->assertSame([3, 2026], [$period->month, $period->year]);
    }

    public function testNonsenseCountsAsNotSent(): void
    {
        foreach ([['13', '2026'], ['12', '99999'], [['x'], ['y']], ['-1', 'abc'], ['1.5', '1969']] as [$month, $year]) {
            $this->assertTrue($this->listPeriod(null, $month, $year)->equals($this->thisMonth));
        }

        $this->assertTrue($this->listPeriod(null, null, null, '2026-13')->equals($this->thisMonth));
        $this->assertTrue($this->listPeriod(null, null, null, '1969-12')->equals($this->thisMonth));
    }

    public function testADateRangeReplacesTheMonth(): void
    {
        // From / To given for the first time, the form still sends the month shown.
        $period = $this->listPeriod(null, '12', '2026', '', true, true);

        $this->assertSame([0, 0], [$period->month, $period->year]);
        $this->assertFalse($period->clearDates);

        // Later pages keep the range.
        $this->assertSame([0, 0], [$this->listPeriod($period, '', '', '', true)->month, $this->listPeriod($period, '', '', '', true)->year]);
    }

    public function testChoosingAMonthAgainDropsTheDateRange(): void
    {
        $period = $this->listPeriod(new VisitorPeriod(), '3', '', '', true);

        $this->assertSame([3, 2026], [$period->month, $period->year]);
        $this->assertTrue($period->clearDates);

        $linked = $this->listPeriod(new VisitorPeriod(), null, null, '2027-02', true);

        $this->assertSame([2, 2027], [$linked->month, $linked->year]);
        $this->assertTrue($linked->clearDates);
    }

    public function testTheMonthViewAlwaysShowsOneMonth(): void
    {
        $resolve = fn (?VisitorPeriod $stored, $month = null, $year = null, string $link = ''): VisitorPeriod
            => VisitorPeriod::resolve('month', $stored, $this->thisMonth, $month, $year, $link, $this->today, false, false);

        // Everything was shown in the list: the grid shows this month.
        $this->assertSame('2026-12', $resolve(new VisitorPeriod())->monthKey());
        // "All months" keeps the month shown.
        $this->assertSame('2027-03', $resolve(new VisitorPeriod(3, 2027), '', '2027')->monthKey());
        // "All years" keeps the year shown.
        $this->assertSame('2027-03', $resolve(new VisitorPeriod(3, 2027), '3', '')->monthKey());
        // The fields move the grid, and so do the links.
        $this->assertSame('2030-05', $resolve(new VisitorPeriod(3, 2027), '5', '2030')->monthKey());
        $this->assertSame('2031-05', $resolve(null, null, null, '2031-05')->monthKey());
    }

    public function testNeighboursStopAtTheSupportedYears(): void
    {
        $this->assertSame('', (new VisitorPeriod(1, VisitorPeriod::MIN_YEAR))->neighbour(-1));
        $this->assertSame('', (new VisitorPeriod(12, VisitorPeriod::MAX_YEAR))->neighbour(1));
        $this->assertSame(['2028-02-01', '2028-02-29'], (new VisitorPeriod(2, 2028))->dates());
    }
}
