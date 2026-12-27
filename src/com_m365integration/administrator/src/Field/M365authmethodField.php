<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\Field;

use Joomla\CMS\Form\Field\ListField;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Authentication method list, shown only to users who may change the connection.
 *
 * @since  0.2.0
 */
class M365authmethodField extends ListField
{
    use ConnectionFieldTrait;

    /**
     * The form field type.
     *
     * @var    string
     * @since  0.2.0
     */
    protected $type = 'M365authmethod';

    /**
     * Method to get the field input markup.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    protected function getInput()
    {
        return self::canEdit() ? parent::getInput() : $this->restrictedInput();
    }
}
