<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\Form\Filter;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFilterInterface;
use Joomla\Component\M365integration\Administrator\Field\M365connectionField;
use Joomla\Component\M365integration\Administrator\Helper\SecretCipher;
use Joomla\Registry\Registry;
use M365Graph\ConnectionSettings;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Form filter for the client secret: what is stored is always the encrypted value.
 *
 * - Users without core.admin cannot change it (the stored value is kept).
 * - An empty input keeps the stored secret.
 * - With certificate authentication selected, a stored secret is removed.
 * - A new value is encrypted before it reaches the database.
 *
 * @since  0.2.0
 */
class M365secretFilter implements FormFilterInterface
{
    /**
     * Returned for an entered value that cannot be a client secret; the M365secret rule rejects it.
     *
     * @var    string
     * @since  0.2.0
     */
    public const INVALID = 'invalid';

    /**
     * Method to filter a field value.
     *
     * @param   \SimpleXMLElement  $element  The SimpleXMLElement object representing the `<field>` tag for the form field object.
     * @param   mixed              $value    The form field value to validate.
     * @param   string             $group    The field name group control value.
     * @param   Registry           $input    An optional Registry object with the entire data set to validate against the entire form.
     * @param   Form               $form     The form object for which the field is being tested.
     *
     * @return  mixed   The filtered value.
     *
     * @since   0.2.0
     */
    public function filter(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $stored = (string) ComponentHelper::getParams('com_m365integration')->get((string) $element['name'], '');

        if (!M365connectionField::canEdit()) {
            return $stored;
        }

        $method = $input instanceof Registry ? (string) $input->get('auth_method', ConnectionSettings::AUTH_CERTIFICATE) : ConnectionSettings::AUTH_CERTIFICATE;

        // A secret that is no longer used is not kept.
        if ($method !== ConnectionSettings::AUTH_SECRET) {
            return '';
        }

        $value = \is_scalar($value) ? trim((string) $value) : '';

        // Empty, or the stored value sent back unchanged (the Web Services API merges
        // the stored options into its request): keep the stored secret.
        if ($value === '' || ($stored !== '' && hash_equals($stored, $value))) {
            return $stored;
        }

        // Nobody can submit an already "encrypted" value in place of a secret.
        if (!ConnectionSettings::isValidSecret($value) || SecretCipher::isEncrypted($value)) {
            return self::INVALID;
        }

        return SecretCipher::encrypt($value, (string) Factory::getApplication()->get('secret', ''));
    }
}
