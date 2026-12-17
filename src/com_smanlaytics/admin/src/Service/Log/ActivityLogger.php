<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Log;

use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Writes sanitized entries to the component's log table (Logs screen) and, for warnings and
 * errors, to the Joomla log under the "com_smanlaytics" category.
 *
 * @since  0.3.0
 */
final class ActivityLogger
{
    public const DEBUG   = 'debug';
    public const INFO    = 'info';
    public const WARNING = 'warning';
    public const ERROR   = 'error';

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly LogSanitizer $sanitizer,
        private readonly bool $debugEnabled = false
    ) {
    }

    /**
     * @param   array<string, mixed>  $context  Extra data (sanitized before it is stored).
     */
    public function log(string $level, string $message, array $context = [], int $accountId = 0, string $provider = '', int $jobId = 0): void
    {
        if ($level === self::DEBUG && !$this->debugEnabled) {
            return;
        }

        $message = $this->sanitizer->sanitizeText($message, 1024);
        $json    = $context ? json_encode($this->sanitizer->sanitizeArray($context), JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;
        $created = Factory::getDate()->toSql();
        $account = $accountId > 0 ? $accountId : null;
        $job     = $jobId > 0 ? $jobId : null;

        $query = $this->db->createQuery()
            ->insert($this->db->quoteName('#__smanlaytics_logs'))
            ->columns($this->db->quoteName(['job_id', 'account_id', 'provider', 'level', 'message', 'context', 'created']))
            ->values(':job, :account, :provider, :level, :message, :context, :created')
            ->bind(':job', $job, $job === null ? ParameterType::NULL : ParameterType::INTEGER)
            ->bind(':account', $account, $account === null ? ParameterType::NULL : ParameterType::INTEGER)
            ->bind(':provider', $provider)
            ->bind(':level', $level)
            ->bind(':message', $message)
            ->bind(':context', $json, $json === null ? ParameterType::NULL : ParameterType::STRING)
            ->bind(':created', $created);

        try {
            $this->db->setQuery($query)->execute();
        } catch (\RuntimeException) {
            // Logging must never break the operation being logged.
        }

        if ($level === self::WARNING || $level === self::ERROR) {
            $prefix   = $provider !== '' ? '[' . $provider . '] ' : '';
            $priority = $level === self::ERROR ? Log::ERROR : Log::WARNING;
            Log::add($prefix . $message, $priority, 'com_smanlaytics');
        }
    }

    /**
     * @param   array<string, mixed>  $context
     */
    public function error(string $message, array $context = [], int $accountId = 0, string $provider = ''): void
    {
        $this->log(self::ERROR, $message, $context, $accountId, $provider);
    }

    /**
     * @param   array<string, mixed>  $context
     */
    public function info(string $message, array $context = [], int $accountId = 0, string $provider = ''): void
    {
        $this->log(self::INFO, $message, $context, $accountId, $provider);
    }

    /**
     * @param   array<string, mixed>  $context
     */
    public function warning(string $message, array $context = [], int $accountId = 0, string $provider = ''): void
    {
        $this->log(self::WARNING, $message, $context, $accountId, $provider);
    }
}
