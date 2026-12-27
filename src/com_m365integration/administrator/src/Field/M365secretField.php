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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFilterInterface;
use Joomla\CMS\Language\Text;
use Joomla\Component\M365integration\Administrator\Form\Filter\M365secretFilter;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Write-only field for the client secret.
 *
 * The stored value is never sent to the browser, not even in its encrypted
 * form: the input is always empty and only says whether a secret is stored.
 *
 * @since  0.2.0
 */
class M365secretField extends M365connectionField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  0.2.0
     */
    protected $type = 'M365secret';

    /**
     * The filter that guards this field.
     *
     * @return  FormFilterInterface
     *
     * @since   0.2.0
     */
    protected function connectionFilter(): FormFilterInterface
    {
        return new M365secretFilter();
    }

    /**
     * Method to get the field input markup.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    protected function getInput()
    {
        $stored      = (string) ComponentHelper::getParams('com_m365integration')->get('client_secret', '') !== '';
        $this->value = '';

        $this->forgetSubmittedSecret();

        if (!self::canEdit()) {
            return $this->restrictedInput();
        }

        $esc  = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $note = Text::_($stored ? 'COM_M365INTEGRATION_CONFIG_CLIENT_SECRET_STORED' : 'COM_M365INTEGRATION_CONFIG_CLIENT_SECRET_NOT_STORED');

        return '<input type="password" name="' . $esc($this->name) . '" id="' . $esc($this->id) . '" value="" class="form-control"'
            . ' maxlength="512" autocomplete="new-password" spellcheck="false"'
            . ' placeholder="' . $esc($note) . '" aria-describedby="' . $esc($this->id) . '-state">'
            . '<div id="' . $esc($this->id) . '-state" class="form-text">' . $esc($note) . '</div>';
    }

    /**
     * After a rejected save, com_config keeps the submitted form in the session to
     * fill the form in again. Remove the typed secret from it: this field never
     * shows a value, so it has no use there.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    private function forgetSubmittedSecret(): void
    {
        $app = Factory::getApplication();

        if (!$app instanceof CMSApplication) {
            return;
        }

        $key  = 'com_config.edit.component.com_m365integration.data';
        $data = $app->getUserState($key);

        if (\is_array($data) && isset($data[$this->fieldname])) {
            unset($data[$this->fieldname]);
            $app->setUserState($key, $data);
        }
    }
}
