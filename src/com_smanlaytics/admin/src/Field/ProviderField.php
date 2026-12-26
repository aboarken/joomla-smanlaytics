<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Field;

use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * List of supported platforms.
 *
 * @since  0.2.0
 */
class ProviderField extends ListField
{
    protected $type = 'Provider';

    protected function getOptions()
    {
        $options = parent::getOptions();

        foreach (PlatformCatalog::all() as $key => $platform) {
            // Ads connections belong to a social platform and are found under it, unless the list
            // filters by integration (ads="true"), as the log does.
            if (!empty($platform['ads']) && (string) $this->element['ads'] !== 'true') {
                continue;
            }

            $options[] = HTMLHelper::_('select.option', $key, $platform['label']);
        }

        return $options;
    }
}
