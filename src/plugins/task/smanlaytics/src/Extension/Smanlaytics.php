<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_task_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Task\Smanlaytics\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\SyncService;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Scheduled tasks of Social Media Analytics: synchronisation, token refresh and clean-up.
 *
 * Create them in System → Scheduled Tasks. How often each runs is set there.
 *
 * @since  0.9.0
 */
final class Smanlaytics extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    protected const TASKS_MAP = [
        'smanlaytics.sync' => [
            'langConstPrefix' => 'PLG_TASK_SMANLAYTICS_SYNC',
            'method'          => 'sync',
            'form'            => 'syncForm',
        ],
        'smanlaytics.refresh_tokens' => [
            'langConstPrefix' => 'PLG_TASK_SMANLAYTICS_REFRESH',
            'method'          => 'refreshTokens',
        ],
        'smanlaytics.cleanup' => [
            'langConstPrefix' => 'PLG_TASK_SMANLAYTICS_CLEANUP',
            'method'          => 'cleanup',
        ],
    ];

    /**
     * @var boolean
     */
    protected $autoloadLanguage = true;

    /**
     * @return  array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * Queues the accounts that are due and runs queued jobs within the time limit.
     */
    protected function sync(ExecuteTaskEvent $event): int
    {
        $sync = $this->syncService();

        if ($sync === null) {
            return Status::KNOCKOUT;
        }

        // Joomla starts a task again after its own time limit, so this run ends before that.
        $lock   = (int) ComponentHelper::getParams('com_scheduler')->get('timeout', 300);
        $limit  = max(10, min(max(10, $lock - 30), (int) ($event->getArgument('params')->time_limit ?? 120)));
        $queued = $sync->queueDue();
        $result = $sync->runQueue($limit);

        $this->logTask(\sprintf(
            $this->getApplication()->getLanguage()->_('PLG_TASK_SMANLAYTICS_SYNC_LOG'),
            $queued,
            $result['processed'],
            $result['failed'],
            $result['remaining']
        ));

        return Status::OK;
    }

    protected function refreshTokens(ExecuteTaskEvent $event): int
    {
        $sync = $this->syncService();

        if ($sync === null) {
            return Status::KNOCKOUT;
        }

        $failed = $sync->refreshExpiringTokens();
        $this->logTask(\sprintf($this->getApplication()->getLanguage()->_('PLG_TASK_SMANLAYTICS_REFRESH_LOG'), $failed));

        return Status::OK;
    }

    protected function cleanup(ExecuteTaskEvent $event): int
    {
        $sync = $this->syncService();

        if ($sync === null) {
            return Status::KNOCKOUT;
        }

        $deleted = $sync->purge();
        $this->logTask(\sprintf(
            $this->getApplication()->getLanguage()->_('PLG_TASK_SMANLAYTICS_CLEANUP_LOG'),
            $deleted['jobs'],
            $deleted['logs'],
            $deleted['captures']
        ));

        return Status::OK;
    }

    private function syncService(): ?SyncService
    {
        $component = $this->getApplication()->bootComponent('com_smanlaytics');

        if (!$component instanceof SmanlayticsComponent) {
            $this->logTask('Social Media Analytics is not installed.', 'error');

            return null;
        }

        return $component->getSyncService();
    }
}
