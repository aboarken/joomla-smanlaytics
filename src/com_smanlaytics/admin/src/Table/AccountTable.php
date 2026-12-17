<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Table;

use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * #__smanlaytics_accounts table.
 *
 * @since  0.3.0
 */
class AccountTable extends Table
{
    /**
     * @var boolean
     */
    protected $_supportNullValue = true;

    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        parent::__construct('#__smanlaytics_accounts', 'id', $db, $dispatcher);

        $this->setColumnAlias('published', 'state');
    }

    public function check()
    {
        try {
            parent::check();
        } catch (\Exception $e) {
            $this->setError($e->getMessage());

            return false;
        }

        $this->sync_interval_minutes = max(15, min(10080, (int) $this->sync_interval_minutes));

        if (!\in_array((string) $this->timezone, \DateTimeZone::listIdentifiers(), true)) {
            $this->timezone = 'UTC';
        }

        return true;
    }
}
