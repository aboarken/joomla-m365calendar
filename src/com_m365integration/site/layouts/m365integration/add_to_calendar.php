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

/**
 * "Add to my calendar" menu, built with a native <details> element (no JavaScript).
 *
 * @var \Joomla\CMS\Layout\FileLayout $this
 * @var array $displayData  ['links' => array{outlook: string, google: string, ics: string}, 'id' => int, 'small' => bool, 'main' => bool]
 *                          "main": the main button of the page, filled with the second colour.
 */

$links = $displayData['links'];
$small = !empty($displayData['small']);
$main  = !empty($displayData['main']);
?>
<details class="m365integration-add d-inline-block">
    <summary class="btn <?php echo $main ? 'm365integration-btn-main' : 'btn-outline-primary'; ?><?php echo $small ? ' btn-sm' : ''; ?>">
        <?php echo Text::_('COM_M365INTEGRATION_ADD_TO_CALENDAR'); ?>
    </summary>
    <ul class="list-unstyled m365integration-add-menu">
        <li>
            <a href="<?php echo $this->escape($links['outlook']); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo Text::_('COM_M365INTEGRATION_ADD_OUTLOOK'); ?>
                <span class="visually-hidden"><?php echo Text::_('COM_M365INTEGRATION_OPENS_NEW_WINDOW'); ?></span>
            </a>
        </li>
        <li>
            <a href="<?php echo $this->escape($links['google']); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo Text::_('COM_M365INTEGRATION_ADD_GOOGLE'); ?>
                <span class="visually-hidden"><?php echo Text::_('COM_M365INTEGRATION_OPENS_NEW_WINDOW'); ?></span>
            </a>
        </li>
        <li>
            <a href="<?php echo $this->escape($links['ics']); ?>" rel="nofollow" download>
                <?php echo Text::_('COM_M365INTEGRATION_ADD_ICS'); ?>
            </a>
        </li>
    </ul>
</details>
