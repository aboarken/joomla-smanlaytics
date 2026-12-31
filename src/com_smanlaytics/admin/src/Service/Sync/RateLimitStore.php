<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync;

use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Remembers when a platform asked us to slow down, so no further calls are made to it until then.
 *
 * @since  0.9.0
 */
final class RateLimitStore
{
    private const BUCKET = 'default';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public function pausedUntil(string $provider, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $bucket = self::BUCKET;
        $query  = $this->db->createQuery()
            ->select($this->db->quoteName('paused_until'))
            ->from($this->db->quoteName('#__smanlaytics_rate_limits'))
            ->where($this->db->quoteName('provider') . ' = :provider')
            ->where($this->db->quoteName('bucket') . ' = :bucket')
            ->bind(':provider', $provider)
            ->bind(':bucket', $bucket);

        $value = $this->db->setQuery($query)->loadResult();

        if (!$value) {
            return null;
        }

        $until = new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC'));

        return $until > $now ? $until : null;
    }

    public function pause(string $provider, \DateTimeImmutable $until, \DateTimeImmutable $now): void
    {
        $row = (object) [
            'provider'     => $provider,
            'bucket'       => self::BUCKET,
            'paused_until' => $until->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'updated'      => $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ];

        $bucket = self::BUCKET;
        $query  = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__smanlaytics_rate_limits'))
            ->where($this->db->quoteName('provider') . ' = :provider')
            ->where($this->db->quoteName('bucket') . ' = :bucket')
            ->bind(':provider', $provider)
            ->bind(':bucket', $bucket);

        // Updated in place, so a pause that is extended is never missing for a moment.
        if ((int) $this->db->setQuery($query)->loadResult() > 0) {
            $this->db->updateObject('#__smanlaytics_rate_limits', $row, ['provider', 'bucket']);

            return;
        }

        try {
            $this->db->insertObject('#__smanlaytics_rate_limits', $row);
        } catch (\RuntimeException) {
            // Another worker stored the pause at the same moment.
        }
    }
}
