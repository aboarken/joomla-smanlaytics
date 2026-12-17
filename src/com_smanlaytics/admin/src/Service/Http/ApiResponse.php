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
 * A successful (2xx) API response.
 *
 * @since  0.3.0
 */
final class ApiResponse
{
    /**
     * @param   array<string, string>  $headers  Lower-cased header names.
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body
    ) {
    }

    /**
     * The body decoded as a JSON object or array.
     *
     * @return  array<mixed>
     *
     * @throws  ApiException  If the body is not JSON.
     */
    public function json(): array
    {
        if ($this->body === '') {
            return [];
        }

        try {
            $data = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ApiException('The platform returned a response that is not valid JSON.', ApiException::PERMANENT, $this->status, '', null, $e);
        }

        return \is_array($data) ? $data : [];
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }
}
