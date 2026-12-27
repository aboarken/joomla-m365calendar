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
 * Combines the menu item's preset filters with the visitor's filters.
 *
 * The result is always the AND of both: visitor input can narrow the result
 * but never widen it. Visitor values outside the preset (a calendar or
 * category that the preset does not allow) are ignored.
 *
 * @since  0.1.0
 */
final class FilterResolver
{
    /**
     * Resolve the effective filter.
     *
     * @param   PresetFilter        $preset        Menu item preset (trusted, admin-defined).
     * @param   VisitorFilter       $visitor       Visitor input (untrusted).
     * @param   integer[]           $accessibleIds Published calendars the visitor's view levels allow.
     * @param   \DateTimeImmutable  $now           Now.
     * @param   \DateTimeZone       $siteTz        Zone for fixed preset dates.
     * @param   \DateTimeZone       $visitorTz     Zone for visitor dates and for what "now" means for all-day events.
     *
     * @return  EffectiveFilter
     *
     * @since   0.1.0
     */
    public static function resolve(
        PresetFilter $preset,
        VisitorFilter $visitor,
        array $accessibleIds,
        \DateTimeImmutable $now,
        \DateTimeZone $siteTz,
        \DateTimeZone $visitorTz
    ): EffectiveFilter {
        $accessibleIds = array_values(array_unique(array_map('intval', $accessibleIds)));

        // Calendars: preset ∩ accessible, then optionally the one the visitor picked from that set.
        $allowed = $preset->calendarIds === []
            ? $accessibleIds
            : array_values(array_intersect(array_map('intval', $preset->calendarIds), $accessibleIds));

        $calendarIds = $allowed;

        if ($visitor->calendarId > 0 && \in_array($visitor->calendarId, $allowed, true)) {
            $calendarIds = [$visitor->calendarId];
        }

        // Categories: preset list (null = any), optionally narrowed to the visitor's pick.
        $categories = $preset->categories === [] ? null : array_values($preset->categories);

        if ($visitor->category !== '' && ($categories === null || \in_array($visitor->category, $categories, true))) {
            $categories = [$visitor->category];
        }

        $subjectTerms  = $preset->keyword !== '' ? [$preset->keyword] : [];
        $locationTerms = array_values(array_filter([$preset->location, $visitor->location], static fn (string $v): bool => $v !== ''));

        // Time bounds. Every bound exists twice: as an instant for timed events and as
        // "floating" wall-clock time for all-day events, which are stored as plain dates
        // (midnight to midnight, written as UTC) and belong to a day, not to an instant.
        $endAfter    = [null, null];
        $startBefore = [null, null];
        $endBefore   = [null, null];
        $nowBound    = [$now, self::floating($now, $visitorTz)];

        foreach ([$preset->timeRange, $visitor->timeRange] as $range) {
            if ($range === 'upcoming') {
                $endAfter = self::tighten($endAfter, $nowBound, true);
            } elseif ($range === 'past') {
                $endBefore = self::tighten($endBefore, $nowBound, false);
            }
        }

        switch ($preset->dateMode) {
            case 'next':
                $endAfter    = self::tighten($endAfter, $nowBound, true);
                $startBefore = self::tighten($startBefore, self::shift($nowBound, '+' . $preset->days . ' days'), false);
                break;

            case 'last':
                $endAfter    = self::tighten($endAfter, self::shift($nowBound, '-' . $preset->days . ' days'), true);
                $startBefore = self::tighten($startBefore, $nowBound, false);
                break;

            case 'fixed':
                if ($preset->dateFrom !== '') {
                    $endAfter = self::tighten($endAfter, self::dayBound($preset->dateFrom, $siteTz, 0), true);
                }

                if ($preset->dateTo !== '') {
                    $startBefore = self::tighten($startBefore, self::dayBound($preset->dateTo, $siteTz, 1), false);
                }
                break;
        }

        if ($visitor->dateFrom !== '') {
            $endAfter = self::tighten($endAfter, self::dayBound($visitor->dateFrom, $visitorTz, 0), true);
        }

        if ($visitor->dateTo !== '') {
            $startBefore = self::tighten($startBefore, self::dayBound($visitor->dateTo, $visitorTz, 1), false);
        }

        // Event type.
        $impossible = false;
        $allDay     = match ($preset->eventType) {
            'allday' => true,
            'timed'  => false,
            default  => null,
        };

        if ($visitor->eventType !== 'all') {
            $wanted = $visitor->eventType === 'allday';

            if ($allDay === null) {
                $allDay = $wanted;
            } elseif ($allDay !== $wanted) {
                $impossible = true;
            }
        }

        return new EffectiveFilter(
            $calendarIds,
            $categories,
            $subjectTerms,
            $locationTerms,
            $visitor->search,
            $endAfter[0],
            $startBefore[0],
            $endBefore[0],
            $allDay,
            $impossible,
            $endAfter[1],
            $startBefore[1],
            $endBefore[1]
        );
    }

    /**
     * Combine two bounds, keeping the later (lower bounds) or earlier (upper bounds) one,
     * separately for the instant and the floating value.
     *
     * @param   array{0: \DateTimeImmutable|null, 1: \DateTimeImmutable|null}  $current  Current bound.
     * @param   array{0: \DateTimeImmutable, 1: \DateTimeImmutable}            $bound    New bound.
     * @param   boolean                                                        $lower    Lower bound (keep the later one).
     *
     * @return  array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     *
     * @since   0.1.3
     */
    private static function tighten(array $current, array $bound, bool $lower): array
    {
        return $lower
            ? [self::later($current[0], $bound[0]), self::later($current[1], $bound[1])]
            : [self::earlier($current[0], $bound[0]), self::earlier($current[1], $bound[1])];
    }

    /**
     * Move a bound by a relative amount.
     *
     * @param   array{0: \DateTimeImmutable, 1: \DateTimeImmutable}  $bound     Bound.
     * @param   string                                               $modifier  E.g. "+30 days".
     *
     * @return  array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     *
     * @since   0.1.3
     */
    private static function shift(array $bound, string $modifier): array
    {
        return [$bound[0]->modify($modifier), $bound[1]->modify($modifier)];
    }

    /**
     * Midnight of a Y-m-d date (plus whole days) in a zone: as an instant and floating.
     *
     * The days are added in the zone itself, so a day with a clock change keeps its real length.
     *
     * @param   string         $date  Y-m-d.
     * @param   \DateTimeZone  $tz    Zone.
     * @param   integer        $days  Days to add.
     *
     * @return  array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     *
     * @since   0.1.3
     */
    private static function dayBound(string $date, \DateTimeZone $tz, int $days): array
    {
        $utc   = new \DateTimeZone('UTC');
        // The wall-clock midnight of the target date, computed without a time zone, so a
        // zone whose clocks change at midnight (Cairo, Santiago) cannot shift it to 01:00.
        $floating = (new \DateTimeImmutable($date . ' 00:00:00', $utc))->modify('+' . $days . ' days');
        $local    = new \DateTimeImmutable($floating->format('Y-m-d') . ' 00:00:00', $tz);

        return [$local->setTimezone($utc), $floating];
    }

    /**
     * The wall-clock time of an instant in a zone, written as UTC ("floating"),
     * for comparing with all-day events.
     *
     * @param   \DateTimeImmutable  $instant  Instant.
     * @param   \DateTimeZone       $tz       Zone whose wall clock counts.
     *
     * @return  \DateTimeImmutable
     *
     * @since   0.1.3
     */
    public static function floating(\DateTimeImmutable $instant, \DateTimeZone $tz): \DateTimeImmutable
    {
        return new \DateTimeImmutable($instant->setTimezone($tz)->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
    }

    /**
     * The later of two optional dates.
     *
     * @param   \DateTimeImmutable|null  $a  First.
     * @param   \DateTimeImmutable       $b  Second.
     *
     * @return  \DateTimeImmutable
     *
     * @since   0.1.0
     */
    public static function later(?\DateTimeImmutable $a, \DateTimeImmutable $b): \DateTimeImmutable
    {
        return $a === null || $b > $a ? $b : $a;
    }

    /**
     * The earlier of two optional dates.
     *
     * @param   \DateTimeImmutable|null  $a  First.
     * @param   \DateTimeImmutable       $b  Second.
     *
     * @return  \DateTimeImmutable
     *
     * @since   0.1.0
     */
    public static function earlier(?\DateTimeImmutable $a, \DateTimeImmutable $b): \DateTimeImmutable
    {
        return $a === null || $b < $a ? $b : $a;
    }

    /**
     * Midnight of a Y-m-d date in a zone, as UTC.
     *
     * @param   string         $date  Y-m-d.
     * @param   \DateTimeZone  $tz    Zone.
     *
     * @return  \DateTimeImmutable
     *
     * @since   0.1.0
     */
    public static function dayStart(string $date, \DateTimeZone $tz): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($date . ' 00:00:00', $tz))->setTimezone(new \DateTimeZone('UTC'));
    }
}
