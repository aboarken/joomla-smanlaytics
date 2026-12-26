<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Account;

use Joomla\Database\DatabaseInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Reads platform app credentials (client ID and decrypted client secret).
 *
 * @since  0.3.0
 */
final class PlatformRepository
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly TokenVault $vault,
        private readonly string $siteUrl
    ) {
    }

    /**
     * The OAuth redirect URI (the provider is identified by the state value).
     *
     * @param   bool  $static  Without a query string, for platforms that refuse or drop one: a static page that
     *                         passes the platform's answer on to the same controller task.
     */
    public function getRedirectUri(bool $static = false): string
    {
        return rtrim($this->siteUrl, '/') . ($static
            ? '/media/com_smanlaytics/oauth/callback.html'
            : '/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    /**
     * Encryption context of a platform's client secret.
     */
    public static function secretContext(string $provider): string
    {
        return 'platform|' . $provider . '|client_secret';
    }

    /**
     * Credentials of an enabled, configured platform, or null.
     *
     * @param   bool  $staticRedirectUri  See getRedirectUri().
     *
     * @throws  \Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\CryptoException  If the secret cannot be decrypted.
     */
    public function getCredentials(string $provider, bool $staticRedirectUri = false): ?AppCredentials
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['client_id', 'client_secret_enc', 'settings', 'enabled']))
            ->from($this->db->quoteName('#__smanlaytics_platforms'))
            ->where($this->db->quoteName('provider') . ' = :provider')
            ->bind(':provider', $provider);
        $row = $this->db->setQuery($query)->loadObject();

        if (!$row || (int) $row->enabled !== 1 || $row->client_id === '') {
            return null;
        }

        $secret   = $row->client_secret_enc ? $this->vault->decrypt($row->client_secret_enc, self::secretContext($provider)) : '';
        $settings = json_decode((string) $row->settings, true);

        return new AppCredentials($row->client_id, $secret, $this->getRedirectUri($staticRedirectUri), \is_array($settings) ? $settings : []);
    }
}
