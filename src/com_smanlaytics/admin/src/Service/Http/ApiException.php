<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Http;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A failed platform API call, classified so that callers can decide whether to retry,
 * pause, or ask for reauthorization. Messages are sanitized and never contain tokens.
 *
 * @since  0.3.0
 */
class ApiException extends \RuntimeException
{
    /** Network failure, timeout or 5xx: retry later. */
    public const TEMPORARY = 'temporary';

    /** 401 or invalid/expired token: the account must be reauthorized. */
    public const AUTH = 'auth';

    /** 403: missing permission/scope or the app lacks approval. */
    public const PERMISSION = 'permission';

    /** 429 or quota exhausted: pause until the limit resets. */
    public const QUOTA = 'quota';

    /** Any other error: retrying will not help. */
    public const PERMANENT = 'permanent';

    public function __construct(
        string $message,
        public readonly string $category,
        public readonly int $httpStatus = 0,
        public readonly string $providerErrorCode = '',
        public readonly ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    public function isRetryable(): bool
    {
        return $this->category === self::TEMPORARY || $this->category === self::QUOTA;
    }
}
