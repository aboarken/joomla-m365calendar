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

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\Component\M365integration\Administrator\Filter\VisitorPeriod;
use Joomla\Component\M365integration\Site\Helper\EventHelper;

/** @var \Joomla\Component\M365integration\Site\View\Calendar\HtmlView $this */

$layoutOptions = ['component' => 'com_m365integration'];

// The period shown, by name: a month without events says which month it is.
$periodName = $this->period['type'] === 'month' ? HTMLHelper::_('date', $this->period['first'], 'F Y', 'UTC') : (string) $this->period['year'];
$empty      = $this->period['type'] === 'all' ? Text::_('COM_M365INTEGRATION_NO_EVENTS') : Text::sprintf('COM_M365INTEGRATION_NO_EVENTS_IN', $periodName);

// A search or another filter is set.
$filtered = $this->visitor->search !== '' || $this->visitor->calendarId > 0 || $this->visitor->category !== ''
    || $this->visitor->location !== '' || $this->visitor->timeRange !== 'all';
?>
<?php // The month shown, with Previous / Next month. ?>
<?php echo LayoutHelper::render('m365integration.period_nav', ['period' => $this->period, 'itemId' => $this->itemId, 'mode' => 'list'], null, $layoutOptions); ?>

<?php // A search or filter only looks in the period shown: offer every date. ?>
<?php if ($filtered && $this->period['type'] !== 'all') : ?>
    <p class="m365integration-period-hint">
        <?php echo $this->escape(Text::sprintf('COM_M365INTEGRATION_PERIOD_ONLY', $periodName)); ?>
        <a href="<?php echo $this->escape(EventHelper::calendarUrl($this->itemId, ['mode' => 'list', 'month' => VisitorPeriod::ALL])); ?>" rel="nofollow">
            <?php echo Text::_('COM_M365INTEGRATION_PERIOD_ALL_DATES'); ?>
        </a>
    </p>
<?php endif; ?>

<div class="m365integration-list" aria-live="polite">
    <?php if (empty($this->items)) : ?>
        <div class="m365integration-empty" role="status">
            <?php echo $this->escape($empty); ?>
        </div>
    <?php else : ?>
        <ul class="list-unstyled m365integration-events">
            <?php foreach ($this->items as $item) : ?>
                <li class="m365integration-events-item">
                    <?php echo LayoutHelper::render(
                        'm365integration.event_card',
                        ['item' => $item, 'params' => $this->params, 'itemId' => $this->itemId],
                        null,
                        $layoutOptions
                    ); ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($this->pagination && $this->pagination->pagesTotal > 1) : ?>
            <div class="com-m365integration-pagination w-100">
                <p class="counter float-end pt-3 pe-2">
                    <?php echo $this->pagination->getPagesCounter(); ?>
                </p>
                <?php echo $this->pagination->getPagesLinks(); ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
