<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Language\Text;
use Joomla\Component\M365integration\Site\Helper\EventHelper;
use Joomla\Component\M365integration\Site\Model\CalendarModel;

/**
 * Visitor filter bar (GET form). Calendar and category lists only contain
 * values allowed by the menu item's preset.
 *
 * @var \Joomla\CMS\Layout\FileLayout $this
 * @var array $displayData
 */

$params     = $displayData['params'];
$visitor    = $displayData['visitor'];
$calendars  = $displayData['calendars'];
$categories = $displayData['categories'];
$sort       = $displayData['sort'];
$itemId     = (int) $displayData['itemId'];
$prefix     = 'm365integration-filter-' . $itemId . '-';
$show       = static fn (string $key): bool => (int) $params->get($key, CalendarModel::SWITCH_DEFAULTS[$key] ?? 1) === 1;
$month      = (int) ($displayData['filterMonth'] ?? 0);
$year       = (int) ($displayData['filterYear'] ?? 0);
$years      = $displayData['years'] ?? [];

// Fields shown, to lay them out on two even rows (see site.css).
$fields = (int) $show('filter_show_search')
    + 2 * (int) $show('filter_show_dates')
    + (int) $show('filter_show_month')
    + (int) $show('filter_show_year')
    + (int) ($show('filter_show_calendar') && \count($calendars) > 1)
    + (int) ($show('filter_show_category') && $categories !== [])
    + (int) $show('filter_show_location')
    + (int) $show('filter_show_time')
    + (int) $show('show_view_toggle')
    + (int) ($show('filter_show_sort') && $displayData['mode'] === 'list');
$columns    = max(1, (int) ceil($fields / 2));
$active     = $visitor->search !== '' || $visitor->dateFrom !== '' || $visitor->dateTo !== '' || $visitor->calendarId > 0
    || $visitor->category !== '' || $visitor->location !== '' || $visitor->timeRange !== 'all'
    || ($displayData['mode'] === 'list' && ($month > 0 || $year > 0));
?>
<form class="m365integration-filters card card-body mb-3" data-m365integration-autosubmit method="get" action="<?php echo $this->escape(EventHelper::calendarUrl($itemId)); ?>" role="search" aria-label="<?php echo Text::_('COM_M365INTEGRATION_FILTER_FORM_LABEL'); ?>">
    <?php // Two even rows when the box is wide enough (see site.css); otherwise the fields wrap. ?>
    <div class="row g-3 align-items-end m365integration-filter-row" style="--m365integration-filter-cols: <?php echo $columns; ?>">
        <?php if ($show('filter_show_search')) : ?>
            <div class="col-12 col-sm-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>search"><?php echo Text::_('COM_M365INTEGRATION_FILTER_SEARCH'); ?></label>
                <input type="search" class="form-control" name="filter_search" id="<?php echo $prefix; ?>search" value="<?php echo $this->escape($visitor->search); ?>" maxlength="100">
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_dates')) : ?>
            <div class="col-6 col-md-4 m365integration-filter-date">
                <label class="form-label" for="<?php echo $prefix; ?>from"><?php echo Text::_('COM_M365INTEGRATION_FILTER_FROM'); ?></label>
                <input type="date" class="form-control" name="filter_from" id="<?php echo $prefix; ?>from" value="<?php echo $this->escape($visitor->dateFrom); ?>">
            </div>
            <div class="col-6 col-md-4 m365integration-filter-date">
                <label class="form-label" for="<?php echo $prefix; ?>to"><?php echo Text::_('COM_M365INTEGRATION_FILTER_TO'); ?></label>
                <input type="date" class="form-control" name="filter_to" id="<?php echo $prefix; ?>to" value="<?php echo $this->escape($visitor->dateTo); ?>">
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_month')) : ?>
            <div class="col-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>month"><?php echo Text::_('COM_M365INTEGRATION_FILTER_MONTH'); ?></label>
                <select class="form-select" name="filter_month" id="<?php echo $prefix; ?>month">
                    <option value=""><?php echo Text::_('COM_M365INTEGRATION_FILTER_ALL_MONTHS'); ?></option>
                    <?php foreach (['JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'] as $i => $name) : ?>
                        <option value="<?php echo $i + 1; ?>"<?php echo $month === $i + 1 ? ' selected' : ''; ?>><?php echo Text::_($name); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_year')) : ?>
            <div class="col-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>year"><?php echo Text::_('COM_M365INTEGRATION_FILTER_YEAR'); ?></label>
                <select class="form-select" name="filter_year" id="<?php echo $prefix; ?>year">
                    <option value=""><?php echo Text::_('COM_M365INTEGRATION_FILTER_ALL_YEARS'); ?></option>
                    <?php foreach ($years as $option) : ?>
                        <option value="<?php echo (int) $option; ?>"<?php echo $year === (int) $option ? ' selected' : ''; ?>><?php echo (int) $option; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_calendar') && \count($calendars) > 1) : ?>
            <div class="col-12 col-sm-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>calendar"><?php echo Text::_('COM_M365INTEGRATION_FILTER_CALENDAR'); ?></label>
                <select class="form-select" name="filter_calendar" id="<?php echo $prefix; ?>calendar">
                    <option value=""><?php echo Text::_('COM_M365INTEGRATION_FILTER_ALL_CALENDARS'); ?></option>
                    <?php foreach ($calendars as $calendar) : ?>
                        <option value="<?php echo (int) $calendar->id; ?>"<?php echo (int) $calendar->id === $visitor->calendarId ? ' selected' : ''; ?>>
                            <?php echo $this->escape($calendar->title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_category') && $categories !== []) : ?>
            <div class="col-12 col-sm-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>category"><?php echo Text::_('COM_M365INTEGRATION_FILTER_CATEGORY'); ?></label>
                <select class="form-select" name="filter_category" id="<?php echo $prefix; ?>category">
                    <option value=""><?php echo Text::_('COM_M365INTEGRATION_FILTER_ALL_CATEGORIES'); ?></option>
                    <?php foreach ($categories as $category) : ?>
                        <option value="<?php echo $this->escape($category); ?>"<?php echo $category === $visitor->category ? ' selected' : ''; ?>>
                            <?php echo $this->escape($category); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_location')) : ?>
            <div class="col-12 col-sm-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>location"><?php echo Text::_('COM_M365INTEGRATION_FILTER_LOCATION'); ?></label>
                <input type="text" class="form-control" name="filter_location" id="<?php echo $prefix; ?>location" value="<?php echo $this->escape($visitor->location); ?>" maxlength="100">
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_time')) : ?>
            <div class="col-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>time"><?php echo Text::_('COM_M365INTEGRATION_FILTER_TIME'); ?></label>
                <select class="form-select" name="filter_time" id="<?php echo $prefix; ?>time">
                    <?php foreach (['all' => 'COM_M365INTEGRATION_TIME_ALL', 'upcoming' => 'COM_M365INTEGRATION_TIME_UPCOMING', 'past' => 'COM_M365INTEGRATION_TIME_PAST'] as $value => $label) : ?>
                        <option value="<?php echo $value; ?>"<?php echo $visitor->timeRange === $value ? ' selected' : ''; ?>><?php echo Text::_($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($show('show_view_toggle')) : ?>
            <div class="col-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>mode"><?php echo Text::_('COM_M365INTEGRATION_FILTER_VIEW'); ?></label>
                <select class="form-select" name="mode" id="<?php echo $prefix; ?>mode">
                    <?php foreach (['list' => 'COM_M365INTEGRATION_MODE_LIST', 'month' => 'COM_M365INTEGRATION_MODE_MONTH'] as $value => $label) : ?>
                        <option value="<?php echo $value; ?>"<?php echo $displayData['mode'] === $value ? ' selected' : ''; ?>><?php echo Text::_($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($show('filter_show_sort') && $displayData['mode'] === 'list') : ?>
            <div class="col-12 col-sm-6 col-md-4">
                <label class="form-label" for="<?php echo $prefix; ?>sort"><?php echo Text::_('COM_M365INTEGRATION_FILTER_SORT'); ?></label>
                <select class="form-select" name="list_sort" id="<?php echo $prefix; ?>sort">
                    <?php foreach (['start_asc' => 'COM_M365INTEGRATION_SORT_DATE_ASC', 'start_desc' => 'COM_M365INTEGRATION_SORT_DATE_DESC', 'title_asc' => 'COM_M365INTEGRATION_SORT_TITLE'] as $value => $label) : ?>
                        <option value="<?php echo $value; ?>"<?php echo $sort === $value ? ' selected' : ''; ?>><?php echo Text::_($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php // No buttons: site.js applies a field as soon as it changes. Without JavaScript the button below is shown. ?>
        <?php if (!\Joomla\CMS\Factory::getApplication()->get('sef')) : ?>
            <?php // A GET form drops the action's query string, so pass it as fields. ?>
            <input type="hidden" name="option" value="com_m365integration">
            <input type="hidden" name="view" value="calendar">
            <input type="hidden" name="Itemid" value="<?php echo $itemId; ?>">
        <?php endif; ?>
        <?php // With Month / Year fields the grid follows those; otherwise it keeps its month. ?>
        <?php if ($displayData['mode'] === 'month' && !$show('filter_show_month') && !$show('filter_show_year')) : ?>
            <input type="hidden" name="month" value="<?php echo $this->escape($displayData['month']); ?>">
        <?php endif; ?>
        <noscript>
            <div class="col-12 col-md-auto m365integration-filter-buttons">
                <button type="submit" class="btn btn-primary text-nowrap"><?php echo Text::_('COM_M365INTEGRATION_FILTER_APPLY'); ?></button>
            </div>
        </noscript>
    </div>
    <?php if ($active) : ?>
        <p class="m365integration-filter-clear small mt-2 mb-0">
            <a href="<?php echo $this->escape(EventHelper::calendarUrl($itemId, ['filter_reset' => 1])); ?>" rel="nofollow">
                <?php echo Text::_('COM_M365INTEGRATION_FILTER_RESET'); ?>
            </a>
        </p>
    <?php endif; ?>
</form>
