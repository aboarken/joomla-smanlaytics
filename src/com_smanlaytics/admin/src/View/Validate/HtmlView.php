<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Validate;

use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ViewGuard;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Controller\ValidateController;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Validation\AccountValidator;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Live validation of an integration with a connected account.
 *
 * @since  1.0.0
 */
class HtmlView extends AbstractHtmlView
{
    /**
     * @var list<object>
     */
    protected array $accounts = [];

    /**
     * @var array{account_id: int, ran_at: string, steps: list<array{step: string, status: string, ms: int, lines: list<string>}>}|null
     */
    protected ?array $report = null;

    protected string $reportText = '';

    protected bool $canRun = false;

    public function display($tpl = null): void
    {
        ViewGuard::require($this->getCurrentUser(), 'smanlaytics.logs.view');

        $app = Factory::getApplication();
        $db  = Factory::getContainer()->get(DatabaseInterface::class);

        $pending = 'pending';
        $query   = $db->createQuery()
            ->select($db->quoteName(['id', 'provider', 'name', 'status']))
            ->from($db->quoteName('#__smanlaytics_accounts'))
            ->where($db->quoteName('status') . ' <> :pending')
            ->bind(':pending', $pending)
            ->order($db->quoteName(['provider', 'name']));
        $this->accounts = $db->setQuery($query)->loadObjectList();

        $user         = $this->getCurrentUser();
        $this->canRun = $user->authorise('smanlaytics.sync.run', 'com_smanlaytics');

        if ($app instanceof CMSApplication) {
            $report = $app->getUserState(ValidateController::STATE_KEY);

            if (\is_array($report) && isset($report['steps'])) {
                $this->report = $report;
                $app->setUserState(ValidateController::STATE_KEY, null);
                $this->reportText = AccountValidator::asText($report['steps'], $this->header($report));
            }
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * @param   array{account_id: int, ran_at: string}  $report
     *
     * @return  array<string, string>
     */
    private function header(array $report): array
    {
        $account = null;

        foreach ($this->accounts as $a) {
            if ((int) $a->id === (int) $report['account_id']) {
                $account = $a;
            }
        }

        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $element = 'pkg_smanlaytics';
        $query   = $db->createQuery()
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':element', $element);
        $manifest = json_decode((string) $db->setQuery($query)->loadResult(), true);

        return [
            'Social Media Analytics validation' => ($report['ran_at'] ?? '') . ' UTC',
            'Package'  => (string) ($manifest['version'] ?? '?') . ', Joomla ' . JVERSION . ', PHP ' . PHP_VERSION,
            'Platform' => $account ? PlatformCatalog::label((string) $account->provider) : '?',
            'Account'  => $account ? '#' . (int) $account->id : '?',
        ];
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_VALIDATE';
    }

    protected function getTitleIcon(): string
    {
        return 'check-circle';
    }
}
