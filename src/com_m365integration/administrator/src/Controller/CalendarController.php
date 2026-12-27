<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\Controller;

use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Calendar edit controller. ACL (core.create / core.edit) and CSRF checks
 * are done by FormController.
 *
 * @since  0.1.0
 */
class CalendarController extends FormController
{
    /**
     * The prefix to use with controller messages.
     *
     * @var    string
     * @since  0.1.0
     */
    protected $text_prefix = 'COM_M365INTEGRATION_CALENDAR';

    /**
     * Batch process calendars (access level).
     *
     * @param   object|null  $model  The model.
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    public function batch($model = null)
    {
        $this->checkToken();

        /** @var \Joomla\Component\M365integration\Administrator\Model\CalendarModel $model */
        $model = $this->getModel('Calendar', 'Administrator', []);

        $this->setRedirect(Route::_('index.php?option=com_m365integration&view=calendars' . $this->getRedirectToListAppend(), false));

        return parent::batch($model);
    }
}
