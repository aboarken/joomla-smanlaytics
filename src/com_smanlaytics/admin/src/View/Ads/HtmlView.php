<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Ads;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\FilterState;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AdvertisingService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Organic and paid figures side by side, ad accounts and campaigns.
 *
 * @since  1.1.0
 */
class HtmlView extends AbstractHtmlView
{
    protected ?AnalyticsFilter $filter = null;

    /**
     * @var array<int, array{id: int, provider: string, name: string, timezone: string, currency: string}>
     */
    protected array $accounts = [];

    /**
     * @var array<string, array{organic: array<string, float>, paid: array<string, float>}>
     */
    protected array $platforms = [];

    /**
     * @var array<string, array{accounts: int, metrics: array<string, float>, ctr: float|null, cpc: float|null, cpm: float|null}>
     */
    protected array $currencies = [];

    /**
     * @var list<array{id: int, name: string, provider: string, currency: string, metrics: array<string, float>,
     *                 ctr: float|null, cpc: float|null, cpm: float|null}>
     */
    protected array $adAccounts = [];

    /**
     * @var list<array{id: int, name: string, started: string, account_id: int, provider: string, account: string,
     *                 currency: string, days: int, metrics: array<string, float>}>
     */
    protected array $campaigns = [];

    /**
     * @var array<string, mixed>
     */
    protected array $spend = [];

    public function display($tpl = null): void
    {
        $app       = Factory::getApplication();
        $component = $app->bootComponent('com_smanlaytics');

        if ($component instanceof SmanlayticsComponent && $app instanceof CMSApplication) {
            $analytics    = $component->getAnalyticsService();
            $ads          = new AdvertisingService($analytics);
            $this->filter = AdvertisingService::withPaid(FilterState::fromRequest($app));

            $this->accounts   = $analytics->accounts(new AnalyticsFilter($this->filter->start, $this->filter->end, [], [], true));
            $this->platforms  = $ads->byPlatform($this->filter);
            $this->currencies = $ads->byCurrency($this->filter);
            $this->adAccounts = $ads->byAccount($this->filter);
            $this->campaigns  = $analytics->campaigns($this->filter);
            $this->spend      = $analytics->series($this->filter, 'ads.spend', 'platform');
        }

        $this->getDocument()->getWebAssetManager()->useStyle('com_smanlaytics.admin')->useScript('com_smanlaytics.charts');
        $this->addToolbar();

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_ADS';
    }

    protected function getTitleIcon(): string
    {
        return 'chart';
    }
}
