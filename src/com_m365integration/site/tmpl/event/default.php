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
use Joomla\Component\M365integration\Site\Helper\AssetHelper;
use Joomla\Component\M365integration\Site\Helper\EventHelper;

/**
 * Event detail page. Override in templates/YOUR_TEMPLATE/html/com_m365integration/event/default.php
 *
 * @var \Joomla\Component\M365integration\Site\View\Event\HtmlView $this
 */

$item       = $this->item;
$range      = EventHelper::dateRange($item, (string) $this->params->get('date_format', 'DATE_FORMAT_LC1'));
$categories = EventHelper::categories($item);
$subject    = (string) $item->subject !== '' ? (string) $item->subject : Text::_('COM_M365INTEGRATION_EVENT_NO_SUBJECT');
?>
<div class="m365integration m365integration-event <?php echo AssetHelper::designClasses($this->params); ?><?php echo $this->pageclass_sfx; ?>">
    <?php // Own class names for the details and the buttons: their sizes do not depend on what a template does with Bootstrap's utility classes. ?>
    <article class="card m365integration-event-card m365integration-cal-<?php echo (int) $item->calendar_id; ?>">
        <div class="card-body">
            <?php // The date tile repeats the day of "When" below: decoration only. ?>
            <header class="m365integration-event-header">
                <div class="m365integration-date" aria-hidden="true">
                    <span class="m365integration-date-month"><?php echo $this->escape($range['month']); ?></span>
                    <span class="m365integration-date-day"><?php echo $this->escape($range['day']); ?></span>
                </div>
                <h1 class="card-title h2 m365integration-event-title"><?php echo $this->escape($subject); ?></h1>

                <?php if ((int) $this->params->get('show_add_to_calendar', 1) === 1) : ?>
                    <?php echo LayoutHelper::render(
                        'm365integration.add_to_calendar',
                        ['links' => EventHelper::addToCalendarLinks($item, $this->itemId, true), 'id' => (int) $item->id, 'main' => true],
                        null,
                        ['component' => 'com_m365integration']
                    ); ?>
                <?php endif; ?>
            </header>

            <dl class="m365integration-event-details">
                <div class="m365integration-event-detail">
                    <dt><?php echo Text::_('COM_M365INTEGRATION_EVENT_WHEN'); ?></dt>
                    <dd class="m365integration-event-when">
                        <span class="m365integration-event-when-date">
                            <time datetime="<?php echo $this->escape($range['startIso']); ?>"><?php echo $this->escape($range['start']); ?></time>
                            <?php if ($range['end'] !== '') : ?>
                                &ndash; <time datetime="<?php echo $this->escape($range['endIso']); ?>"><?php echo $this->escape($range['end']); ?></time>
                            <?php endif; ?>
                        </span>
                        <?php if ($range['allDay']) : ?>
                            <span class="badge m365integration-badge m365integration-badge-type"><?php echo Text::_('COM_M365INTEGRATION_TYPE_ALLDAY'); ?></span>
                        <?php endif; ?>
                    </dd>
                </div>

                <?php if ((string) $item->location !== '') : ?>
                    <div class="m365integration-event-detail">
                        <dt><?php echo Text::_('COM_M365INTEGRATION_EVENT_WHERE'); ?></dt>
                        <dd><?php echo $this->escape($item->location); ?></dd>
                    </div>
                <?php endif; ?>

                <?php if ((int) $this->params->get('show_calendar_name', 1) === 1) : ?>
                    <div class="m365integration-event-detail">
                        <dt><?php echo Text::_('COM_M365INTEGRATION_EVENT_CALENDAR'); ?></dt>
                        <dd>
                            <span class="m365integration-dot" aria-hidden="true"></span>
                            <?php echo $this->escape($item->calendar_title); ?>
                        </dd>
                    </div>
                <?php endif; ?>

                <?php if ($categories !== []) : ?>
                    <div class="m365integration-event-detail">
                        <dt><?php echo Text::_('COM_M365INTEGRATION_EVENT_CATEGORIES'); ?></dt>
                        <dd class="m365integration-event-categories">
                            <?php foreach ($categories as $category) : ?>
                                <span class="badge m365integration-badge"><?php echo $this->escape($category); ?></span>
                            <?php endforeach; ?>
                        </dd>
                    </div>
                <?php endif; ?>
            </dl>

            <div class="m365integration-event-actions">
                <?php if ((int) $this->params->get('show_weblink', 0) === 1 && (string) $item->web_link !== '') : ?>
                    <a class="btn btn-outline-primary" href="<?php echo $this->escape($item->web_link); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo Text::_('COM_M365INTEGRATION_EVENT_OPEN_IN_OUTLOOK'); ?>
                        <span class="visually-hidden"><?php echo Text::_('COM_M365INTEGRATION_OPENS_NEW_WINDOW'); ?></span>
                    </a>
                <?php endif; ?>

                <a class="btn btn-outline-primary m365integration-event-back" href="<?php echo $this->escape(EventHelper::calendarUrl($this->itemId)); ?>">
                    <?php echo Text::_('COM_M365INTEGRATION_EVENT_BACK'); ?>
                </a>
            </div>
        </div>
    </article>
</div>
