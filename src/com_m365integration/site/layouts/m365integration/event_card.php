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
    <?php // Details on the left, "Add to my calendar" on the right (below the details on small screens). ?>
    <div class="card-body d-flex flex-column flex-md-row gap-2 align-items-md-start">
        <div class="m365integration-card-main flex-grow-1">
            <h2 class="card-title h5" id="<?php echo $headingId; ?>">
                <?php if ($detail) : ?>
                    <a href="<?php echo $this->escape(EventHelper::eventUrl((int) $item->id, $itemId)); ?>"><?php echo $this->escape($subject); ?></a>
                <?php else : ?>
                    <?php echo $this->escape($subject); ?>
                <?php endif; ?>
            </h2>
            <p class="card-subtitle mb-2 text-body-secondary">
                <time datetime="<?php echo $this->escape($range['startIso']); ?>"><?php echo $this->escape($range['start']); ?></time>
                <?php if ($range['end'] !== '') : ?>
                    &ndash; <time datetime="<?php echo $this->escape($range['endIso']); ?>"><?php echo $this->escape($range['end']); ?></time>
                <?php endif; ?>
            </p>
            <?php // One line: location, type of event (all day), categories and calendar, beside each other. ?>
            <?php if ($showLocation || $range['allDay'] || $categories !== [] || $showCalendar) : ?>
                <div class="m365integration-card-meta d-flex flex-wrap align-items-center">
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
                        <span class="m365integration-card-calendar small">
                            <span class="m365integration-dot" aria-hidden="true"></span>
                            <span class="visually-hidden"><?php echo Text::_('COM_M365INTEGRATION_EVENT_CALENDAR'); ?>:</span>
                            <?php echo $this->escape($item->calendar_title); ?>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($showAdd) : ?>
            <div class="m365integration-card-action flex-shrink-0">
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
