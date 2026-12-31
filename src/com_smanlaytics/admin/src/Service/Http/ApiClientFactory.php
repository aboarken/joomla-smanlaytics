<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Http;

use Joomla\CMS\Http\HttpFactory;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Creates ApiClient instances restricted to a set of hosts.
 *
 * @since  0.3.0
 */
final class ApiClientFactory
{
    public function __construct(private readonly LogSanitizer $sanitizer, private readonly int $timeout = 30)
    {
    }

    /**
     * @param   list<string>  $allowedHosts
     */
    public function create(array $allowedHosts): ApiClient
    {
        // Redirects are not followed, so a redirect cannot lead a request (and its token) to a host outside the allow list.
        // Joomla's own factory is deprecated (removal: 8.0), but its replacement ignores the site's proxy settings.
        $http = HttpFactory::getHttp(['follow_location' => false, 'timeout' => $this->timeout]);

        return new ApiClient($http, $allowedHosts, $this->sanitizer, $this->timeout);
    }
}
