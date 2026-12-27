<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Site\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Component\M365integration\Administrator\Filter\EffectiveFilter;
use Joomla\Component\M365integration\Administrator\Filter\FilterResolver;
use Joomla\Component\M365integration\Administrator\Filter\PresetFilter;
use Joomla\Component\M365integration\Administrator\Filter\VisitorFilter;
use Joomla\Component\M365integration\Administrator\Filter\VisitorPeriod;
use Joomla\Component\M365integration\Site\Service\EventRepository;
use Joomla\Database\QueryInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Model of the "Calendar" menu item: list and month display.
 *
 * Preset filters come only from the active menu item's params; visitor
 * filters (GET, sticky per Itemid) are ANDed with them and can never widen
 * the result. Only local tables are queried.
 *
 * @since  0.1.0
 */
class CalendarModel extends ListModel
{
    /**
     * Visitor filter keys and their input filters.
     *
     * @var    array<string, string>
     * @since  0.1.0
     */
    public const VISITOR_FILTERS = [
        'search'   => 'string',
        'from'     => 'string',
        'to'       => 'string',
        'calendar' => 'uint',
        'category' => 'string',
        'location' => 'string',
        'time'     => 'cmd',
        'month'    => 'uint',
        'year'     => 'uint',
    ];

    /**
     * Menu item param that shows each visitor filter.
     *
     * @var    array<string, string>
     * @since  0.1.0
     */
    public const VISITOR_FILTER_SWITCHES = [
        'search'   => 'filter_show_search',
        'from'     => 'filter_show_dates',
        'to'       => 'filter_show_dates',
        'calendar' => 'filter_show_calendar',
        'category' => 'filter_show_category',
        'location' => 'filter_show_location',
        'time'     => 'filter_show_time',
        'month'    => 'filter_show_month',
        'year'     => 'filter_show_year',
    ];

    /**
     * Switches that are off unless the menu item turns them on (all others are on).
     *
     * @var    array<string, int>
     * @since  0.3.1
     */
    public const SWITCH_DEFAULTS = [
        'filter_show_dates' => 0,
    ];

    /**
     * Rows shown at most in the month view.
     *
     * @var    integer
     * @since  0.1.0
     */
    public const MONTH_LIMIT = 1000;

    /**
     * Cached effective filter.
     *
     * @var    EffectiveFilter|null
     * @since  0.1.0
     */
    private ?EffectiveFilter $effective = null;

    /**
     * Method to auto-populate the model state.
     *
     * @param   string  $ordering   Unused.
     * @param   string  $direction  Unused.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    protected function populateState($ordering = null, $direction = null)
    {
        $app    = Factory::getApplication();
        $input  = $app->getInput();
        $menu   = $app->getMenu()->getActive();
        $itemId = $menu && $menu->component === 'com_m365integration' && ($menu->query['view'] ?? '') === 'calendar' ? (int) $menu->id : 0;

        // The list only exists under a Calendar menu item: without one there are no
        // preset filters, so nothing may be shown, whichever controller task got here.
        if ($itemId === 0) {
            throw new \Exception(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
        }

        // Display options: component options merged with the menu item.
        $params = $app->getParams('com_m365integration');
        // Preset filters: the menu item's own params only.
        $menuParams = $menu->getParams();

        $this->setState('params', $params);
        $this->setState('menu.params', $menuParams);
        $this->setState('menu.id', $itemId);

        $context       = 'com_m365integration.calendar.' . $itemId;
        $this->context = $context;

        if ($input->getBool('filter_reset')) {
            foreach (array_keys(self::VISITOR_FILTERS) as $key) {
                $app->setUserState($context . '.filter.' . $key, null);
            }

            $app->setUserState($context . '.period', null);
        }

        // The dates given before this request: a changed date wins over the month shown.
        $datesBefore = [$app->getUserState($context . '.filter.from'), $app->getUserState($context . '.filter.to')];
        $visitor     = [];
        $fieldMonth  = null;
        $fieldYear   = null;

        if ((int) $params->get('show_filter_bar', 1) === 1) {
            foreach (self::VISITOR_FILTERS as $key => $filter) {
                $switch = self::VISITOR_FILTER_SWITCHES[$key];

                if ((int) $params->get($switch, self::SWITCH_DEFAULTS[$switch] ?? 1) !== 1) {
                    continue;
                }

                // Month and Year are a period (below), not a filter of their own.
                if ($key === 'month') {
                    $fieldMonth = $input->get('filter_month', null, 'raw');
                } elseif ($key === 'year') {
                    $fieldYear = $input->get('filter_year', null, 'raw');
                } else {
                    $visitor[$key] = $app->getUserStateFromRequest($context . '.filter.' . $key, 'filter_' . $key, '', $filter);
                }
            }
        }

        // List or month, with an optional toggle.
        $mode = (string) $params->get('display_mode', 'list');

        if ((int) $params->get('show_view_toggle', 1) === 1) {
            $requested = $app->getUserStateFromRequest($context . '.mode', 'mode', $mode, 'cmd');
            $mode      = \is_string($requested) ? $requested : $mode;
        }

        $mode = \in_array($mode, ['list', 'month'], true) ? $mode : 'list';
        $this->setState('display.mode', $mode);

        // The period shown: this month unless the visitor chose another one (sticky, like the filters).
        $today   = new \DateTimeImmutable('now', $this->userTimezone());
        $default = (string) $params->get('list_period', 'month') === 'all'
            ? new VisitorPeriod()
            : new VisitorPeriod((int) $today->format('n'), (int) $today->format('Y'));
        $stored  = $app->getUserState($context . '.period');
        $stored  = \is_array($stored) && isset($stored['m'], $stored['y']) ? new VisitorPeriod((int) $stored['m'], (int) $stored['y']) : null;

        // Request values can be arrays (month[]=x): those count as not given.
        $link  = $input->get('month', '', 'raw');
        $dates = array_map(
            static fn ($value): string => \is_scalar($value) ? PresetFilter::date((string) $value) : '',
            [$visitor['from'] ?? '', $visitor['to'] ?? '']
        );
        $datesBefore = array_map(static fn ($value): string => \is_scalar($value) ? PresetFilter::date((string) $value) : '', $datesBefore);

        $period = VisitorPeriod::resolve(
            $mode,
            $stored,
            $default,
            $fieldMonth,
            $fieldYear,
            \is_string($link) ? $link : '',
            $today,
            $mode === 'list' && $dates !== ['', ''],
            $dates !== $datesBefore
        );

        $app->setUserState($context . '.period', ['m' => $period->month, 'y' => $period->year]);

        if ($period->clearDates) {
            $app->setUserState($context . '.filter.from', '');
            $app->setUserState($context . '.filter.to', '');
            unset($visitor['from'], $visitor['to']);
        }

        if ($mode === 'list' && ($range = $period->dates()) !== null) {
            // List: the period as a date range.
            [$visitor['from'], $visitor['to']] = $range;
        }

        $this->setState('filter.month', $period->month);
        $this->setState('filter.year', $period->year);
        $this->setState('filter.period', $period);
        // "Clear filters" is offered when the list shows another period than the one it opens on.
        $this->setState('filter.period_changed', $mode === 'list' && !$period->equals($default));
        $this->setState('filter.visitor', VisitorFilter::fromArray($visitor));
        $this->setState('display.month', $period->monthKey() ?: $today->format('Y-m'));
        $this->setState('display.today', $today->format('Y-m'));

        // Sorting: the menu item's order.
        $sort = (string) $params->get('default_ordering', 'start_asc');
        $this->setState('list.sort', isset(EventRepository::SORTS[$sort]) ? $sort : 'start_asc');

        $limit = max(1, min(100, (int) $params->get('events_per_page', 20)));
        $this->setState('list.limit', $limit);
        $this->setState('list.start', $input->getUint('limitstart', 0));
    }

    /**
     * Store ID.
     *
     * @param   string  $id  A prefix for the store id.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('menu.id');
        $id .= ':' . serialize($this->getState('filter.visitor'));
        $id .= ':' . $this->getState('display.mode') . ':' . $this->getState('display.month');
        $id .= ':' . $this->getState('list.sort');

        return parent::getStoreId($id);
    }

    /**
     * In month mode all events of the visible grid are loaded (bounded).
     *
     * @return  integer
     *
     * @since   0.1.0
     */
    public function getStart()
    {
        return $this->getState('display.mode') === 'month' ? 0 : parent::getStart();
    }

    /**
     * Get the items (month mode: without pagination).
     *
     * @return  object[]
     *
     * @since   0.1.0
     */
    public function getItems()
    {
        if ($this->getState('display.mode') === 'month') {
            $store = $this->getStoreId('month');

            if (!isset($this->cache[$store])) {
                $this->cache[$store] = $this->getDatabase()->setQuery($this->getListQuery(), 0, self::MONTH_LIMIT)->loadObjectList();
            }

            return $this->cache[$store];
        }

        return parent::getItems() ?: [];
    }

    /**
     * Build the list query.
     *
     * @return  QueryInterface
     *
     * @since   0.1.0
     */
    protected function getListQuery()
    {
        return $this->getRepository()->eventsQuery($this->getEffectiveFilter(), $this->viewLevels(), (string) $this->getState('list.sort'));
    }

    /**
     * The effective filter: preset AND visitor (AND the month range in month mode).
     *
     * @return  EffectiveFilter
     *
     * @since   0.1.0
     */
    public function getEffectiveFilter(): EffectiveFilter
    {
        if ($this->effective !== null) {
            return $this->effective;
        }

        $filter = FilterResolver::resolve(
            PresetFilter::fromParams($this->getState('menu.params')),
            $this->getState('filter.visitor') ?? new VisitorFilter(),
            array_map(static fn (object $c): int => (int) $c->id, $this->getAccessibleCalendars()),
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            new \DateTimeZone(Factory::getApplication()->get('offset', 'UTC')),
            $this->userTimezone()
        );

        if ($this->getState('display.mode') === 'month') {
            [$from, $to] = $this->monthRange();
            $filter      = $filter->withRange($from, $to, $this->userTimezone());
        }

        return $this->effective = $filter;
    }

    /**
     * Published calendars the visitor may view.
     *
     * @return  object[]
     *
     * @since   0.1.0
     */
    public function getAccessibleCalendars(): array
    {
        return $this->getRepository()->accessibleCalendars($this->viewLevels());
    }

    /**
     * Calendars a visitor may pick: accessible AND in the menu item preset.
     *
     * @return  object[]
     *
     * @since   0.1.0
     */
    public function getVisitorCalendarOptions(): array
    {
        $preset = PresetFilter::fromParams($this->getState('menu.params'));

        return array_values(array_filter(
            $this->getAccessibleCalendars(),
            static fn (object $c): bool => $preset->calendarIds === [] || \in_array((int) $c->id, $preset->calendarIds, true)
        ));
    }

    /**
     * Years offered in the Year field: those of the stored events of the calendars
     * this menu item can show, always including the current year.
     *
     * @return  int[]  Newest first.
     *
     * @since   0.3.1
     */
    public function getYearOptions(): array
    {
        $current = (int) (new \DateTimeImmutable('now', $this->userTimezone()))->format('Y');
        $first   = $current;
        $last    = $current;
        $ids     = array_map(static fn (object $c): int => (int) $c->id, $this->getVisitorCalendarOptions());

        if ($ids !== []) {
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select(['MIN(' . $db->quoteName('start_utc') . ')', 'MAX(' . $db->quoteName('start_utc') . ')'])
                ->from($db->quoteName('#__m365integration_events'))
                ->whereIn($db->quoteName('calendar_id'), $ids);
            $row   = $db->setQuery($query)->loadRow();

            if (\is_array($row) && $row[0] !== null && $row[1] !== null) {
                $first = min($first, (int) substr((string) $row[0], 0, 4));
                $last  = max($last, (int) substr((string) $row[1], 0, 4));
            }
        }

        $first = max(1970, $first, $last - 49);
        $years = range(min(2200, $last), $first);

        // The year shown (reached with Previous / Next month) is always offered.
        $shown = (int) $this->getState('filter.year');

        if ($shown > 0 && !\in_array($shown, $years, true)) {
            $years[] = $shown;
            rsort($years);
        }

        return $years;
    }

    /**
     * The period shown, for the heading and the Previous / Next month links.
     *
     * @return  array{type: string, first: string, year: int, prev: string, next: string, today: string}
     *          type: "month", "year" or "all"; first: first day of the month (Y-m-d H:i:s);
     *          prev, next: "YYYY-MM" or ''; today: this month as "YYYY-MM" when another month is shown, else ''.
     *
     * @since   0.3.3
     */
    public function getPeriodNav(): array
    {
        /** @var VisitorPeriod $period */
        $period = $this->getState('filter.period') ?? new VisitorPeriod();
        $key    = $period->monthKey();
        $today  = (string) $this->getState('display.today');

        return [
            'type'  => $key !== '' ? 'month' : ($period->year > 0 ? 'year' : 'all'),
            'first' => $key !== '' ? $key . '-01 00:00:00' : '',
            'year'  => $period->year,
            'prev'  => $period->neighbour(-1),
            'next'  => $period->neighbour(1),
            'today' => $key !== '' && $key !== $today ? $today : '',
        ];
    }

    /**
     * Categories a visitor may pick: the preset list, or the categories used
     * in the calendars allowed by the preset.
     *
     * @return  string[]
     *
     * @since   0.1.0
     */
    public function getCategoryOptions(): array
    {
        $preset = PresetFilter::fromParams($this->getState('menu.params'));

        if ($preset->categories !== []) {
            return $preset->categories;
        }

        $calendarIds = array_map(static fn (object $c): int => (int) $c->id, $this->getVisitorCalendarOptions());

        // The preset alone (no visitor input): what this menu item can show at all.
        $presetOnly = FilterResolver::resolve(
            $preset,
            new VisitorFilter(),
            $calendarIds,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            new \DateTimeZone(Factory::getApplication()->get('offset', 'UTC')),
            $this->userTimezone()
        );

        return $this->getRepository()->categories(
            $calendarIds,
            $presetOnly,
            md5((string) $this->getState('menu.params') . '|' . $this->userTimezone()->getName())
        );
    }

    /**
     * Month grid with the loaded events placed on each day they cover.
     *
     * @param   object[]  $items  Events.
     *
     * @return  array{month: string, prev: string, next: string, first: string, weekdays: int[], weeks: array<int, array<int, array{date: string, day: int, inMonth: bool, today: bool, events: object[]}>>}
     *
     * @since   0.1.0
     */
    public function getMonthGrid(array $items): array
    {
        $tz        = $this->userTimezone();
        $month     = (string) $this->getState('display.month');
        $first     = new \DateTimeImmutable($month . '-01 00:00:00', $tz);
        $weekStart = (int) ComponentHelper::getParams('com_m365integration')->get('week_start', 1);
        [$gridStart, $gridEnd] = $this->monthRange();
        $gridStart = $gridStart->setTimezone($tz);
        $gridEnd   = $gridEnd->setTimezone($tz);
        $today     = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');

        // Index events per local date.
        $byDay = [];

        foreach ($items as $item) {
            foreach ($this->eventDays($item, $tz) as $day) {
                $byDay[$day][] = $item;
            }
        }

        $weeks = [];
        $week  = [];

        for ($day = $gridStart; $day < $gridEnd; $day = $day->modify('+1 day')) {
            $key    = $day->format('Y-m-d');
            $week[] = [
                'date'    => $key,
                'day'     => (int) $day->format('j'),
                'inMonth' => $day->format('Y-m') === $month,
                'today'   => $key === $today,
                'events'  => $byDay[$key] ?? [],
            ];

            if (\count($week) === 7) {
                $weeks[] = $week;
                $week    = [];
            }
        }

        $weekdays = [];

        for ($i = 0; $i < 7; $i++) {
            $weekdays[] = ($weekStart + $i) % 7;
        }

        return [
            'month'    => $month,
            'prev'     => $first->modify('-1 month')->format('Y-m'),
            'next'     => $first->modify('+1 month')->format('Y-m'),
            'first'    => $first->format('Y-m-d H:i:s'),
            'weekdays' => $weekdays,
            'weeks'    => $weeks,
        ];
    }

    /**
     * Local dates an event covers.
     *
     * @param   object         $item  Event row.
     * @param   \DateTimeZone  $tz    Display zone.
     *
     * @return  string[]
     *
     * @since   0.1.0
     */
    private function eventDays(object $item, \DateTimeZone $tz): array
    {
        $utc = new \DateTimeZone('UTC');

        // Only the days inside the shown grid: an event that started months ago
        // must still reach the days of this month.
        [$gridStart, $gridEnd] = $this->monthRange();

        if ((int) $item->all_day === 1) {
            // All-day dates are stored as UTC midnights: use the dates as they are.
            $start = new \DateTimeImmutable(substr((string) $item->start_utc, 0, 10), $utc);
            $end   = new \DateTimeImmutable(substr((string) $item->end_utc, 0, 10), $utc);
        } else {
            $start = (new \DateTimeImmutable((string) $item->start_utc, $utc))->setTimezone($tz);
            $end   = (new \DateTimeImmutable((string) $item->end_utc, $utc))->setTimezone($tz);
            // An event ending exactly at midnight does not cover the next day.
            $end   = $end->modify('-1 second');
            $start = $start->setTime(0, 0);
            $end   = $end->setTime(0, 0)->modify('+1 day');
        }

        $first = $start->format('Y-m-d');
        $from  = max($first, $gridStart->setTimezone($tz)->format('Y-m-d'));
        $to    = min($end->format('Y-m-d'), $gridEnd->setTimezone($tz)->format('Y-m-d'));
        $days  = [];

        for ($d = new \DateTimeImmutable($from, $utc); $d->format('Y-m-d') < $to && \count($days) < 62; $d = $d->modify('+1 day')) {
            $days[] = $d->format('Y-m-d');
        }

        // A zero-length event still shows on its day.
        return $days ?: [$first];
    }

    /**
     * UTC range of the visible month grid (whole weeks).
     *
     * @return  array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     *
     * @since   0.1.0
     */
    public function monthRange(): array
    {
        $tz        = $this->userTimezone();
        $first     = new \DateTimeImmutable($this->getState('display.month') . '-01 00:00:00', $tz);
        $weekStart = (int) ComponentHelper::getParams('com_m365integration')->get('week_start', 1);
        $offset    = ((int) $first->format('w') - $weekStart + 7) % 7;
        $start     = $first->modify('-' . $offset . ' days');
        $last      = $first->modify('last day of this month');
        $endOffset = (6 - ((int) $last->format('w') - $weekStart + 7) % 7);
        $end       = $last->modify('+' . ($endOffset + 1) . ' days')->setTime(0, 0);
        $utc       = new \DateTimeZone('UTC');

        return [$start->setTimezone($utc), $end->setTimezone($utc)];
    }

    /**
     * The visitor's time zone (user setting or site default).
     *
     * @return  \DateTimeZone
     *
     * @since   0.1.0
     */
    public function userTimezone(): \DateTimeZone
    {
        $user = Factory::getApplication()->getIdentity();

        if ($user !== null) {
            return $user->getTimezone();
        }

        return new \DateTimeZone(Factory::getApplication()->get('offset', 'UTC'));
    }

    /**
     * View levels of the current user.
     *
     * @return  integer[]
     *
     * @since   0.1.0
     */
    private function viewLevels(): array
    {
        $user = Factory::getApplication()->getIdentity();

        return array_values(array_unique(array_map('intval', $user ? $user->getAuthorisedViewLevels() : [1])));
    }

    /**
     * Repository.
     *
     * @return  EventRepository
     *
     * @since   0.1.0
     */
    public function getRepository(): EventRepository
    {
        return EventRepository::create($this->getDatabase());
    }
}
