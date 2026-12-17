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
 * One page of content items.
 *
 * @since  0.4.0
 */
final class PostPage
{
    /**
     * @param   list<PostItem>  $items
     * @param   ?string         $nextCursor  Opaque cursor for the next page, null when there is none.
     */
    public function __construct(
        public readonly array $items,
        public readonly ?string $nextCursor
    ) {
    }
}
