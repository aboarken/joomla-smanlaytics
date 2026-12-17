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
        private readonly string $redirectUri
    ) {
    }

    /**
     * The single OAuth redirect URI used by every platform (the provider is identified by the state value).
     */
    public function getRedirectUri(): string
    {
        return $this->redirectUri;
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
     * @throws  \Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\CryptoException  If the secret cannot be decrypted.
     */
    public function getCredentials(string $provider): ?AppCredentials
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

        return new AppCredentials($row->client_id, $secret, $this->redirectUri, \is_array($settings) ? $settings : []);
    }
}
