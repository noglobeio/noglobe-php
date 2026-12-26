<?php

declare(strict_types=1);

namespace Noglobe;

/** An answer that is not a success, or none at all. */
final class NoglobeException extends \RuntimeException
{
    /**
     * @param int $status the HTTP status; 0 if the server could not be reached
     * @param string $error stable, for example AccessDenied
     */
    public function __construct(
        public readonly int $status,
        public readonly string $error,
        string $message,
    ) {
        parent::__construct("$message ($error, HTTP $status)");
    }
}
