<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A piece of content (post, video, pin, thread …).
 *
 * @since  0.4.0
 */
final class PostItem
{
    public function __construct(
        public readonly string $externalId,
        public readonly string $type,
        public readonly string $title,
        public readonly string $permalink,
        public readonly ?\DateTimeImmutable $publishedAt,
        public readonly string $thumbnailUrl = ''
    ) {
    }
}
