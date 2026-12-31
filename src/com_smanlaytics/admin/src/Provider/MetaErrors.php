<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Error codes shared by Meta's APIs (Graph, Marketing, Instagram and Threads), which report most errors
 * with HTTP 400 and a code of their own.
 *
 * Sources, checked 2026-12-31: developers.facebook.com/docs/graph-api/guides/error-handling and
 * developers.facebook.com/docs/graph-api/overview/rate-limiting.
 *
 * @since  1.1.11
 */
final class MetaErrors
{
    /**
     * App, user, Page and custom rate limits.
     */
    private const RATE_LIMITS = ['4', '17', '32', '613'];

    /**
     * The same error with the category its code stands for.
     */
    public static function classify(ApiException $e): ApiException
    {
        $code     = $e->providerErrorCode;
        $category = match (true) {
            !ctype_digit($code)                                  => $e->category,
            $code === '190'                                      => ApiException::AUTH,
            \in_array($code, self::RATE_LIMITS, true),
            (int) $code >= 80000 && (int) $code <= 80014         => ApiException::QUOTA,
            $code === '10', (int) $code >= 200 && (int) $code <= 299,
            str_contains($e->getMessage(), 'subcode 3191001')    => ApiException::PERMISSION,
            $code === '1', $code === '2'                         => ApiException::TEMPORARY,
            default                                              => $e->category,
        };

        return $category === $e->category
            ? $e
            : new ApiException($e->getMessage(), $category, $e->httpStatus, $code, $e->retryAfterSeconds, $e);
    }
}
