<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\Filter;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The period a visitor looks at: one month, one year or everything.
 *
 * It comes from, in this order: the Previous / Next month links, the Month
 * and Year fields, what the visitor chose earlier (sticky per menu item) and
 * the menu item's default. The month view always shows one month.
 *
 * @since  0.3.3
 */
final class VisitorPeriod
{
    public const MIN_YEAR = 1970;
    public const MAX_YEAR = 2200;

    /**
     * Value of the "month" link that shows every date.
     *
     * @var    string
     * @since  0.3.3
     */
    public const ALL = 'all';

    /**
     * Constructor.
     *
     * @param   integer  $month       Month 1-12, 0 = every month.
     * @param   integer  $year        Year, 0 = every year (then the month is 0 too).
     * @param   boolean  $clearDates  The visitor chose a period: the From / To dates given earlier no longer apply.
     *
     * @since   0.3.3
     */
    public function __construct(
        public readonly int $month = 0,
        public readonly int $year = 0,
        public readonly bool $clearDates = false
    ) {
    }

    /**
     * Work out the period.
     *
     * @param   string              $mode          "list" or "month".
     * @param   self|null           $stored        What the visitor chose earlier, if anything.
     * @param   self                $default       The list's period when nothing was chosen.
     * @param   mixed               $month         Month field of this request (null: not sent or not shown; '' or 0: every month).
     * @param   mixed               $year          Year field of this request (same).
     * @param   string              $link          "YYYY-MM" of a Previous / Next month link, "all" for every date, or ''.
     * @param   \DateTimeImmutable  $today         Today in the visitor's time zone.
     * @param   boolean             $datesGiven    The visitor gave a From or To date (list only).
     * @param   boolean             $datesChanged  ... and it differs from the one given before.
     *
     * @return  self
     *
     * @since   0.3.3
     */
    public static function resolve(
        string $mode,
        ?self $stored,
        self $default,
        mixed $month,
        mixed $year,
        string $link,
        \DateTimeImmutable $today,
        bool $datesGiven = false,
        bool $datesChanged = false
    ): self {
        $previous = $stored ?? $default;
        $m        = $previous->month;
        $y        = $previous->year;
        $month    = self::field($month, 1, 12);
        $year     = self::field($year, self::MIN_YEAR, self::MAX_YEAR);

        $monthChanged = $month !== null && $month !== $m;
        $yearChanged  = $year !== null && $year !== $y;
        $changed      = $monthChanged || $yearChanged;

        if ($changed) {
            // "Every year" chosen while a month is shown: everything.
            $m = $monthChanged ? $month : ($yearChanged && $year === 0 ? 0 : $m);
            $y = $yearChanged ? $year : $y;
        } elseif (self::isMonth($link)) {
            $y       = (int) substr($link, 0, 4);
            $m       = (int) substr($link, 5, 2);
            $changed = true;
        } elseif ($link === self::ALL) {
            // "Search all dates".
            $y       = 0;
            $m       = 0;
            $changed = true;
        }

        if ($mode === 'month') {
            // The grid needs one month: keep the part that was not chosen.
            $y = $y ?: ($previous->year ?: (int) $today->format('Y'));
            $m = $m ?: ($previous->month ?: (int) $today->format('n'));

            return new self($m, $y);
        }

        if ($datesGiven && (!$changed || $datesChanged)) {
            // A date range instead of a month.
            return new self();
        }

        if ($m > 0 && $y === 0) {
            // A month needs a year.
            $y = (int) $today->format('Y');
        }

        return new self($m, $y, $datesGiven);
    }

    /**
     * The period as "YYYY-MM" ('' unless it is one month).
     *
     * @return  string
     *
     * @since   0.3.3
     */
    public function monthKey(): string
    {
        return $this->month > 0 && $this->year > 0 ? \sprintf('%04d-%02d', $this->year, $this->month) : '';
    }

    /**
     * First and last day (Y-m-d) of the period, or null when it is everything.
     *
     * @return  array{0: string, 1: string}|null
     *
     * @since   0.3.3
     */
    public function dates(): ?array
    {
        if ($this->year === 0) {
            return null;
        }

        if ($this->month === 0) {
            return [\sprintf('%04d-01-01', $this->year), \sprintf('%04d-12-31', $this->year)];
        }

        $first = new \DateTimeImmutable(\sprintf('%04d-%02d-01', $this->year, $this->month), new \DateTimeZone('UTC'));

        return [$first->format('Y-m-d'), $first->modify('last day of this month')->format('Y-m-d')];
    }

    /**
     * The month before or after this one as "YYYY-MM" ('' outside the supported years, or when the period is not a month).
     *
     * @param   integer  $step  -1 or 1.
     *
     * @return  string
     *
     * @since   0.3.3
     */
    public function neighbour(int $step): string
    {
        if ($this->monthKey() === '') {
            return '';
        }

        $key = (new \DateTimeImmutable($this->monthKey() . '-01', new \DateTimeZone('UTC')))->modify(($step < 0 ? '-' : '+') . '1 month')->format('Y-m');

        return self::isMonth($key) ? $key : '';
    }

    /**
     * Same month and year.
     *
     * @param   self  $other  Other period.
     *
     * @return  boolean
     *
     * @since   0.3.3
     */
    public function equals(self $other): bool
    {
        return $this->month === $other->month && $this->year === $other->year;
    }

    /**
     * Whether a value is "YYYY-MM" within the supported years.
     *
     * @param   string  $value  Value.
     *
     * @return  boolean
     *
     * @since   0.3.3
     */
    public static function isMonth(string $value): bool
    {
        return preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value) === 1
            && (int) substr($value, 0, 4) >= self::MIN_YEAR
            && (int) substr($value, 0, 4) <= self::MAX_YEAR;
    }

    /**
     * A field value: null when not sent or not usable, 0 for "every", else the number.
     *
     * @param   mixed    $value  Raw request value.
     * @param   integer  $min    Smallest valid number.
     * @param   integer  $max    Largest valid number.
     *
     * @return  integer|null
     *
     * @since   0.3.3
     */
    private static function field(mixed $value, int $min, int $max): ?int
    {
        if ($value === null || !\is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '' || $value === '0') {
            return 0;
        }

        if (!ctype_digit($value) || \strlen($value) > 4) {
            return null;
        }

        return (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
    }
}
