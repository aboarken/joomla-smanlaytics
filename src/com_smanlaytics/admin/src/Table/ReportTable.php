<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Table;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\ReportBuilder;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A saved report definition.
 *
 * @since  0.10.0
 */
class ReportTable extends Table
{
    /**
     * @var boolean
     */
    protected $_supportNullValue = true;

    /**
     * @var list<string>
     */
    protected $_jsonEncode = ['config'];

    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        parent::__construct('#__smanlaytics_reports', 'id', $db, $dispatcher);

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

        $this->title = trim((string) $this->title);

        if ($this->title === '') {
            $this->setError(Text::_('COM_SMANLAYTICS_REPORT_ERROR_TITLE'));

            return false;
        }

        if (!\in_array($this->report_type, ReportBuilder::TYPES, true)) {
            $this->report_type = 'overview';
        }

        if (!\in_array($this->period, ReportBuilder::PERIODS, true)) {
            $this->period = 'last30';
        }

        return true;
    }

    public function store($updateNulls = true)
    {
        $now  = Factory::getDate()->toSql();
        $user = (int) Factory::getApplication()->getIdentity()?->id;

        if (empty($this->id)) {
            $this->created    = $now;
            $this->created_by = $user;
        }

        $this->modified    = $now;
        $this->modified_by = $user;

        return parent::store($updateNulls);
    }
}
