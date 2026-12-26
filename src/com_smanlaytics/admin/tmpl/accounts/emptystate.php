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

$displayData = [
    'textPrefix'    => 'COM_SMANLAYTICS_ACCOUNTS',
    'formURL'       => 'index.php?option=com_smanlaytics&view=accounts',
    'icon'          => 'icon-address-book',
    'controlFields' => $this->filterForm->renderControlFields(),
];

if ($this->getCurrentUser()->authorise('smanlaytics.account.connect', 'com_smanlaytics')) {
    $displayData['createURL'] = 'index.php?option=com_smanlaytics&view=connect';
}

echo LayoutHelper::render('joomla.content.emptystate', $displayData);
