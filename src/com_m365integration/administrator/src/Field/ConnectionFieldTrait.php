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

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFilterInterface;
use Joomla\CMS\Language\Text;
use Joomla\Component\M365integration\Administrator\Form\Filter\M365connectionFilter;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Shared behaviour of the "Connection" tab fields: only core.admin can see or change them.
 *
 * Joomla does not run a field's filter for an empty value and does not filter a
 * field that is missing from the request at all. Left alone, a user with
 * "Configure Options Only" who saves the options would wipe the connection.
 * So these fields:
 *  - always run their filter, also for an empty value (it puts the stored value back);
 *  - for users without core.admin, render an empty hidden input (the field is in the
 *    request, its value is never sent to the browser);
 *  - refuse the save when such a user's request leaves the field out.
 *
 * @since  0.2.0
 */
trait ConnectionFieldTrait
{
    /**
     * Whether the current user may view and change connection settings.
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    public static function canEdit(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return $user !== null && $user->authorise('core.admin', 'com_m365integration');
    }

    /**
     * The filter that guards this field.
     *
     * @return  FormFilterInterface
     *
     * @since   0.2.0
     */
    protected function connectionFilter(): FormFilterInterface
    {
        return new M365connectionFilter();
    }

    /**
     * Markup shown in place of the input to users without core.admin.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    protected function restrictedInput(): string
    {
        $esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        return '<input type="hidden" name="' . $esc($this->name) . '" value="">'
            . '<p class="form-control-plaintext text-body-secondary">' . $esc(Text::_('COM_M365INTEGRATION_CONFIG_CONNECTION_RESTRICTED')) . '</p>';
    }

    /**
     * Always run the connection filter, also for an empty value.
     *
     * @param   mixed      $value  The value to filter.
     * @param   string     $group  The field name group control value.
     * @param   ?Registry  $input  The submitted data.
     *
     * @return  mixed  The filtered value.
     *
     * @since   0.2.0
     */
    public function filter($value, $group = null, ?Registry $input = null)
    {
        return $this->connectionFilter()->filter($this->element, $value, $group, $input, $this->form);
    }

    /**
     * Refuse a save by a user without core.admin that leaves the field out; such a
     * user's (filtered) value is the stored one and is not validated again.
     *
     * @param   mixed      $value  The value to validate.
     * @param   string     $group  The field name group control value.
     * @param   ?Registry  $input  The submitted (filtered) data.
     *
     * @return  boolean|\Exception  True if the value is valid, an exception otherwise.
     *
     * @since   0.2.0
     */
    public function validate($value, $group = null, ?Registry $input = null)
    {
        if (!self::canEdit()) {
            if (!$input instanceof Registry || !$input->exists($this->fieldname)) {
                return new \UnexpectedValueException(Text::_('COM_M365INTEGRATION_CONFIG_CONNECTION_RESTRICTED_SAVE'));
            }

            return true;
        }

        return parent::validate($value, $group, $input);
    }
}
