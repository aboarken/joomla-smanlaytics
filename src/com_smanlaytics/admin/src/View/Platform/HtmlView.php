<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Platform;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Platform edit view.
 *
 * @since  0.3.0
 */
class HtmlView extends AbstractHtmlView
{
    use ComponentTrait;

    /**
     * @var \Joomla\CMS\Form\Form
     */
    protected $form;

    /**
     * @var object
     */
    protected $item;

    public function display($tpl = null): void
    {
        // The controller's edit task also checks this; the view checks again so it cannot be reached directly.
        if (!$this->getCurrentUser()->authorise('smanlaytics.credentials.manage', 'com_smanlaytics')) {
            throw new \Joomla\CMS\Access\Exception\NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\PlatformModel $model */
        $model      = $this->getModel();
        $this->form = $model->getForm();
        $this->item = $model->getItem();

        if (\count($errors = $model->getErrors()) || !$this->item || !$this->item->id) {
            throw new GenericDataException(implode("\n", $errors) ?: Text::_('JGLOBAL_RESOURCE_NOT_FOUND'), 404);
        }

        $this->prepare();

        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $this->addToolbar();

        $this->form->addControlField('task');

        parent::display($tpl);
    }

    /**
     * The provider being configured, or null if its plugin is not enabled.
     *
     * @var \Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface|null
     */
    protected $provider = null;

    protected string $redirectUri = '';

    /**
     * @var list<\Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\SetupStep>
     */
    protected array $setupSteps = [];

    protected function prepare(): void
    {
        $registry          = $this->smanlaytics()->getProviderRegistry();
        $this->provider    = $registry->has($this->item->provider) ? $registry->get($this->item->provider) : null;
        $this->redirectUri = $this->smanlaytics()->getPlatformRepository()->getRedirectUri(
            (bool) $this->provider?->getCapabilities()->staticRedirectUri
        );

        if ($this->provider instanceof SetupGuideInterface) {
            // Convention: the steps' texts are in the language file of the plugin plg_smanlaytics_<provider key>.
            $extension = 'plg_smanlaytics_' . $this->provider->getKey();
            $language  = Factory::getApplication()->getLanguage();
            $language->load($extension, JPATH_ADMINISTRATOR)
                || $language->load($extension, JPATH_PLUGINS . '/smanlaytics/' . $this->provider->getKey());
            $this->setupSteps = $this->provider->getSetupSteps();
        }
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_PLATFORM_EDIT';
    }

    protected function getTitleIcon(): string
    {
        return 'plug';
    }

    protected function addToolbar(): void
    {
        $toolbar = $this->getToolbar();

        ToolbarHelper::title(Text::_($this->getTitleKey()), $this->getTitleIcon());

        $toolbar->apply('platform.apply');
        $toolbar->save('platform.save');
        $toolbar->cancel('platform.cancel', 'JTOOLBAR_CLOSE');
    }
}
