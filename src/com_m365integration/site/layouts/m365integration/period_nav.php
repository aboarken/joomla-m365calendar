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
use Joomla\Component\M365integration\Site\Helper\EventHelper;

/**
 * The period shown above the list and the month grid: its name, with
 * "Previous month" / "Next month" (and "This month" when another one is shown).
 * Override in templates/YOUR_TEMPLATE/html/layouts/com_m365integration/m365integration/period_nav.php
 *
 * @var \Joomla\CMS\Layout\FileLayout $this
 * @var array $displayData  ['period' => array (CalendarModel::getPeriodNav()), 'itemId' => int, 'mode' => 'list'|'month']
 */

$period = $displayData['period'];
$itemId = (int) $displayData['itemId'];
$mode   = (string) $displayData['mode'];

if ($period['type'] === 'all') {
    return;
}

$title = $period['type'] === 'month' ? HTMLHelper::_('date', $period['first'], 'F Y', 'UTC') : (string) (int) $period['year'];
$url   = static fn (string $month): string => EventHelper::calendarUrl($itemId, ['mode' => $mode, 'month' => $month]);
?>
<?php // The links are not followed by search engines: the months never end. ?>
<nav class="m365integration-period" aria-label="<?php echo Text::_('COM_M365INTEGRATION_PERIOD_LABEL'); ?>">
    <?php if ($period['prev'] !== '') : ?>
        <a class="btn btn-outline-primary btn-sm m365integration-period-prev" href="<?php echo $this->escape($url($period['prev'])); ?>" rel="nofollow">
            <?php echo Text::_('COM_M365INTEGRATION_MONTH_PREVIOUS'); ?>
        </a>
    <?php endif; ?>
    <div class="m365integration-period-current">
        <h2 class="m365integration-period-title" id="m365integration-period-title-<?php echo $itemId; ?>"><?php echo $this->escape($title); ?></h2>
        <?php if ($period['today'] !== '') : ?>
            <a class="m365integration-period-today" href="<?php echo $this->escape($url($period['today'])); ?>" rel="nofollow">
                <?php echo Text::_('COM_M365INTEGRATION_MONTH_CURRENT'); ?>
            </a>
        <?php endif; ?>
    </div>
    <?php if ($period['next'] !== '') : ?>
        <a class="btn btn-outline-primary btn-sm m365integration-period-next" href="<?php echo $this->escape($url($period['next'])); ?>" rel="nofollow">
            <?php echo Text::_('COM_M365INTEGRATION_MONTH_NEXT'); ?>
        </a>
    <?php endif; ?>
</nav>
