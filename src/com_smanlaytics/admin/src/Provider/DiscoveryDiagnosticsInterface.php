<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DiscoveryProblem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Optional: a platform that can tell why a successful sign-in offered no account.
 *
 * @since  1.1.4
 */
interface DiscoveryDiagnosticsInterface
{
    /**
     * Called only after discoverAccounts() returned nothing. Null when the reason is not known.
     */
    public function explainNoAccounts(AppCredentials $app, TokenSet $token): ?DiscoveryProblem;
}
