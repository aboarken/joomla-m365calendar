<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\View\Calendar;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Calendar edit view.
 *
 * @since  0.1.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * The form.
     *
     * @var    \Joomla\CMS\Form\Form
     * @since  0.1.0
     */
    protected $form;

    /**
     * The item.
     *
     * @var    object
     * @since  0.1.0
     */
    protected $item;

    /**
     * Display the view.
     *
     * @param   string  $tpl  The name of the template file to parse.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function display($tpl = null): void
    {
        /** @var \Joomla\Component\M365integration\Administrator\Model\CalendarModel $model */
        $model = $this->getModel();

        $this->form = $model->getForm();
        $this->item = $model->getItem();

        if (\count($errors = $model->getErrors())) {
            throw new GenericDataException(implode("\n", $errors), 500);
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * Add the toolbar.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    protected function addToolbar(): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $user    = $this->getCurrentUser();
        $isNew   = empty($this->item->id);
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_($isNew ? 'COM_M365INTEGRATION_CALENDAR_NEW' : 'COM_M365INTEGRATION_CALENDAR_EDIT'), 'calendar');

        $canSave = $isNew ? $user->authorise('core.create', 'com_m365integration') : $user->authorise('core.edit', 'com_m365integration');

        if ($canSave) {
            $toolbar->apply('calendar.apply');
            $toolbar->save('calendar.save');

            if ($user->authorise('core.create', 'com_m365integration')) {
                $toolbar->save2new('calendar.save2new');
            }
        }

        $toolbar->cancel('calendar.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
    }
}
