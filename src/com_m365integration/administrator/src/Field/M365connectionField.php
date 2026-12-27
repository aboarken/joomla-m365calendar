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

use Joomla\CMS\Form\Field\TextField;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Text field for connection settings that is only editable with core.admin.
 *
 * Users without core.admin on com_m365integration see a notice instead of the
 * input; the M365connection form filter then keeps the stored value, so the
 * setting cannot be changed by posting it either.
 *
 * @since  0.1.0
 */
class M365connectionField extends TextField
{
    use ConnectionFieldTrait;

    /**
     * The form field type.
     *
     * @var    string
     * @since  0.1.0
     */
    protected $type = 'M365connection';

    /**
     * Method to get the field input markup.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    protected function getInput()
    {
        return self::canEdit() ? parent::getInput() : $this->restrictedInput();
    }
}
