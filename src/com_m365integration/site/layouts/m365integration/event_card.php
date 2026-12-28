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
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\Component\M365integration\Site\Helper\EventHelper;

/**
 * Event card. Override in templates/YOUR_TEMPLATE/html/layouts/com_m365integration/m365integration/event_card.php
 *
 * @var \Joomla\CMS\Layout\FileLayout $this
 * @var array $displayData  ['item' => object, 'params' => Registry, 'itemId' => int]
 */

$item       = $displayData['item'];
$params     = $displayData['params'];
$itemId     = (int) $displayData['itemId'];
$detail     = (int) $params->get('show_detail_page', 1) === 1;
$range      = EventHelper::dateRange($item, (string) $params->get('date_format', 'DATE_FORMAT_LC1'));
$categories = (int) $params->get('show_categories', 1) === 1 ? EventHelper::categories($item) : [];
$subject    = (string) $item->subject !== '' ? (string) $item->subject : Text::_('COM_M365INTEGRATION_EVENT_NO_SUBJECT');
$showAdd      = (int) $params->get('show_add_to_calendar', 1) === 1;
$showLocation = (int) $params->get('show_location', 1) === 1 && (string) $item->location !== '';
$showCalendar = (int) $params->get('show_calendar_name', 1) === 1;
$headingId  = 'm365integration-event-' . $itemId . '-' . (int) $item->id;
?>
<article class="card m365integration-card m365integration-cal-<?php echo (int) $item->calendar_id; ?>" aria-labelledby="<?php echo $headingId; ?>">
    <?php // Date tile, details, "Add to my calendar" (below the details on small screens): laid out in site.css. ?>
    <div class="card-body m365integration-card-body">
        <?php // The date tile repeats the day of the line under the title: decoration only. ?>
        <div class="m365integration-date" aria-hidden="true">
            <span class="m365integration-date-month"><?php echo $this->escape($range['month']); ?></span>
            <span class="m365integration-date-day"><?php echo $this->escape($range['day']); ?></span>
        </div>
        <div class="m365integration-card-main">
            <h2 class="card-title m365integration-card-title" id="<?php echo $headingId; ?>">
                <?php if ($detail) : ?>
                    <a href="<?php echo $this->escape(EventHelper::eventUrl((int) $item->id, $itemId)); ?>"><?php echo $this->escape($subject); ?></a>
                <?php else : ?>
                    <?php echo $this->escape($subject); ?>
                <?php endif; ?>
            </h2>
            <p class="m365integration-card-when">
                <time datetime="<?php echo $this->escape($range['startIso']); ?>"><?php echo $this->escape($range['start']); ?></time>
                <?php if ($range['end'] !== '') : ?>
                    &ndash; <time datetime="<?php echo $this->escape($range['endIso']); ?>"><?php echo $this->escape($range['end']); ?></time>
                <?php endif; ?>
            </p>
            <?php // One line: location, type of event (all day), categories and calendar, beside each other. ?>
            <?php if ($showLocation || $range['allDay'] || $categories !== [] || $showCalendar) : ?>
                <div class="m365integration-card-meta">
                    <?php if ($showLocation) : ?>
                        <span class="m365integration-card-location">
                            <span class="visually-hidden"><?php echo Text::_('COM_M365INTEGRATION_EVENT_WHERE'); ?>:</span>
                            <?php echo $this->escape($item->location); ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($range['allDay']) : ?>
                        <span class="badge m365integration-badge m365integration-badge-type"><?php echo Text::_('COM_M365INTEGRATION_TYPE_ALLDAY'); ?></span>
                    <?php endif; ?>
                    <?php if ($categories !== []) : ?>
                        <span class="m365integration-card-categories">
                            <span class="visually-hidden"><?php echo Text::_('COM_M365INTEGRATION_EVENT_CATEGORIES'); ?>:</span>
                            <?php foreach ($categories as $category) : ?>
                                <span class="badge m365integration-badge"><?php echo $this->escape($category); ?></span>
                            <?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($showCalendar) : ?>
                        <span class="m365integration-card-calendar">
                            <span class="m365integration-dot" aria-hidden="true"></span>
                            <span class="visually-hidden"><?php echo Text::_('COM_M365INTEGRATION_EVENT_CALENDAR'); ?>:</span>
                            <?php echo $this->escape($item->calendar_title); ?>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($showAdd) : ?>
            <div class="m365integration-card-action">
                <?php echo LayoutHelper::render(
                    'm365integration.add_to_calendar',
                    ['links' => EventHelper::addToCalendarLinks($item, $itemId, $detail), 'id' => (int) $item->id, 'small' => true],
                    null,
                    ['component' => 'com_m365integration']
                ); ?>
            </div>
        <?php endif; ?>
    </div>
</article>
