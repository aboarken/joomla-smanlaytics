<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Log;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Removes secrets from text and structured data before anything is logged or shown.
 *
 * Applied to every log message, log context, stored error message and exception message
 * that leaves the API layer.
 *
 * @since  0.3.0
 */
final class LogSanitizer
{
    public const REDACTED = '[redacted]';

    /**
     * Array keys whose values are always removed (case-insensitive, matched anywhere in the key).
     */
    private const SECRET_KEY_PATTERN = '/(token|secret|password|passwd|authorization|api[_-]?key|signature|cookie'
        . '|code_verifier|(^|_)auth(orization)?_code$|^code$|assertion|private[_-]?key)/i';

    /**
     * @var list<array{0: string, 1: string}>
     */
    private const TEXT_PATTERNS = [
        // Authorization headers.
        ['/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/=]+/i', '$1 ' . self::REDACTED],
        // "OAuth <credential>" (OAuth 1 headers), but not prose such as "OAuth 2.0 client".
        ['/\b(OAuth)\s+(?!\d+(?:\.\d+)?\b)(?=[A-Za-z0-9\-._~+\/=,"]*[0-9=_])[A-Za-z0-9\-._~+\/=,"]{8,}/i', '$1 ' . self::REDACTED],
        // key=value pairs in query strings, form bodies and messages.
        [
            '/((?:access_token|refresh_token|id_token|client_secret|secret|code_verifier|code|token|password|api_key|apikey|key|signature|sig)'
            . '\s*[=:]\s*)("?)[^&\s"\',;]+\2/i',
            '$1$2' . self::REDACTED . '$2',
        ],
        // JSON "key": "value" pairs.
        [
            '/("(?:[a-z_]*token|[a-z_]*secret|password|(?:auth(?:orization)?_)?code|code_verifier|api_key|signature)"\s*:\s*)"[^"]*"/i',
            '$1"' . self::REDACTED . '"',
        ],
        // A token named in prose: "Malformed access token EAAB…".
        ['/\b((?:access|refresh|bearer)[ _]token|token)(\s+["\']?)(?=[A-Za-z_\-.|]*\d)[A-Za-z0-9_\-.|]{16,}/i', '$1$2' . self::REDACTED],
        // JSON Web Tokens.
        ['/\beyJ[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]*/', self::REDACTED],
        // Our own ciphertexts.
        ['/\bsmv1\.[a-f0-9]{8}\.[A-Za-z0-9+\/=]+/', self::REDACTED],
    ];

    public function sanitizeText(string $text, int $maxLength = 1000): string
    {
        foreach (self::TEXT_PATTERNS as [$pattern, $replacement]) {
            $text = (string) preg_replace($pattern, $replacement, $text);
        }

        if (mb_strlen($text) > $maxLength) {
            $text = mb_substr($text, 0, $maxLength - 1) . '…';
        }

        return $text;
    }

    /**
     * @param   array<mixed>  $data
     *
     * @return  array<mixed>
     */
    public function sanitizeArray(array $data, int $depth = 0): array
    {
        if ($depth > 5) {
            return [self::REDACTED];
        }

        $clean = [];

        foreach ($data as $key => $value) {
            if (\is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key)) {
                $clean[$key] = self::REDACTED;
                continue;
            }

            $clean[$key] = match (true) {
                \is_array($value)  => $this->sanitizeArray($value, $depth + 1),
                \is_string($value) => $this->sanitizeText($value),
                \is_scalar($value), $value === null => $value,
                default            => get_debug_type($value),
            };
        }

        return $clean;
    }
}
