<?php

declare(strict_types=1);

namespace Apiddress;

/**
 * Thrown for any failed APIddress request.
 *
 * For HTTP errors, $status is the response status code and $code / $message /
 * $details come from the API error envelope {"error": {"code", "message", "details"}}.
 *
 * For client-side failures (request timeout, batch polling timeout), $status is
 * 0 and $code is "timeout".
 */
final class APIddressError extends \RuntimeException
{
    /**
     * @param int                       $status  HTTP status code, or 0 for client-side failures.
     * @param string                    $code    Machine-readable error code, e.g. "quota_exceeded".
     * @param string                    $message Human-readable description.
     * @param array<string,mixed>|null  $details Extra context from the API, or null.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $code,
        string $message,
        public readonly ?array $details = null,
    ) {
        parent::__construct($message);
    }
}
