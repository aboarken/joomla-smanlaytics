<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Account;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * An account operation failed for a reason the administrator should see.
 * The message is a language key; details are in the activity log.
 *
 * @since  0.3.0
 */
class AccountException extends \RuntimeException
{
    /**
     * @param   list<string|int>  $args  sprintf arguments for the language string.
     */
    public function __construct(string $languageKey, public readonly array $args = [], ?\Throwable $previous = null)
    {
        parent::__construct($languageKey, 0, $previous);
    }

    /**
     * The message in the current language, for lists and logs. Scheduled tasks run without the component's
     * language loaded.
     */
    public function describe(): string
    {
        Factory::getApplication()->getLanguage()->load('com_smanlaytics', JPATH_ADMINISTRATOR);

        return Text::sprintf($this->getMessage(), ...$this->args);
    }

    /**
     * Short code of the reason, for example "provider_unavailable".
     */
    public function code(): string
    {
        return strtolower(str_replace('COM_SMANLAYTICS_ERROR_', '', $this->getMessage()));
    }
}
