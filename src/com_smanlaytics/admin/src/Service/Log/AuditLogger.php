<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Log;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\Component\Actionlogs\Administrator\Model\ActionlogModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Records administrative actions in Joomla's User Actions Log (com_actionlogs).
 *
 * Entries are written through the core Actionlog model and are subject to the User Actions Log
 * options: nothing is written if com_actionlogs is disabled or if "Social Media Analytics" is
 * not among its "Events To Log".
 *
 * @since  0.3.0
 */
final class AuditLogger
{
    public const EXTENSION = 'com_smanlaytics';

    public function __construct(private readonly CMSApplicationInterface $app)
    {
    }

    public function isEnabled(): bool
    {
        if (!ComponentHelper::isEnabled('com_actionlogs')) {
            return false;
        }

        $loggable = (array) ComponentHelper::getParams('com_actionlogs')->get('loggable_extensions', []);

        return \in_array(self::EXTENSION, $loggable, true);
    }

    /**
     * @param   string                $action   Suffix of the language key COM_SMANLAYTICS_ACTIONLOG_<ACTION>.
     * @param   string                $type     Item type, e.g. "account" or "platform".
     * @param   int                   $itemId   Item id (0 if none).
     * @param   string                $title    Item title shown in the log.
     * @param   array<string, string> $extra    Additional placeholders for the message.
     */
    public function log(string $action, string $type, int $itemId, string $title, array $extra = []): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $user = $this->app->getIdentity();

        if ($user === null || !$user->id) {
            return;
        }

        $message = array_merge(
            [
                'action'      => strtolower($action),
                'type'        => 'COM_SMANLAYTICS_ACTIONLOG_TYPE_' . strtoupper($type),
                'id'          => $itemId,
                'title'       => $title,
                'itemlink'    => $type === 'account' && $itemId > 0 ? 'index.php?option=com_smanlaytics&task=account.edit&id=' . $itemId : '',
                'userid'      => $user->id,
                'username'    => $user->username,
                'accountlink' => 'index.php?option=com_users&task=user.edit&id=' . $user->id,
            ],
            $extra
        );

        try {
            $component = $this->app->bootComponent('com_actionlogs');

            if (!$component instanceof MVCFactoryServiceInterface) {
                return;
            }

            $model = $component->getMVCFactory()->createModel('Actionlog', 'Administrator', ['ignore_request' => true]);

            if (!$model instanceof ActionlogModel) {
                return;
            }

            $model->addLog([$message], 'COM_SMANLAYTICS_ACTIONLOG_' . strtoupper($action), self::EXTENSION . '.' . $type, (int) $user->id);
        } catch (\Throwable) {
            // An unavailable audit log must not block the administrative action itself.
        }
    }
}
