<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Layout\LayoutHelper;

/** @var \Joomla\CMS\MVC\View\HtmlView $this */

echo LayoutHelper::render(
    'joomla.content.emptystate',
    [
        'textPrefix'    => 'COM_SMANLAYTICS_POSTS',
        'formURL'       => 'index.php?option=com_smanlaytics&view=posts',
        'icon'          => 'icon-file-alt',
        'controlFields' => $this->filterForm->renderControlFields(),
    ]
);
