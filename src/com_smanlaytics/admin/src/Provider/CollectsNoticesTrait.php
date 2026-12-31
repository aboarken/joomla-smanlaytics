<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Lets a provider leave out what a platform refuses, without hiding it: see ProviderNoticesInterface.
 *
 * @since  1.1.11
 */
trait CollectsNoticesTrait
{
    /**
     * @var array<string, string>
     */
    private array $notices = [];

    /**
     * @return  list<string>
     */
    public function takeNotices(): array
    {
        $notices       = array_values($this->notices);
        $this->notices = [];

        return $notices;
    }

    /**
     * @param   string  $subject  What was left out; only the first notice per subject is kept.
     */
    private function leftOut(string $subject, ApiException $e): void
    {
        $this->notices[$subject] ??= 'Left out: ' . $subject . '. The platform answered: ' . $e->getMessage();
    }

    /**
     * Records that a list was longer than is read at once.
     */
    private function cutOff(string $subject): void
    {
        $this->notices['more ' . $subject] ??= 'Incomplete: the platform has more ' . $subject . ' than are read at once.';
    }

    /**
     * Reads the figures of posts one by one. A post the platform refuses (deleted, restricted) is left out;
     * problems that concern every request still stop the synchronisation.
     *
     * @param   list<string>                          $externalIds
     * @param   callable(string): array<string, float>  $read
     *
     * @return  list<PostMetrics>
     */
    private function readPosts(array $externalIds, callable $read): array
    {
        $result = [];
        $failed = null;

        foreach (array_values(array_unique($externalIds)) as $id) {
            try {
                $result[] = new PostMetrics($id, $read($id));
            } catch (ApiException $e) {
                if ($e->isRetryable() || $e->category === ApiException::AUTH) {
                    throw $e;
                }

                $failed ??= $e;
                $this->leftOut('posts whose figures cannot be read', $e);
            }
        }

        // A permission missing for every post is a problem of the connection, not of the posts.
        if (!$result && $failed !== null && $failed->category === ApiException::PERMISSION) {
            throw $failed;
        }

        return $result;
    }
}
