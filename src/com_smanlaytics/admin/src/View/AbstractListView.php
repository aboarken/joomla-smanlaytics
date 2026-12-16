<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View;

use Joomla\CMS\MVC\Model\State;
use Joomla\CMS\Pagination\Pagination;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Shared behaviour of the component's list screens (search tools, pagination, empty state, toolbar).
 *
 * @since  0.2.0
 */
abstract class AbstractListView extends AbstractHtmlView
{
    /**
     * @var \Joomla\CMS\Form\Form|null
     */
    public $filterForm;

    /**
     * @var array<string, mixed>
     */
    public $activeFilters = [];

    /**
     * @var array<int, object>
     */
    protected $items = [];

    /**
     * @var Pagination
     */
    protected $pagination;

    /**
     * @var State
     */
    protected $state;

    /**
     * True when the underlying table holds no rows at all (not merely no rows matching the filters).
     */
    protected bool $isEmptyState = false;

    public function display($tpl = null): void
    {
        /** @var \Joomla\CMS\MVC\Model\ListModel $model */
        $model = $this->getModel();
        $model->setUseExceptions(true);

        $this->items         = $model->getItems();
        $this->pagination    = $model->getPagination();
        $this->state         = $model->getState();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        if (!\count($this->items) && $this->isEmptyState = $model->getIsEmptyState()) {
            $this->setLayout('emptystate');
        }

        $this->addToolbar();

        $this->filterForm
            ->addControlField('task')
            ->addControlField('boxchecked', '0');

        parent::display($tpl);
    }
}
