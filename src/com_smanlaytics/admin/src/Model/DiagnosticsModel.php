<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\ParameterType;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Environment checks shown on the Logs & Diagnostics screen.
 *
 * @since  0.2.0
 */
class DiagnosticsModel extends BaseDatabaseModel
{
    use ComponentTrait;

    public const STATUS_OK      = 'ok';
    public const STATUS_WARNING = 'warning';
    public const STATUS_ERROR   = 'error';

    /**
     * Tables created by the installer.
     */
    private const TABLES = [
        'platforms', 'connections', 'accounts', 'tokens', 'metrics_daily', 'posts', 'post_metrics',
        'audience', 'sync_jobs', 'logs', 'rate_limits', 'reports',
    ];

    private ?int $outdatedSecrets = null;

    /**
     * @return  list<array{label: string, status: string, detail: string}>
     */
    public function getChecks(): array
    {
        $checks = [];

        $checks[] = $this->check(
            'COM_SMANLAYTICS_DIAG_PHP',
            version_compare(PHP_VERSION, '8.1.0', '>=') ? self::STATUS_OK : self::STATUS_ERROR,
            PHP_VERSION
        );

        $checks[] = $this->check('COM_SMANLAYTICS_DIAG_JOOMLA', self::STATUS_OK, JVERSION);

        if (\extension_loaded('sodium')) {
            $checks[] = $this->check('COM_SMANLAYTICS_DIAG_SODIUM', self::STATUS_OK, Text::_('COM_SMANLAYTICS_DIAG_SODIUM_NATIVE'));
        } elseif (\function_exists('sodium_crypto_secretbox')) {
            $checks[] = $this->check('COM_SMANLAYTICS_DIAG_SODIUM', self::STATUS_WARNING, Text::_('COM_SMANLAYTICS_DIAG_SODIUM_POLYFILL'));
        } else {
            $checks[] = $this->check('COM_SMANLAYTICS_DIAG_SODIUM', self::STATUS_ERROR, Text::_('COM_SMANLAYTICS_DIAG_SODIUM_MISSING'));
        }

        $checks[] = $this->checkEncryption();

        $secret = (string) Factory::getApplication()->get('secret', '');
        $checks[] = $this->check(
            'COM_SMANLAYTICS_DIAG_SECRET',
            \strlen($secret) >= 16 ? self::STATUS_OK : self::STATUS_ERROR,
            Text::_(\strlen($secret) >= 16 ? 'COM_SMANLAYTICS_DIAG_SECRET_OK' : 'COM_SMANLAYTICS_DIAG_SECRET_WEAK')
        );

        $isSsl = Uri::getInstance()->isSsl();
        $checks[] = $this->check(
            'COM_SMANLAYTICS_DIAG_HTTPS',
            $isSsl ? self::STATUS_OK : self::STATUS_WARNING,
            Text::_($isSsl ? 'COM_SMANLAYTICS_DIAG_HTTPS_OK' : 'COM_SMANLAYTICS_DIAG_HTTPS_MISSING')
        );

        $hasTransport = \function_exists('curl_init') || (bool) \ini_get('allow_url_fopen');
        $checks[] = $this->check(
            'COM_SMANLAYTICS_DIAG_HTTP_TRANSPORT',
            $hasTransport ? self::STATUS_OK : self::STATUS_ERROR,
            \function_exists('curl_init') ? 'cURL ' . (curl_version()['version'] ?? '') : ($hasTransport ? 'stream' : Text::_('JNONE'))
        );

        $checks[] = $this->checkTables();

        $schedulerEnabled = ComponentHelper::isEnabled('com_scheduler');
        $checks[]         = $this->check(
            'COM_SMANLAYTICS_DIAG_SCHEDULER',
            $schedulerEnabled ? self::STATUS_OK : self::STATUS_ERROR,
            Text::_($schedulerEnabled ? 'JENABLED' : 'JDISABLED')
        );

        if ($schedulerEnabled) {
            $params  = ComponentHelper::getParams('com_scheduler');
            $lazy    = (bool) $params->get('lazy_scheduler.enabled', 1);
            $webcron = (bool) $params->get('webcron.enabled', 0);
            $checks[] = $this->check(
                'COM_SMANLAYTICS_DIAG_SCHEDULER_TRIGGER',
                $lazy || $webcron ? self::STATUS_OK : self::STATUS_WARNING,
                ($lazy || $webcron ? '' : Text::_('COM_SMANLAYTICS_DIAG_SCHEDULER_TRIGGER_NONE') . ' ') . Text::sprintf(
                    'COM_SMANLAYTICS_DIAG_SCHEDULER_TRIGGER_DETAIL',
                    Text::_($lazy ? 'JENABLED' : 'JDISABLED'),
                    Text::_($webcron ? 'JENABLED' : 'JDISABLED')
                )
            );
        }

        $taskPlugin = PluginHelper::isEnabled('task', 'smanlaytics');
        $checks[]   = $this->check(
            'COM_SMANLAYTICS_DIAG_TASK_PLUGIN',
            $taskPlugin ? self::STATUS_OK : self::STATUS_WARNING,
            Text::_($taskPlugin ? 'JENABLED' : 'COM_SMANLAYTICS_DIAG_NOT_INSTALLED_OR_DISABLED')
        );

        if ($schedulerEnabled && $taskPlugin) {
            $checks[] = $this->checkScheduledTasks();
        }

        $enabledProviders = array_keys(array_filter(
            PlatformCatalog::all(),
            static fn (array $platform, string $key): bool => PlatformCatalog::isPluginEnabled($key),
            ARRAY_FILTER_USE_BOTH
        ));
        $checks[] = $this->check(
            'COM_SMANLAYTICS_DIAG_PROVIDERS',
            $enabledProviders ? self::STATUS_OK : self::STATUS_WARNING,
            $enabledProviders
                ? implode(', ', array_map([PlatformCatalog::class, 'label'], $enabledProviders))
                : Text::_('COM_SMANLAYTICS_DIAG_PROVIDERS_NONE')
        );
        $checks[] = $this->checkApiVersions();

        return $checks;
    }

    /**
     * Whether the three tasks exist in System → Scheduled Tasks and are enabled. Without them figures are
     * collected only by hand, access tokens expire and old data stays.
     *
     * @return  array{label: string, status: string, detail: string}
     */
    private function checkScheduledTasks(): array
    {
        $tasks = [
            'smanlaytics.sync'           => 'COM_SMANLAYTICS_DIAG_TASK_SYNC',
            'smanlaytics.refresh_tokens' => 'COM_SMANLAYTICS_DIAG_TASK_REFRESH',
            'smanlaytics.cleanup'        => 'COM_SMANLAYTICS_DIAG_TASK_CLEANUP',
        ];

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('type'))
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('state') . ' = 1')
            ->whereIn($db->quoteName('type'), array_keys($tasks), ParameterType::STRING);
        $missing = array_diff_key($tasks, array_flip($db->setQuery($query)->loadColumn()));

        return $this->check(
            'COM_SMANLAYTICS_DIAG_TASKS',
            $missing ? self::STATUS_WARNING : self::STATUS_OK,
            $missing
                ? Text::sprintf('COM_SMANLAYTICS_DIAG_TASKS_MISSING', implode(', ', array_map(Text::_(...), $missing)))
                : Text::_('COM_SMANLAYTICS_DIAG_TASKS_OK')
        );
    }

    /**
     * Stored secrets and tokens that are still encrypted with an earlier key.
     */
    public function getOutdatedSecrets(): int
    {
        try {
            return $this->outdatedSecrets ??= $this->smanlaytics()->getKeyRotation()->countOutdated();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Whether a platform is about to switch off the API version this release uses.
     *
     * @return  array{label: string, status: string, detail: string}
     */
    private function checkApiVersions(): array
    {
        $ending = [];

        foreach ($this->smanlaytics()->getProviderRegistry()->all() as $provider) {
            $until = $provider->getCapabilities()->apiSupportedUntil;

            if ($until !== '' && $until <= gmdate('Y-m-d', time() + 60 * 86400)) {
                $date     = HTMLHelper::_('date', $until, Text::_('DATE_FORMAT_LC4'), 'UTC');
                $ending[] = Text::sprintf('COM_SMANLAYTICS_DIAG_API_VERSION_ENDS', $provider->getName(), $date);
            }
        }

        return $this->check(
            'COM_SMANLAYTICS_DIAG_API_VERSIONS',
            $ending ? self::STATUS_WARNING : self::STATUS_OK,
            $ending
                ? implode(', ', $ending) . '. ' . Text::_('COM_SMANLAYTICS_DIAG_API_VERSIONS_UPDATE')
                : Text::_('COM_SMANLAYTICS_DIAG_API_VERSIONS_OK')
        );
    }

    /**
     * Encrypts and decrypts a random value with the configured key.
     *
     * @return  array{label: string, status: string, detail: string}
     */
    private function checkEncryption(): array
    {
        $source = trim((string) ComponentHelper::getParams('com_smanlaytics')->get('key_file', '')) !== ''
            ? Text::_('COM_SMANLAYTICS_DIAG_KEY_SOURCE_FILE')
            : Text::_('COM_SMANLAYTICS_DIAG_KEY_SOURCE_SECRET');

        try {
            $vault = $this->smanlaytics()->getTokenVault();
            $probe = bin2hex(random_bytes(16));
            $ok    = $vault->decrypt($vault->encrypt($probe, 'diagnostics'), 'diagnostics') === $probe;
        } catch (\Throwable $e) {
            return $this->check('COM_SMANLAYTICS_DIAG_ENCRYPTION', self::STATUS_ERROR, $source . ': ' . $e->getMessage());
        }

        $outdated = $ok ? $this->getOutdatedSecrets() : 0;

        if ($outdated > 0) {
            $detail = $source . '. ' . Text::plural('COM_SMANLAYTICS_DIAG_N_OUTDATED_SECRETS', $outdated);

            return $this->check('COM_SMANLAYTICS_DIAG_ENCRYPTION', self::STATUS_WARNING, $detail);
        }

        return $this->check('COM_SMANLAYTICS_DIAG_ENCRYPTION', $ok ? self::STATUS_OK : self::STATUS_ERROR, $source);
    }

    /**
     * @return  array{label: string, status: string, detail: string}
     */
    private function checkTables(): array
    {
        $db       = $this->getDatabase();
        $prefix   = $db->getPrefix();
        $existing = array_map('strtolower', $db->getTableList());
        $missing  = [];

        foreach (self::TABLES as $table) {
            if (!\in_array(strtolower($prefix . 'smanlaytics_' . $table), $existing, true)) {
                $missing[] = 'smanlaytics_' . $table;
            }
        }

        return $this->check(
            'COM_SMANLAYTICS_DIAG_TABLES',
            $missing ? self::STATUS_ERROR : self::STATUS_OK,
            $missing
                ? Text::sprintf('COM_SMANLAYTICS_DIAG_TABLES_MISSING', implode(', ', $missing))
                : Text::sprintf('COM_SMANLAYTICS_DIAG_TABLES_OK', \count(self::TABLES))
        );
    }

    /**
     * @return  array{label: string, status: string, detail: string}
     */
    private function check(string $labelKey, string $status, string $detail): array
    {
        return ['label' => Text::_($labelKey), 'status' => $status, 'detail' => $detail];
    }
}
