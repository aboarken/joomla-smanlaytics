<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Audience;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\FilterState;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Audience view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractHtmlView
{
    protected bool $hasData = false;

    protected ?AnalyticsFilter $filter = null;

    /**
     * @var array<int, array{id: int, provider: string, name: string, timezone: string, currency: string}>
     */
    protected array $accounts = [];

    /**
     * @var array<int, array{captured: string, rows: list<array{dimension: string, value: string, metric: string, amount: float}>}>
     */
    protected array $audience = [];

    public function display($tpl = null): void
    {
        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\AudienceModel $model */
        $model         = $this->getModel();
        $this->hasData = $model->hasData();

        $wa = $this->getDocument()->getWebAssetManager();
        $wa->useStyle('com_smanlaytics.admin');

        $app       = Factory::getApplication();
        $component = $app->bootComponent('com_smanlaytics');

        if ($this->hasData && $component instanceof SmanlayticsComponent && $app instanceof CMSApplication) {
            $analytics      = $component->getAnalyticsService();
            $this->filter   = FilterState::fromRequest($app);
            $this->accounts = $analytics->accounts(new AnalyticsFilter($this->filter->start, $this->filter->end, [], [], $this->filter->includePaid));
            $this->audience = $analytics->audience($this->filter);
            $wa->useScript('com_smanlaytics.charts');
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_AUDIENCE';
    }

    protected function getTitleIcon(): string
    {
        return 'users';
    }
}
