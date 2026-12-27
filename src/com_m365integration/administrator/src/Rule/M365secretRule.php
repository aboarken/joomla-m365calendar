<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\Rule;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Component\M365integration\Administrator\Form\Filter\M365secretFilter;
use Joomla\Component\M365integration\Administrator\Helper\SecretCipher;
use Joomla\Registry\Registry;
use M365Graph\ConnectionSettings;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Validates the client secret after the M365secret filter has run, i.e. it
 * sees the value that would be stored (encrypted, empty, or the "invalid" marker).
 *
 * @since  0.2.0
 */
class M365secretRule extends FormRule
{
    /**
     * Method to test the value.
     *
     * @param   \SimpleXMLElement  $element  The SimpleXMLElement object representing the `<field>` tag for the form field object.
     * @param   mixed              $value    The form field value to validate.
     * @param   string             $group    The field name group control value.
     * @param   Registry           $input    An optional Registry object with the entire data set to validate against the entire form.
     * @param   Form               $form     The form object for which the field is being tested.
     *
     * @return  boolean  True if the value is valid.
     *
     * @throws  \UnexpectedValueException  With a translated message when invalid.
     *
     * @since   0.2.0
     */
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $method = $input instanceof Registry ? (string) $input->get('auth_method', ConnectionSettings::AUTH_CERTIFICATE) : ConnectionSettings::AUTH_CERTIFICATE;
        $value  = (string) $value;

        if ($method !== ConnectionSettings::AUTH_SECRET) {
            return true;
        }

        if ($value === M365secretFilter::INVALID) {
            throw new \UnexpectedValueException(Text::_('COM_M365INTEGRATION_CONFIG_CLIENT_SECRET_INVALID'));
        }

        // Empty is allowed while the connection is not set up yet (no Tenant ID or Client ID).
        if ($value === '') {
            $started = $input instanceof Registry && (trim((string) $input->get('tenant_id', '')) !== '' || trim((string) $input->get('client_id', '')) !== '');

            if ($started) {
                throw new \UnexpectedValueException(Text::_('COM_M365INTEGRATION_CONFIG_CLIENT_SECRET_REQUIRED'));
            }

            return true;
        }

        // A stored value that this site can no longer decrypt must be entered again.
        if (SecretCipher::decrypt($value, (string) Factory::getApplication()->get('secret', '')) === null) {
            throw new \UnexpectedValueException(Text::_('COM_M365INTEGRATION_CONFIG_CLIENT_SECRET_UNREADABLE'));
        }

        return true;
    }
}
